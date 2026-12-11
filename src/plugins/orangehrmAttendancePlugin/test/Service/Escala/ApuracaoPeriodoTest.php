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

namespace OrangeHRM\Tests\Attendance\Service\Escala;

use DateTimeImmutable;
use OrangeHRM\Attendance\Service\Escala\ApuracaoDia;
use OrangeHRM\Attendance\Service\Escala\ApuracaoPeriodo;
use OrangeHRM\Attendance\Service\Escala\Escala;
use OrangeHRM\Attendance\Service\Escala\Inconsistencias;
use OrangeHRM\Attendance\Service\Escala\RegraPonto;
use PHPUnit\Framework\TestCase;

/**
 * @group Attendance
 * @group Escala
 */
class ApuracaoPeriodoTest extends TestCase
{
    private function b(string $in, ?string $out): array
    {
        return ['in' => new DateTimeImmutable($in), 'out' => $out ? new DateTimeImmutable($out) : null];
    }

    private function porData(array $dias): array
    {
        $out = [];
        foreach ($dias as $d) {
            $out[$d['data']] = $d;
        }
        return $out;
    }

    public function testPlantaoNoturnoFicaNoDiaEmQueComecou(): void
    {
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::noturna(), 'referencia' => '2026-12-01']];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-02'),
            $vig,
            [
                $this->b('2026-12-01 18:04:30', '2026-12-01 22:35:10'),
                $this->b('2026-12-01 23:35:00', '2026-12-02 06:08:59'),
            ],
            [],
            [],
            new DateTimeImmutable('2026-12-10')
        );
        $d = $this->porData($r['dias']);
        $this->assertSame(664, $d['2026-12-01']['trabalhadasMin']);
        $this->assertSame(51, $d['2026-12-01']['saldoMin']);
        $this->assertSame(ApuracaoDia::FOLGA, $d['2026-12-02']['situacao']);
        $this->assertSame(0, $d['2026-12-02']['trabalhadasMin']);
    }

    public function testBatidaDepoisDaMeiaNoiteVoltaParaOPlantaoDaVespera(): void
    {
        // pausa a meia-noite: o segundo periodo comeca 01:00 do dia seguinte
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::noturna(), 'referencia' => '2026-12-01']];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-02'),
            $vig,
            [
                $this->b('2026-12-01 18:00', '2026-12-02 00:00'),
                $this->b('2026-12-02 01:00', '2026-12-02 06:00'),
            ]
        );
        $d = $this->porData($r['dias']);
        $this->assertSame(660, $d['2026-12-01']['trabalhadasMin']);
        $this->assertSame(0, $d['2026-12-02']['trabalhadasMin']);
        $this->assertSame(60, $d['2026-12-01']['intervaloMin']);
    }

    public function testTrocaDeEscalaNoMeioDoPeriodoNaoReescreveOPassado(): void
    {
        $vig = [
            ['inicio' => '2026-01-01', 'escala' => EscalaTest::comercial(), 'referencia' => null],
            ['inicio' => '2026-12-03', 'escala' => EscalaTest::dozePorTrintaESeis(), 'referencia' => '2026-12-03'],
        ];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-04'),
            $vig,
            []
        );
        $d = $this->porData($r['dias']);
        $this->assertSame(480, $d['2026-12-01']['previstaMin']); // terca, comercial
        $this->assertSame(480, $d['2026-12-02']['previstaMin']);
        $this->assertSame(660, $d['2026-12-03']['previstaMin']); // primeiro plantao
        $this->assertSame(0, $d['2026-12-04']['previstaMin']);   // folga do 12x36
        $this->assertSame('COMERCIAL 08:00 AS 18:00', $d['2026-12-01']['escala']);
        $this->assertSame(-(480 + 480 + 660), $r['totais']['saldoMin']); // tudo falta
        $this->assertSame(3, $r['totais']['faltas']);
    }

    public function testFeriadoNaoEFaltaNoComercial(): void
    {
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::comercial(), 'referencia' => null]];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-25'),
            new DateTimeImmutable('2026-12-25'),
            $vig,
            [],
            ['2026-12-25' => 'Natal'],
            [],
            new DateTimeImmutable('2027-01-31')
        );
        $this->assertSame(ApuracaoDia::FOLGA, $r['dias'][0]['situacao']);
        $this->assertSame('Natal', $r['dias'][0]['feriado']);
    }

    public function testSaldoSeparadoPorCompetenciaComValidade(): void
    {
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::comercial(), 'referencia' => null]];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-10-30'), // sexta
            new DateTimeImmutable('2026-11-02'), // segunda
            $vig,
            [
                $this->b('2026-10-30 08:00', '2026-10-30 12:00'),
                $this->b('2026-10-30 14:00', '2026-10-30 19:00'), // +60 em outubro
                $this->b('2026-11-02 08:00', '2026-11-02 12:00'),
                $this->b('2026-11-02 14:00', '2026-11-02 18:30'), // +30 em novembro
            ],
            [],
            [],
            new DateTimeImmutable('2027-05-10')
        );
        // sabado 31/10 faltou (-240); domingo folga
        $comp = [];
        foreach ($r['competencias'] as $c) {
            $comp[$c['competencia']] = $c;
        }
        $this->assertSame(60 - 240, $comp['2026-10']['saldoMin']);
        $this->assertSame('2027-04', $comp['2026-10']['validade']);
        $this->assertTrue($comp['2026-10']['vencida']);
        $this->assertSame(30, $comp['2026-11']['saldoMin']);
        $this->assertFalse($comp['2026-11']['vencida']);
    }

    public function testCicloSemFaseNaoInventaFalta(): void
    {
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::dozePorTrintaESeis(), 'referencia' => null]];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-02'),
            $vig,
            []
        );
        $this->assertTrue($r['dias'][0]['faseDesconhecida']);
        $this->assertSame(0, $r['totais']['faltas']);
    }

    public function testSemEscalaFicaMarcado(): void
    {
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-01'),
            [],
            []
        );
        $this->assertSame(ApuracaoDia::SEM_ESCALA, $r['dias'][0]['situacao']);
    }

    public function testAsSeisVerificacoes(): void
    {
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::comercial(), 'referencia' => null]];
        $batidas = [
            // seg 07/12: sem intervalo e extra de 2h30 (HE dia)
            $this->b('2026-12-07 08:00', '2026-12-07 18:30'),
            // ter 08/12: sai 22:00 ...
            $this->b('2026-12-08 08:00', '2026-12-08 12:00'),
            $this->b('2026-12-08 14:00', '2026-12-08 22:00'),
            // qua 09/12: ... e volta 07:00 (9h de descanso); sai 12:00 (saldo -4h)
            $this->b('2026-12-09 07:00', '2026-12-09 11:00'),
            // qui 10/12: falta
            // sex 11/12: extra grande para estourar a semana
            $this->b('2026-12-11 06:00', '2026-12-11 12:00'),
            $this->b('2026-12-11 13:00', '2026-12-11 21:00'),
            // sab 12/12: 4h normais
            $this->b('2026-12-12 08:00', '2026-12-12 12:00'),
        ];
        // o alerta de saldo negativo no dia foi descartado (030); aqui ligado para testar
        $regra = new RegraPonto(['alertaSaldoNegativoAtivo' => true]);
        $r = (new ApuracaoPeriodo($regra))->apurar(
            new DateTimeImmutable('2026-12-07'),
            new DateTimeImmutable('2026-12-13'),
            $vig,
            $batidas,
            [],
            [],
            new DateTimeImmutable('2027-01-31')
        );
        $achados = (new Inconsistencias($regra))->verificar($r['dias']);
        $semAlerta = (new Inconsistencias(new RegraPonto()))->verificar($r['dias']);
        $this->assertNotContains(Inconsistencias::SALDO_NEGATIVO, array_column($semAlerta, 'tipo'), 'descartado por padrao');
        $tipos = array_map(fn ($a) => $a['data'] . ' ' . $a['tipo'], $achados);

        $this->assertContains('2026-12-07 ' . Inconsistencias::SEM_INTERVALO, $tipos);
        $this->assertContains('2026-12-07 ' . Inconsistencias::HE_DIA, $tipos);
        $this->assertContains('2026-12-08 ' . Inconsistencias::HE_DIA, $tipos);
        $this->assertContains('2026-12-09 ' . Inconsistencias::INTERJORNADA, $tipos);
        $this->assertContains('2026-12-09 ' . Inconsistencias::SALDO_NEGATIVO, $tipos);
        $this->assertContains('2026-12-10 ' . Inconsistencias::FALTA, $tipos);
        $this->assertContains('2026-12-13 ' . Inconsistencias::HE_SEMANA, $tipos);
        $this->assertNotContains('2026-12-10 ' . Inconsistencias::SALDO_NEGATIVO, $tipos); // falta nao repete
        $this->assertNotContains('2026-12-12 ' . Inconsistencias::FALTA, $tipos);
    }

    public function testDiaQueAindaNaoChegouNaoEFalta(): void
    {
        $vig = [['inicio' => '2026-01-01', 'escala' => EscalaTest::comercial(), 'referencia' => null]];
        $r = (new ApuracaoPeriodo(new RegraPonto()))->apurar(
            new DateTimeImmutable('2026-12-09'), // quarta
            new DateTimeImmutable('2026-12-11'), // sexta
            $vig,
            [$this->b('2026-12-09 08:00', '2026-12-09 12:00'), $this->b('2026-12-09 14:00', '2026-12-09 18:00')],
            [],
            [],
            new DateTimeImmutable('2026-12-10')
        );
        $d = $this->porData($r['dias']);
        $this->assertSame(ApuracaoDia::TRABALHO, $d['2026-12-09']['situacao']);
        $this->assertSame(ApuracaoDia::A_APURAR, $d['2026-12-10']['situacao']); // hoje, sem batida ainda
        $this->assertSame(ApuracaoDia::A_APURAR, $d['2026-12-11']['situacao']);
        $this->assertSame(480, $d['2026-12-11']['previstaMin']);
        $this->assertSame(0, $r['totais']['faltas']);
        $this->assertSame(0, $r['totais']['saldoMin']);
        $this->assertSame(480, $r['totais']['previstaMin']);
    }
}
