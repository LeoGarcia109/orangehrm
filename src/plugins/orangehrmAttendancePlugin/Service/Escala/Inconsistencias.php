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

/**
 * As verificacoes de inconsistencia da regra (as 6 da Solides, mais 2 que o
 * Orange precisa porque ainda nao tem as justificativas dela).
 */
final class Inconsistencias
{
    public const FALTA = 'FALTA';
    public const SEM_INTERVALO = 'SEM_INTERVALO';
    public const HE_DIA = 'HE_DIA';
    public const HE_SEMANA = 'HE_SEMANA';
    public const SALDO_NEGATIVO = 'SALDO_NEGATIVO';
    public const INTERJORNADA = 'INTERJORNADA';
    // Alem da Solides
    public const JORNADA_MAXIMA = 'JORNADA_MAXIMA';
    public const BATIDA_SEM_PAR = 'BATIDA_SEM_PAR';
    public const FASE_DESCONHECIDA = 'FASE_DESCONHECIDA';

    public const TIPOS = [
        self::FALTA => 'Falta',
        self::SEM_INTERVALO => 'Falta de intervalo',
        self::HE_DIA => 'Hora extra acima do limite no dia',
        self::HE_SEMANA => 'Hora extra acima do limite na semana',
        self::SALDO_NEGATIVO => 'Saldo negativo acima do limite no dia',
        self::INTERJORNADA => 'Interjornada menor que o minimo',
        self::JORNADA_MAXIMA => 'Jornada acima do maximo',
        self::BATIDA_SEM_PAR => 'Entrada sem saida',
        self::FASE_DESCONHECIDA => '12x36 sem fase cadastrada',
    ];

    private RegraPonto $regra;

    public function __construct(RegraPonto $regra)
    {
        $this->regra = $regra;
    }

    /**
     * @param array<int, array<string, mixed>> $dias saida de ApuracaoPeriodo (em ordem de data)
     * @return array<int, array{data:string, tipo:string, detalhe:string}>
     */
    public function verificar(array $dias): array
    {
        $achados = [];
        $heDia = (int)$this->regra->get('alertaHeDiaMin');
        $heSemana = (int)$this->regra->get('alertaHeSemanaMin');
        $negativo = (int)$this->regra->get('alertaSaldoNegativoMin');
        // Descartado pelo RH em 11/12/2026 (030): o negativo e' descontado na folha.
        $alertaNegativo = (bool)$this->regra->get('alertaSaldoNegativoAtivo');
        $interjornada = (int)$this->regra->get('interjornadaMin');
        $maxima = (int)$this->regra->get('jornadaMaximaMin');

        $semana = [];
        $ultimaSaida = null; // [data, minuto absoluto]
        foreach ($dias as $d) {
            $data = $d['data'];
            if ($d['faseDesconhecida']) {
                $achados[] = $this->item($data, self::FASE_DESCONHECIDA, 'Sem a data de referencia nao da para saber se o dia e de plantao');
            }
            if ($d['situacao'] === ApuracaoDia::FALTA) {
                $achados[] = $this->item($data, self::FALTA, 'Previsto ' . self::hm($d['previstaMin']) . ', nenhuma batida');
            }
            if ($d['semIntervalo']) {
                $achados[] = $this->item(
                    $data,
                    self::SEM_INTERVALO,
                    'Intervalo de ' . self::hm($d['intervaloMin']) . ' (minimo ' . self::hm($d['intervaloExigidoMin']) . ')'
                );
            }
            if ($d['extraMin'] > $heDia) {
                $achados[] = $this->item($data, self::HE_DIA, 'Extra de ' . self::hm($d['extraMin']) . ' (limite ' . self::hm($heDia) . ')');
            }
            if ($alertaNegativo && $d['situacao'] !== ApuracaoDia::FALTA && $d['saldoMin'] < -$negativo) {
                $achados[] = $this->item($data, self::SALDO_NEGATIVO, 'Saldo do dia ' . self::hm($d['saldoMin']));
            }
            if ($d['trabalhadasMin'] > $maxima) {
                $achados[] = $this->item($data, self::JORNADA_MAXIMA, 'Trabalhou ' . self::hm($d['trabalhadasMin']) . ' (maximo ' . self::hm($maxima) . ')');
            }
            if ($d['batidaSemPar']) {
                $achados[] = $this->item($data, self::BATIDA_SEM_PAR, 'Ficou uma entrada sem a saida');
            }

            // Interjornada: da ultima saida do dia trabalhado anterior ate a entrada de hoje
            $base = intdiv((new DateTimeImmutable($data))->getTimestamp(), 60);
            if ($d['entradaMin'] !== null) {
                $entrada = $base + $d['entradaMin'];
                if ($ultimaSaida !== null && $entrada - $ultimaSaida < $interjornada) {
                    $achados[] = $this->item(
                        $data,
                        self::INTERJORNADA,
                        'Descanso de ' . self::hm($entrada - $ultimaSaida) . ' (minimo ' . self::hm($interjornada) . ')'
                    );
                }
                $ultimaSaida = $base + $d['saidaMin'];
            }

            // HE na semana (segunda a domingo); o alerta cai no ultimo dia apurado da semana
            $chaveSemana = (new DateTimeImmutable($data))->format('o-W');
            $semana[$chaveSemana]['extra'] = ($semana[$chaveSemana]['extra'] ?? 0) + $d['extraMin'];
            $semana[$chaveSemana]['ultimo'] = $data;
        }
        foreach ($semana as $s) {
            if ($s['extra'] > $heSemana) {
                $achados[] = $this->item($s['ultimo'], self::HE_SEMANA, 'Extra de ' . self::hm($s['extra']) . ' na semana (limite ' . self::hm($heSemana) . ')');
            }
        }
        usort($achados, fn ($a, $b) => [$a['data'], $a['tipo']] <=> [$b['data'], $b['tipo']]);
        return $achados;
    }

    private function item(string $data, string $tipo, string $detalhe): array
    {
        return ['data' => $data, 'tipo' => $tipo, 'titulo' => self::TIPOS[$tipo], 'detalhe' => $detalhe];
    }

    public static function hm(int $minutos): string
    {
        $neg = $minutos < 0;
        $minutos = abs($minutos);
        return ($neg ? '-' : '') . sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }
}
