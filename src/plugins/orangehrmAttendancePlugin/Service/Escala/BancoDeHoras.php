<?php

/**
 * OrangeHRM is a comprehensive Human Resource Management (HRM) System that captures
 * all the essential functionalities required for any enterprise.
 * Copyright (C) 2006 OrangeHRM Inc., http://www.orangehrm.com
 *
 * OrangeHRM is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either
 * version 3 of the License, or (at your option) any later version.
 *
 * OrangeHRM is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with OrangeHRM.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace OrangeHRM\Attendance\Service\Escala;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * O saldo do banco de horas de uma pessoa (migracao 030). Sem banco de dados.
 *
 * Entra:
 *  - o saldo APURADO de cada competencia (mes civil): a soma do saldo dos dias
 *    (ApuracaoPeriodo), como a Solides guarda;
 *  - os MOVIMENTOS do RH, so' de inserir (tabela ohrm_br_banco_horas_movimento):
 *      HE_PAGA        hora extra paga na folha: SAI do banco (negativo)
 *      DESCONTO_FOLHA negativo descontado do salario no fechamento: zera o negativo (positivo)
 *      SALDO_INICIAL  saldo trazido da Solides na troca (positivo ou negativo)
 *      ESTORNO        desfaz outro movimento (sinal contrario, mesma competencia)
 *
 * Como se combina (PEPS, o credito mais antigo sai primeiro):
 *  1. As competencias vao em ordem. Em cada uma entra primeiro o apurado do
 *     mes, depois os movimentos daquela competencia, na ordem em que foram lancados.
 *  2. Credito (positivo) primeiro cobre o negativo acumulado; o que sobra vira
 *     um "lote" com a competencia dele e a validade dela.
 *  3. Debito (negativo) consome os lotes do mais antigo para o mais novo; o
 *     que nao tem lote para consumir vira negativo acumulado.
 *  4. Validade: com bhVencimento = MANTER o lote vencido continua no saldo,
 *     marcado (e', por ser o mais antigo, o primeiro a ser usado); com ZERAR
 *     ele sai do saldo no primeiro mes depois da validade e vai para "perdido".
 *
 * O total nunca depende da ordem: saldo = apurado + movimentos - perdido.
 * A ordem so' decide de qual competencia sai cada debito, isto e', o que vence.
 */
final class BancoDeHoras
{
    public const HE_PAGA = 'HE_PAGA';
    public const DESCONTO_FOLHA = 'DESCONTO_FOLHA';
    public const SALDO_INICIAL = 'SALDO_INICIAL';
    public const ESTORNO = 'ESTORNO';

    public const TIPOS = [
        self::HE_PAGA => 'Hora extra paga',
        self::DESCONTO_FOLHA => 'Negativo descontado na folha',
        self::SALDO_INICIAL => 'Saldo trazido da Sólides',
        self::ESTORNO => 'Estorno',
    ];

    private RegraPonto $regra;

    public function __construct(RegraPonto $regra)
    {
        $this->regra = $regra;
    }

    /**
     * O sinal que cada tipo tem que ter (o estorno tem o contrario do original).
     */
    public static function sinalValido(string $tipo, int $minutos): bool
    {
        switch ($tipo) {
            case self::HE_PAGA:
                return $minutos < 0;
            case self::DESCONTO_FOLHA:
                return $minutos > 0;
            case self::SALDO_INICIAL:
            case self::ESTORNO:
                return $minutos !== 0;
        }
        return false;
    }

    /**
     * @param array<string, int> $apurado competencia 'Y-m' => saldo apurado do mes (minutos)
     * @param array<int, array{competencia:string, minutos:int, tipo:string}> $movimentos na ordem de lancamento
     * @param DateTimeInterface $ate o dia do calculo (decide o que ja venceu)
     * @return array{
     *   saldoMin:int, creditoMin:int, negativoMin:int, vencidoMin:int, perdidoMin:int,
     *   lotes: array<int, array{competencia:string, validade:string, vencida:bool, saldoMin:int}>,
     *   perdidos: array<int, array{competencia:string, validade:string, saldoMin:int}>
     * }
     */
    public function calcular(array $apurado, array $movimentos, DateTimeInterface $ate): array
    {
        $porComp = [];
        foreach ($apurado as $comp => $min) {
            self::validarCompetencia($comp);
            if ((int)$min !== 0) {
                $porComp[$comp][] = (int)$min;
            }
        }
        // apurado primeiro; movimentos depois, na ordem dada
        foreach ($movimentos as $m) {
            self::validarCompetencia($m['competencia']);
            if (!self::sinalValido($m['tipo'], (int)$m['minutos'])) {
                throw new InvalidArgumentException('Movimento com sinal errado: ' . $m['tipo']);
            }
            $porComp[$m['competencia']][] = (int)$m['minutos'];
        }
        ksort($porComp);

        $zerar = $this->regra->bhVencimento() === RegraPonto::VENCIMENTO_ZERAR;
        $lotes = []; // competencia => minutos (>0), em ordem
        $negativo = 0; // <= 0
        $perdidos = [];

        foreach ($porComp as $comp => $valores) {
            if ($zerar) {
                $this->expirar($lotes, $perdidos, new DateTimeImmutable($comp . '-01'));
            }
            foreach ($valores as $v) {
                if ($v > 0) {
                    $cobre = min($v, -$negativo);
                    $negativo += $cobre;
                    $v -= $cobre;
                    if ($v > 0) {
                        $lotes[$comp] = ($lotes[$comp] ?? 0) + $v;
                        ksort($lotes);
                    }
                } else {
                    $falta = -$v;
                    foreach ($lotes as $c => $l) {
                        if ($falta === 0) {
                            break;
                        }
                        $usa = min($l, $falta);
                        $falta -= $usa;
                        if ($l - $usa === 0) {
                            unset($lotes[$c]);
                        } else {
                            $lotes[$c] = $l - $usa;
                        }
                    }
                    $negativo -= $falta;
                }
            }
        }
        $hoje = new DateTimeImmutable($ate->format('Y-m-d'));
        if ($zerar) {
            $this->expirar($lotes, $perdidos, $hoje);
        }

        $listaLotes = [];
        $credito = 0;
        $vencido = 0;
        foreach ($lotes as $c => $l) {
            $venceu = $this->regra->venceu($c, $hoje);
            $listaLotes[] = ['competencia' => $c, 'validade' => $this->regra->validadeDe($c), 'vencida' => $venceu, 'saldoMin' => $l];
            $credito += $l;
            if ($venceu) {
                $vencido += $l;
            }
        }
        return [
            'saldoMin' => $credito + $negativo,
            'creditoMin' => $credito,
            'negativoMin' => $negativo,
            'vencidoMin' => $vencido,
            'perdidoMin' => array_sum(array_column($perdidos, 'saldoMin')),
            'lotes' => $listaLotes,
            'perdidos' => $perdidos,
        ];
    }

    /**
     * @param array<string, int> $lotes
     * @param array<int, array<string, mixed>> $perdidos
     */
    private function expirar(array &$lotes, array &$perdidos, DateTimeImmutable $em): void
    {
        foreach ($lotes as $c => $l) {
            if ($this->regra->venceu($c, $em)) {
                $perdidos[] = ['competencia' => $c, 'validade' => $this->regra->validadeDe($c), 'saldoMin' => $l];
                unset($lotes[$c]);
            }
        }
    }

    private static function validarCompetencia(string $c): void
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $c)) {
            throw new InvalidArgumentException('Competencia invalida: ' . $c);
        }
    }

    /**
     * Soma o saldo dos dias apurados por competencia, so' dos dias ate' $ate (inclusive).
     *
     * @param array<int, array{data:string, saldoMin:int}> $dias
     * @return array<string, int>
     */
    public static function apuradoPorCompetencia(array $dias, string $ate, ?string $desde = null): array
    {
        $out = [];
        foreach ($dias as $d) {
            if ($d['data'] > $ate || ($desde !== null && $d['data'] < $desde)) {
                continue;
            }
            $c = substr($d['data'], 0, 7);
            $out[$c] = ($out[$c] ?? 0) + (int)$d['saldoMin'];
        }
        return $out;
    }
}
