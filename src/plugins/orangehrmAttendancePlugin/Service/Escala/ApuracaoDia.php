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

/**
 * Apura um dia de ponto do jeito da Solides (conferido contra 4.010 dias do
 * espelho de 20/10 a 19/11/2026, todos iguais):
 *
 *   trabalhadas = soma dos pares entrada/saida (em minutos cheios)
 *   diferenca   = trabalhadas + abono - previstas
 *   tolerancia  = se a diferenca, para mais ou para menos, nao passa de 5 min, vira zero;
 *                 passou, conta inteira (7 min de atraso = -7, nao -2)
 *   ficta       = minutos trabalhados entre 22:00 e 05:00, divididos por 7 (arredonda para baixo):
 *                 52min30s noturnos valem 1h, entao cada 7 min noturnos rendem 1 min a mais
 *   saldo       = diferenca (depois da tolerancia) + ficta  -> vai para o banco de horas
 *
 * Horarios em minutos desde a meia-noite do dia da jornada (passam de 1440
 * quando o plantao atravessa a meia-noite).
 */
final class ApuracaoDia
{
    public const FOLGA = 'FOLGA';
    public const TRABALHO = 'TRABALHO';
    public const FALTA = 'FALTA';
    public const ABONADO = 'ABONADO';
    public const FOLGA_TRABALHADA = 'FOLGA_TRABALHADA';
    public const NAO_REGISTRA = 'NAO_REGISTRA';
    public const SEM_ESCALA = 'SEM_ESCALA';
    public const A_APURAR = 'A_APURAR';

    private RegraPonto $regra;

    public function __construct(RegraPonto $regra)
    {
        $this->regra = $regra;
    }

    /**
     * @param Jornada|null $jornada o previsto do dia (null = folga)
     * @param array<int, array{0:int, 1:int}> $pares [entrada, saida] em minutos do dia
     * @param bool $abonado atestado/abono aprovado para o dia
     * @param bool $batidaSemPar ficou uma entrada sem saida
     * @return array<string, mixed>
     */
    public function apurar(?Jornada $jornada, array $pares, bool $abonado = false, bool $batidaSemPar = false): array
    {
        usort($pares, fn ($a, $b) => $a[0] <=> $b[0]);
        $prevista = $jornada ? $jornada->previstaMinutos() : 0;

        $trabalhadas = 0;
        $noturnas = 0;
        foreach ($pares as [$ini, $fim]) {
            if ($fim <= $ini) {
                continue;
            }
            $trabalhadas += $fim - $ini;
            $noturnas += $this->minutosNoturnos($ini, $fim);
        }
        $ficta = $this->regra->noturnaFicta() ? intdiv($noturnas, 7) : 0;

        $abono = ($abonado && $prevista > 0) ? max(0, $prevista - $trabalhadas) : 0;
        $diferenca = $trabalhadas + $abono - $prevista;
        $tolerada = abs($diferenca) <= $this->regra->toleranciaMin() ? 0 : $diferenca;
        $saldo = $tolerada + $ficta;

        if ($prevista > 0 && $trabalhadas === 0) {
            $situacao = $abono > 0 ? self::ABONADO : self::FALTA;
        } elseif ($prevista === 0 && $trabalhadas > 0) {
            $situacao = self::FOLGA_TRABALHADA;
        } elseif ($prevista === 0) {
            $situacao = self::FOLGA;
        } else {
            $situacao = self::TRABALHO;
        }

        $intervalo = $this->maiorIntervalo($pares);
        $intervaloExigido = $this->intervaloExigido($trabalhadas);

        return [
            'situacao' => $situacao,
            'previstaMin' => $prevista,
            'trabalhadasMin' => $trabalhadas,
            'abonoMin' => $abono,
            'noturnasMin' => $noturnas,
            'fictaMin' => $ficta,
            'diferencaMin' => $diferenca,
            'diferencaToleradaMin' => $tolerada,
            'saldoMin' => $saldo,
            'extraMin' => max(0, $tolerada),
            'intervaloMin' => $intervalo,
            'intervaloExigidoMin' => $intervaloExigido,
            'semIntervalo' => $intervaloExigido > 0 && $intervalo < $intervaloExigido,
            'jornadaExcedida' => $trabalhadas > (int)$this->regra->get('jornadaMaximaMin'),
            'batidaSemPar' => $batidaSemPar,
            'entradaMin' => $pares === [] ? null : $pares[0][0],
            'saidaMin' => $pares === [] ? null : max(array_map(fn ($p) => $p[1], $pares)),
            'horarioPrevisto' => $jornada ? $jornada->resumo() : null,
        ];
    }

    /**
     * Minutos dentro da faixa noturna (22:00-05:00 por padrao), em quantos
     * dias o par alcancar.
     */
    public function minutosNoturnos(int $ini, int $fim): int
    {
        $ni = $this->regra->noturnaInicioMin();
        $nf = $this->regra->noturnaFimMin();
        $total = 0;
        $primeiroDia = intdiv(max(0, $ini), 1440) - 1;
        $ultimoDia = intdiv(max(0, $fim), 1440) + 1;
        for ($k = $primeiroDia; $k <= $ultimoDia; $k++) {
            $a = $k * 1440 + $ni;
            $b = $ni > $nf ? ($k + 1) * 1440 + $nf : $k * 1440 + $nf;
            $total += max(0, min($fim, $b) - max($ini, $a));
        }
        return $total;
    }

    /**
     * CLT art. 71: mais de 6h pede 1h de intervalo; de 4h a 6h, 15 min.
     */
    public function intervaloExigido(int $trabalhadas): int
    {
        if ($trabalhadas > 360) {
            return (int)$this->regra->get('intervaloMinimoMin');
        }
        if ($trabalhadas > 240) {
            return 15;
        }
        return 0;
    }

    /**
     * @param array<int, array{0:int, 1:int}> $pares ordenados
     */
    private function maiorIntervalo(array $pares): int
    {
        $maior = 0;
        for ($i = 1; $i < count($pares); $i++) {
            $maior = max($maior, $pares[$i][0] - $pares[$i - 1][1]);
        }
        return $maior;
    }
}
