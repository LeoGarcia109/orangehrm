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

use OrangeHRM\Attendance\Service\Escala\ApuracaoDia;
use OrangeHRM\Attendance\Service\Escala\Jornada;
use OrangeHRM\Attendance\Service\Escala\RegraPonto;
use PHPUnit\Framework\TestCase;

/**
 * Os casos sao dias reais do espelho da Solides (sem nome), com o saldo
 * que ela deu.
 *
 * @group Attendance
 * @group Escala
 */
class ApuracaoDiaTest extends TestCase
{
    private ApuracaoDia $apuracao;

    protected function setUp(): void
    {
        $this->apuracao = new ApuracaoDia(new RegraPonto());
    }

    /**
     * "18:04 22:35 | 23:35 06:08" -> pares em minutos do dia da jornada
     */
    private function pares(string ...$h): array
    {
        $j = Jornada::deHorarios($h);
        return $j->periodos();
    }

    public function testPlantaoNoturnoTemFictaNoSaldo(): void
    {
        // 12x36 18:00-06:00: trabalhou 11:04, previsto 11:00, saldo 00:51 na Solides
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['18:00', '00:00', '01:00', '06:00']),
            $this->pares('18:04', '22:35', '23:35', '06:08')
        );
        $this->assertSame(664, $r['trabalhadasMin']);
        $this->assertSame(360, $r['noturnasMin']); // 22:00-22:35 + 23:35-05:00
        $this->assertSame(51, $r['fictaMin']);     // 360 / 7
        $this->assertSame(0, $r['diferencaToleradaMin']); // +4 esta na tolerancia
        $this->assertSame(51, $r['saldoMin']);
        $this->assertSame(ApuracaoDia::TRABALHO, $r['situacao']);
    }

    public function testPlantaoNoturnoComExtraForaDaTolerancia(): void
    {
        // 18:09 22:33 | 23:30 06:20 -> 11:14 trabalhadas, saldo 01:05 (14 + 51)
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['18:00', '00:00', '01:00', '06:00']),
            $this->pares('18:09', '22:33', '23:30', '06:20')
        );
        $this->assertSame(674, $r['trabalhadasMin']);
        $this->assertSame(51, $r['fictaMin']); // 363 / 7 = 51,86 -> 51
        $this->assertSame(65, $r['saldoMin']);
    }

    public function testPlantaoAteMeiaNoiteGanhaDezesseteMinutos(): void
    {
        // 12:00 16:03 | 17:03 00:00 -> 11:00 trabalhadas, saldo 00:17 (120 noturnos / 7)
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['10:00', '16:00', '17:00', '22:00']),
            $this->pares('12:00', '16:03', '17:03', '00:00')
        );
        $this->assertSame(660, $r['trabalhadasMin']);
        $this->assertSame(17, $r['saldoMin']);
    }

    /**
     * @dataProvider tolerancia
     */
    public function testToleranciaDeCincoMinutosZeraOuContaInteiro(string $saida, int $saldo): void
    {
        // comercial 08:00-12:00 / 14:00-18:00 = 8h previstas
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['08:00', '12:00', '14:00', '18:00']),
            $this->pares('08:00', '12:00', '14:00', $saida)
        );
        $this->assertSame($saldo, $r['saldoMin']);
    }

    public function tolerancia(): array
    {
        return [
            'saiu 7 min antes: -7 inteiro' => ['17:53', -7],
            'saiu 5 min antes: zero' => ['17:55', 0],
            'saiu 2 min depois: zero' => ['18:02', 0],
            'saiu 5 min depois: zero' => ['18:05', 0],
            'saiu 6 min depois: +6 inteiro' => ['18:06', 6],
            'saiu 35 min depois' => ['18:35', 35],
        ];
    }

    public function testFaltaDescontaODiaInteiroDoBanco(): void
    {
        $r = $this->apuracao->apurar(Jornada::deHorarios(['06:00', '12:00', '13:00', '18:00']), []);
        $this->assertSame(ApuracaoDia::FALTA, $r['situacao']);
        $this->assertSame(-660, $r['saldoMin']);
    }

    public function testAtestadoAbonaOPrevisto(): void
    {
        $r = $this->apuracao->apurar(Jornada::deHorarios(['08:00', '12:00', '14:00', '18:00']), [], true);
        $this->assertSame(ApuracaoDia::ABONADO, $r['situacao']);
        $this->assertSame(480, $r['abonoMin']);
        $this->assertSame(0, $r['saldoMin']);
    }

    public function testTrabalhoNaFolgaVaiInteiroParaOBanco(): void
    {
        $r = $this->apuracao->apurar(null, $this->pares('08:00', '12:00'));
        $this->assertSame(ApuracaoDia::FOLGA_TRABALHADA, $r['situacao']);
        $this->assertSame(240, $r['saldoMin']);
        $this->assertSame(240, $r['extraMin']);
    }

    public function testFolgaSemBatidaNaoMexeNoSaldo(): void
    {
        $r = $this->apuracao->apurar(null, []);
        $this->assertSame(ApuracaoDia::FOLGA, $r['situacao']);
        $this->assertSame(0, $r['saldoMin']);
    }

    public function testJornadaLongaSemIntervaloEApontada(): void
    {
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['06:00', '12:00', '13:00', '18:00']),
            $this->pares('06:00', '18:00')
        );
        $this->assertTrue($r['semIntervalo']);
        $this->assertSame(60, $r['intervaloExigidoMin']);
        $this->assertSame(60, $r['saldoMin']); // 12h trabalhadas contra 11h previstas
    }

    public function testIntervaloCurtoEApontado(): void
    {
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['06:00', '12:00', '13:00', '18:00']),
            $this->pares('06:00', '12:00', '12:40', '18:00')
        );
        $this->assertTrue($r['semIntervalo']);
        $this->assertSame(40, $r['intervaloMin']);
    }

    public function testHoristaDeQuatroHorasNaoPrecisaDeIntervalo(): void
    {
        $r = $this->apuracao->apurar(Jornada::deHorarios(['16:00', '20:00']), $this->pares('16:00', '20:00'));
        $this->assertFalse($r['semIntervalo']);
        $this->assertSame(0, $r['saldoMin']);
    }

    public function testNoturnaSemFictaQuandoDesligada(): void
    {
        $a = new ApuracaoDia(new RegraPonto(['noturnaFicta' => false]));
        $r = $a->apurar(Jornada::deHorarios(['18:00', '00:00', '01:00', '06:00']), $this->pares('18:04', '22:35', '23:35', '06:08'));
        $this->assertSame(0, $r['fictaMin']);
        $this->assertSame(0, $r['saldoMin']);
    }

    public function testMinutosNoturnosEmVariosDias(): void
    {
        // 20:00 do dia ate 08:00 do outro: 22:00-05:00 = 7h
        $this->assertSame(420, $this->apuracao->minutosNoturnos(1200, 1920));
        // madrugada do proprio dia: 00:00-05:00
        $this->assertSame(300, $this->apuracao->minutosNoturnos(0, 360));
        // so diurno
        $this->assertSame(0, $this->apuracao->minutosNoturnos(480, 1080));
    }

    public function testJornadaAcimaDoMaximo(): void
    {
        $r = $this->apuracao->apurar(
            Jornada::deHorarios(['06:00', '12:00', '13:00', '18:00']),
            $this->pares('06:00', '12:00', '13:00', '19:30')
        );
        $this->assertTrue($r['jornadaExcedida']);
    }
}
