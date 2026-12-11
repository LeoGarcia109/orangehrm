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
use Throwable;

/**
 * O banco de horas do RH (migracao 030): saldo por pessoa e por periodo,
 * hora extra paga (sai do banco), estorno e o fechamento do dia 19 (o
 * negativo a descontar na folha). Nunca mexe em batida: tudo aqui e'
 * movimento novo em ohrm_br_banco_horas_movimento, com auditoria.
 */
class BancoHorasService
{
    private EscalaRepositorio $escalas;
    private BancoHorasRepositorio $movs;
    private ApuracaoService $apuracao;
    private RegraPonto $regra;
    private DateTimeImmutable $hoje;

    public function __construct(EscalaRepositorio $escalas, BancoHorasRepositorio $movs, ?DateTimeInterface $hoje = null)
    {
        $this->escalas = $escalas;
        $this->movs = $movs;
        $this->apuracao = new ApuracaoService($escalas);
        $this->regra = $this->apuracao->regra();
        $this->hoje = new DateTimeImmutable(($hoje ?? new DateTimeImmutable('today'))->format('Y-m-d'));
    }

    public function regra(): RegraPonto
    {
        return $this->regra;
    }

    /**
     * De quando o banco conta. Sem o inicio definido na regra, conta do inicio
     * do mes do ponto atual (e o fechamento nao pode ser registrado).
     *
     * @return array{0: string, 1: bool} [dia, definido]
     */
    public function inicioDoBanco(): array
    {
        if ($this->regra->bhInicio() !== null) {
            return [$this->regra->bhInicio(), true];
        }
        [$ini] = $this->regra->periodoDe($this->hoje);
        return [$ini->format('Y-m-d'), false];
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    public function periodoDe(DateTimeInterface $dia): array
    {
        return $this->regra->periodoDe($dia);
    }

    /**
     * O saldo de cada pessoa no periodo: o que vinha de antes, o apurado no
     * periodo (ate' a vespera), os movimentos do RH e o saldo final.
     *
     * @param int[]|null $acessiveis
     * @return array<int, array<string, mixed>>
     */
    public function saldos(DateTimeInterface $dia, ?array $acessiveis, ?int $empNumber = null, bool $soComBatidas = true): array
    {
        [$ini, $fim] = $this->periodoDe($dia);
        $vespera = $this->hoje->modify('-1 day');
        $ate = $fim < $vespera ? $fim : $vespera;
        return $this->calcularTodos($ini, $fim, $ate, $acessiveis, $empNumber, $soComBatidas);
    }

    /**
     * O fechamento do periodo (dia 19): o banco no ultimo dia do periodo.
     * O negativo e' o que a folha desconta.
     *
     * @param int[]|null $acessiveis
     * @return array<int, array<string, mixed>> so' quem tem algo a ver (negativo, HE paga, desconto, vencido)
     */
    public function fechamento(DateTimeInterface $dia, ?array $acessiveis, ?int $empNumber = null): array
    {
        [$ini, $fim] = $this->periodoDe($dia);
        $vespera = $this->hoje->modify('-1 day');
        $ate = $fim < $vespera ? $fim : $vespera;
        $linhas = $this->calcularTodos($ini, $fim, $ate, $acessiveis, $empNumber, false);
        return array_values(array_filter(
            $linhas,
            fn ($l) => $l['negativoMin'] < 0 || $l['hePagaMin'] !== 0 || $l['descontoMin'] !== 0
                || $l['vencidoMin'] > 0 || $l['perdidoMin'] > 0
        ));
    }

    /**
     * Registra o fechamento: um DESCONTO_FOLHA para cada negativo do periodo.
     * Pode rodar de novo: o banco ja' conta os descontos lancados, entao so'
     * entra a diferenca (se uma batida mudou depois do fechamento).
     *
     * @param int[]|null $acessiveis
     * @return array<int, array{empNumber:int, nome:string, minutos:int, id:int}>
     */
    public function registrarFechamento(DateTimeInterface $dia, ?array $acessiveis, ?int $userId): array
    {
        [$inicio, $definido] = $this->inicioDoBanco();
        if (!$definido) {
            throw new InvalidArgumentException('Defina em Regra de ponto o dia em que o banco de horas começa no Orange antes de fechar um período.');
        }
        [$ini, $fim] = $this->periodoDe($dia);
        if ($fim >= $this->hoje) {
            throw new InvalidArgumentException('O período ainda não acabou: fecha no dia ' . $fim->format('d/m/Y') . '.');
        }
        if ($fim->format('Y-m-d') < $inicio) {
            throw new InvalidArgumentException('Este período é anterior ao início do banco de horas no Orange.');
        }
        $linhas = $this->calcularTodos($ini, $fim, $fim, $acessiveis, null, false);
        $feitos = [];
        $db = $this->movs->db();
        $db->beginTransaction();
        try {
            foreach ($linhas as $l) {
                if ($l['negativoMin'] >= 0) {
                    continue;
                }
                $m = [
                    'emp_number' => $l['empNumber'],
                    'tipo' => BancoDeHoras::DESCONTO_FOLHA,
                    'minutos' => -$l['negativoMin'],
                    'competencia' => $fim->format('Y-m'),
                    'data' => $fim->format('Y-m-d'),
                    'periodo_inicio' => $ini->format('Y-m-d'),
                    'periodo_fim' => $fim->format('Y-m-d'),
                    'estorno_de' => null,
                    'observacao' => 'Fechamento do período ' . $ini->format('d/m/Y') . ' a ' . $fim->format('d/m/Y'),
                    'criado_por' => $userId,
                ];
                $id = $this->movs->inserir($m);
                $this->escalas->auditar('PESSOA', $l['empNumber'], 'BH_' . BancoDeHoras::DESCONTO_FOLHA, null, $m + ['id' => $id], $userId);
                $feitos[] = ['empNumber' => $l['empNumber'], 'nome' => $l['nome'], 'minutos' => -$l['negativoMin'], 'id' => $id];
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $feitos;
    }

    /**
     * Hora extra paga na folha do periodo: sai do banco. Nao passa do credito
     * que a pessoa tem (pagar mais que o banco deixaria o banco negativo e
     * o negativo seria descontado do salario).
     */
    public function lancarHePaga(int $empNumber, int $minutos, DateTimeInterface $diaDoPeriodo, ?string $observacao, ?int $userId): int
    {
        if ($minutos <= 0) {
            throw new InvalidArgumentException('Informe as horas pagas (maior que zero).');
        }
        [$ini, $fim] = $this->periodoDe($diaDoPeriodo);
        if ($ini > $this->hoje) {
            throw new InvalidArgumentException('Esse período ainda não começou.');
        }
        $linha = $this->calcularTodos($ini, $fim, min($fim, $this->hoje->modify('-1 day')), null, $empNumber, false)[0] ?? null;
        if ($linha === null) {
            throw new InvalidArgumentException('Essa pessoa não tem banco de horas (sem escala que registra ponto).');
        }
        if ($minutos > $linha['creditoMin']) {
            throw new InvalidArgumentException(
                'O banco tem ' . Inconsistencias::hm(max(0, $linha['creditoMin'])) . ' de crédito; não dá para pagar ' . Inconsistencias::hm($minutos) . '.'
            );
        }
        // O debito conta no ultimo dia do periodo (ou hoje, se o periodo ainda corre)
        $data = $fim < $this->hoje ? $fim : $this->hoje;
        $m = [
            'emp_number' => $empNumber,
            'tipo' => BancoDeHoras::HE_PAGA,
            'minutos' => -$minutos,
            'competencia' => $data->format('Y-m'),
            'data' => $data->format('Y-m-d'),
            'periodo_inicio' => $ini->format('Y-m-d'),
            'periodo_fim' => $fim->format('Y-m-d'),
            'estorno_de' => null,
            'observacao' => self::texto($observacao),
            'criado_por' => $userId,
        ];
        $id = $this->movs->inserir($m);
        $this->escalas->auditar('PESSOA', $empNumber, 'BH_' . BancoDeHoras::HE_PAGA, null, $m + ['id' => $id], $userId);
        return $id;
    }

    /**
     * Desfaz um movimento com um movimento novo de sinal contrario, na mesma
     * competencia e no mesmo periodo do original. O original continua la'.
     */
    public function estornar(int $id, ?string $motivo, ?int $userId, ?array $acessiveis = null): int
    {
        $motivo = self::texto($motivo);
        if ($motivo === null) {
            throw new InvalidArgumentException('Para estornar, escreva o motivo.');
        }
        $o = $this->movs->buscar($id);
        if ($o === null || ($acessiveis !== null && !in_array($o['empNumber'], $acessiveis, true))) {
            throw new InvalidArgumentException('Movimento não encontrado.');
        }
        if ($o['tipo'] === BancoDeHoras::ESTORNO) {
            throw new InvalidArgumentException('Estorno não se estorna: lance o movimento de novo.');
        }
        if ($this->movs->estornado($id)) {
            throw new InvalidArgumentException('Este movimento já foi estornado.');
        }
        $m = [
            'emp_number' => $o['empNumber'],
            'tipo' => BancoDeHoras::ESTORNO,
            'minutos' => -$o['minutos'],
            'competencia' => $o['competencia'],
            'data' => $this->hoje->format('Y-m-d'),
            'periodo_inicio' => $o['periodoInicio'],
            'periodo_fim' => $o['periodoFim'],
            'estorno_de' => $id,
            'observacao' => $motivo,
            'criado_por' => $userId,
        ];
        $novo = $this->movs->inserir($m);
        $this->escalas->auditar('PESSOA', $o['empNumber'], 'BH_' . BancoDeHoras::ESTORNO, $o, $m + ['id' => $novo], $userId);
        return $novo;
    }

    /**
     * @param int[]|null $acessiveis
     * @return array<int, array<string, mixed>>
     */
    private function calcularTodos(
        DateTimeImmutable $ini,
        DateTimeImmutable $fim,
        DateTimeImmutable $ate,
        ?array $acessiveis,
        ?int $empNumber,
        bool $soComBatidas
    ): array {
        [$inicioBanco] = $this->inicioDoBanco();
        $iniBanco = new DateTimeImmutable($inicioBanco);
        $pessoas = $this->escalas->listarPessoas($acessiveis);
        if ($empNumber !== null) {
            $pessoas = array_values(array_filter($pessoas, fn ($p) => $p['empNumber'] === $empNumber));
        }
        $comMov = $this->movs->pessoasComMovimento($fim->format('Y-m-d'));
        $pessoas = array_values(array_filter(
            $pessoas,
            fn ($p) => ($p['escalaId'] !== null && $p['tipo'] !== Escala::TIPO_NAO_REGISTRA) || isset($comMov[$p['empNumber']])
        ));
        $apurar = $ate >= $iniBanco;
        $emps = array_column($pessoas, 'empNumber');
        $batidas = $apurar ? $this->escalas->batidas($emps, $iniBanco, $ate) : [];
        if ($soComBatidas) {
            $pessoas = array_values(array_filter($pessoas, fn ($p) => isset($batidas[$p['empNumber']]) || isset($comMov[$p['empNumber']])));
            $emps = array_column($pessoas, 'empNumber');
        }
        $movs = $this->movs->movimentosAte($emps, $fim->format('Y-m-d'));
        $modalidades = $this->modalidades($emps);

        $banco = new BancoDeHoras($this->regra);
        $iniStr = $ini->format('Y-m-d');
        $fimStr = $fim->format('Y-m-d');
        $ateStr = $ate->format('Y-m-d');
        $antesStr = $ini->modify('-1 day')->format('Y-m-d');
        $out = [];
        foreach ($pessoas as $p) {
            $emp = $p['empNumber'];
            $dias = $apurar && $p['escalaId'] !== null
                ? $this->apuracao->apurarPessoa($emp, $iniBanco, $ate, $batidas[$emp] ?? [])['dias']
                : [];
            $todos = $movs[$emp] ?? [];
            $movAntes = array_values(array_filter($todos, fn ($m) => $m['data'] < $iniStr));
            $antes = $banco->calcular(BancoDeHoras::apuradoPorCompetencia($dias, $antesStr), $movAntes, $ini->modify('-1 day'));
            $depois = $banco->calcular(BancoDeHoras::apuradoPorCompetencia($dias, $ateStr), $todos, $ate);

            $noPeriodo = array_filter($todos, fn ($m) => $m['data'] >= $iniStr && $m['data'] <= $fimStr);
            $porTipo = array_fill_keys(array_keys(BancoDeHoras::TIPOS), 0);
            foreach ($noPeriodo as $m) {
                $porTipo[$m['tipo']] += $m['minutos'];
            }
            // HE paga e desconto "deste periodo" contam pelo periodo a que se referem (estornos inclusive)
            $hePaga = 0;
            $desconto = 0;
            foreach ($todos as $m) {
                if ($m['periodoFim'] !== $fimStr) {
                    continue;
                }
                $tipoOriginal = $m['tipo'];
                if ($m['tipo'] === BancoDeHoras::ESTORNO) {
                    $tipoOriginal = $this->tipoDoOriginal($m['estornoDe'], $todos);
                }
                if ($tipoOriginal === BancoDeHoras::HE_PAGA) {
                    $hePaga -= $m['minutos'];
                } elseif ($tipoOriginal === BancoDeHoras::DESCONTO_FOLHA) {
                    $desconto += $m['minutos'];
                }
            }
            $out[] = [
                'empNumber' => $emp,
                'nome' => $p['nome'],
                'unidade' => $p['unidade'],
                'escala' => $p['escala'],
                'modalidade' => $modalidades[$emp] ?? 'INTEGRAL',
                'saldoAnteriorMin' => $antes['saldoMin'],
                'apuradoMin' => array_sum(array_map(
                    fn ($d) => $d['data'] >= $iniStr && $d['data'] <= $ateStr ? (int)$d['saldoMin'] : 0,
                    $dias
                )),
                'movimentosMin' => array_sum(array_column($noPeriodo, 'minutos')),
                'movimentosPorTipo' => $porTipo,
                'hePagaMin' => $hePaga,
                'descontoMin' => $desconto,
                'saldoMin' => $depois['saldoMin'],
                'creditoMin' => $depois['creditoMin'],
                'negativoMin' => $depois['negativoMin'],
                'vencidoMin' => $depois['vencidoMin'],
                'perdidoMin' => $depois['perdidoMin'],
                'lotes' => $depois['lotes'],
                'perdidos' => $depois['perdidos'],
            ];
        }
        return $out;
    }

    private function tipoDoOriginal(?int $id, array $movs): ?string
    {
        foreach ($movs as $m) {
            if ($m['id'] === $id) {
                return $m['tipo'];
            }
        }
        $o = $id !== null ? $this->movs->buscar($id) : null;
        return $o['tipo'] ?? null;
    }

    /**
     * @param int[] $emps
     * @return array<int, string>
     */
    private function modalidades(array $emps): array
    {
        if ($emps === []) {
            return [];
        }
        $out = [];
        foreach ($this->movs->db()->fetchAllAssociative(
            'SELECT emp_number, modalidade FROM hs_hr_employee WHERE emp_number IN (' . implode(',', array_map('intval', $emps)) . ')'
        ) as $l) {
            $out[(int)$l['emp_number']] = $l['modalidade'];
        }
        return $out;
    }

    private static function texto(?string $t): ?string
    {
        $t = trim((string)$t);
        return $t === '' ? null : mb_substr($t, 0, 500);
    }
}
