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

/**
 * Apura um periodo inteiro de uma pessoa: escolhe a escala vigente de cada
 * dia, distribui as batidas pelos dias de jornada, apura dia a dia, soma e
 * separa o saldo por competencia do banco de horas. Sem banco de dados: quem
 * chama traz tudo (ApuracaoService le do MySQL; os testes montam na mao).
 */
final class ApuracaoPeriodo
{
    /** Folga para considerar uma batida depois da meia-noite como parte do plantao da vespera. */
    public const FOLGA_FIM_PLANTAO_MIN = 180;

    private RegraPonto $regra;
    private ApuracaoDia $dia;

    public function __construct(RegraPonto $regra)
    {
        $this->regra = $regra;
        $this->dia = new ApuracaoDia($regra);
    }

    /**
     * @param array<int, array{inicio:string, escala:Escala, referencia:?string}> $vigencias em ordem de inicio
     * @param array<int, array{in:DateTimeInterface, out:?DateTimeInterface}> $batidas hora local da pessoa
     * @param array<string, string> $feriados 'Y-m-d' => nome
     * @param array<string, true> $abonos 'Y-m-d' => true
     * @return array{dias: array<int, array<string, mixed>>, totais: array<string, int>, competencias: array<int, array<string, mixed>>}
     */
    public function apurar(
        DateTimeInterface $inicio,
        DateTimeInterface $fim,
        array $vigencias,
        array $batidas,
        array $feriados = [],
        array $abonos = [],
        ?DateTimeInterface $hoje = null
    ): array {
        $ini = new DateTimeImmutable($inicio->format('Y-m-d'));
        $fimD = new DateTimeImmutable($fim->format('Y-m-d'));
        $hoje = $hoje ? new DateTimeImmutable($hoje->format('Y-m-d')) : new DateTimeImmutable('today');

        // 1. O previsto de cada dia (inclui a vespera, para o plantao que vira a noite)
        $previsto = [];
        for ($d = $ini->modify('-1 day'); $d <= $fimD; $d = $d->modify('+1 day')) {
            $previsto[$d->format('Y-m-d')] = $this->previstoDoDia($d, $vigencias, $feriados);
        }

        // 2. Cada par entrada/saida vai para o dia da jornada a que pertence
        $pares = [];
        $semPar = [];
        foreach ($batidas as $b) {
            $in = $b['in'];
            $diaIn = new DateTimeImmutable($in->format('Y-m-d'));
            $minIn = (int)$in->format('G') * 60 + (int)$in->format('i');
            $chave = $diaIn->format('Y-m-d');
            $offset = 0;
            $vespera = $diaIn->modify('-1 day')->format('Y-m-d');
            $jv = $previsto[$vespera]['jornada'] ?? null;
            if ($jv instanceof Jornada && $jv->atravessaMeiaNoite()
                && $minIn < $jv->saida() - 1440 + self::FOLGA_FIM_PLANTAO_MIN
                && $this->previstoComecaDepois($previsto[$chave]['jornada'] ?? null, $minIn)
            ) {
                $chave = $vespera;
                $offset = 1440;
            }
            if ($b['out'] === null) {
                $semPar[$chave] = true;
                continue;
            }
            $inTs = intdiv($in->getTimestamp(), 60);
            $outTs = intdiv($b['out']->getTimestamp(), 60);
            $a = $minIn + $offset;
            $pares[$chave][] = [$a, $a + ($outTs - $inTs)];
        }

        // 3. Dia a dia
        $dias = [];
        $totais = [
            'previstaMin' => 0, 'trabalhadasMin' => 0, 'abonoMin' => 0, 'noturnasMin' => 0,
            'fictaMin' => 0, 'saldoMin' => 0, 'extraMin' => 0, 'faltas' => 0,
        ];
        $competencias = [];
        for ($d = $ini; $d <= $fimD; $d = $d->modify('+1 day')) {
            $k = $d->format('Y-m-d');
            $p = $previsto[$k];
            $semBatida = !isset($pares[$k]) && !isset($semPar[$k]);
            if ($k > $hoje->format('Y-m-d') || ($k === $hoje->format('Y-m-d') && $semBatida)) {
                // Dia que ainda nao aconteceu (ou hoje, antes da primeira batida):
                // mostra o previsto, mas nao cobra falta nem mexe no saldo.
                $r = $this->dia->apurar(null, [], false, false);
                $r['situacao'] = ApuracaoDia::A_APURAR;
                $r['previstaMin'] = $p['jornada'] ? $p['jornada']->previstaMinutos() : 0;
                $r['horarioPrevisto'] = $p['jornada'] ? $p['jornada']->resumo() : null;
            } elseif ($p['escala'] !== null && !$p['escala']->registraPonto()) {
                $r = $this->dia->apurar(null, [], false, false);
                $r['situacao'] = ApuracaoDia::NAO_REGISTRA;
            } else {
                $r = $this->dia->apurar($p['jornada'], $pares[$k] ?? [], isset($abonos[$k]), isset($semPar[$k]));
                if ($p['escala'] === null && $r['situacao'] === ApuracaoDia::FOLGA) {
                    $r['situacao'] = ApuracaoDia::SEM_ESCALA;
                }
            }
            $r['data'] = $k;
            $r['diaSemana'] = (int)$d->format('N');
            $r['escala'] = $p['escala'] ? $p['escala']->getNome() : null;
            $r['feriado'] = $feriados[$k] ?? null;
            $r['faseDesconhecida'] = $p['faseDesconhecida'];
            $dias[] = $r;

            foreach (['previstaMin', 'trabalhadasMin', 'abonoMin', 'noturnasMin', 'fictaMin', 'saldoMin', 'extraMin'] as $c) {
                if ($c === 'previstaMin' && $r['situacao'] === ApuracaoDia::A_APURAR) {
                    continue; // o previsto do periodo e' o dos dias ja' apurados, para fechar com o saldo
                }
                $totais[$c] += $r[$c];
            }
            if ($r['situacao'] === ApuracaoDia::FALTA) {
                $totais['faltas']++;
            }
            $comp = $this->regra->competenciaDe($d);
            $competencias[$comp] = ($competencias[$comp] ?? 0) + $r['saldoMin'];
        }

        $listaComp = [];
        foreach ($competencias as $comp => $saldo) {
            $listaComp[] = [
                'competencia' => $comp,
                'validade' => $this->regra->validadeDe($comp),
                'vencida' => $this->regra->venceu($comp, $hoje),
                'saldoMin' => $saldo,
            ];
        }

        return ['dias' => $dias, 'totais' => $totais, 'competencias' => $listaComp];
    }

    /**
     * A batida de madrugada so' e' da vespera se o dia de hoje nao tiver uma
     * jornada que ja comecou (ou esteja para comecar) nesse horario.
     */
    private function previstoComecaDepois(?Jornada $hoje, int $minIn): bool
    {
        return !$hoje instanceof Jornada || $minIn < $hoje->entrada() - 120;
    }

    /**
     * @return array{escala:?Escala, jornada:?Jornada, faseDesconhecida:bool}
     */
    private function previstoDoDia(DateTimeImmutable $d, array $vigencias, array $feriados): array
    {
        $vig = self::vigenteEm($d->format('Y-m-d'), $vigencias);
        if ($vig === null) {
            return ['escala' => null, 'jornada' => null, 'faseDesconhecida' => false];
        }
        $ref = $vig['referencia'] ? new DateTimeImmutable($vig['referencia']) : null;
        try {
            $j = $vig['escala']->jornadaDoDia($d, $ref, isset($feriados[$d->format('Y-m-d')]));
            return ['escala' => $vig['escala'], 'jornada' => $j, 'faseDesconhecida' => false];
        } catch (FaseDesconhecidaException $e) {
            return ['escala' => $vig['escala'], 'jornada' => null, 'faseDesconhecida' => true];
        }
    }

    /**
     * A vigencia que vale no dia: a de inicio mais recente que nao passa do dia.
     *
     * @param array<int, array{inicio:string}> $vigencias
     */
    public static function vigenteEm(string $dia, array $vigencias): ?array
    {
        $atual = null;
        foreach ($vigencias as $v) {
            if ($v['inicio'] <= $dia && ($atual === null || $v['inicio'] >= $atual['inicio'])) {
                $atual = $v;
            }
        }
        return $atual;
    }
}
