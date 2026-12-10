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
use InvalidArgumentException;
use OrangeHRM\Attendance\Service\Escala\RegraPonto;
use PHPUnit\Framework\TestCase;

/**
 * @group Attendance
 * @group Escala
 */
class RegraPontoTest extends TestCase
{
    /**
     * @dataProvider periodos
     */
    public function testOMesDoPontoVaiDoDia20AoDia19(string $dia, string $inicio, string $fim): void
    {
        [$i, $f] = (new RegraPonto())->periodoDe(new DateTimeImmutable($dia));
        $this->assertSame($inicio, $i->format('Y-m-d'));
        $this->assertSame($fim, $f->format('Y-m-d'));
    }

    public function periodos(): array
    {
        return [
            'dia 19 fecha o periodo' => ['2026-12-19', '2026-11-20', '2026-12-19'],
            'dia 20 ja e o seguinte' => ['2026-12-20', '2026-12-20', '2027-01-19'],
            'virada do ano' => ['2027-01-05', '2026-12-20', '2027-01-19'],
            'fevereiro' => ['2027-02-28', '2027-02-20', '2027-03-19'],
            'marco depois de fevereiro' => ['2027-03-01', '2027-02-20', '2027-03-19'],
            'primeiro dia do periodo' => ['2026-11-20', '2026-11-20', '2026-12-19'],
        ];
    }

    public function testFechamentoEmOutroDia(): void
    {
        [$i, $f] = (new RegraPonto(['diaFechamento' => 25]))->periodoDe(new DateTimeImmutable('2026-12-26'));
        $this->assertSame(['2026-12-26', '2027-01-25'], [$i->format('Y-m-d'), $f->format('Y-m-d')]);
    }

    public function testCompetenciaDoBancoDeHorasEOMesCivil(): void
    {
        $r = new RegraPonto();
        // 25/10 esta no periodo da folha 20/10-19/11, mas no banco de horas e' outubro
        $this->assertSame('2026-10', $r->competenciaDe(new DateTimeImmutable('2026-10-25')));
        $this->assertSame('2026-11', $r->competenciaDe(new DateTimeImmutable('2026-11-01')));
    }

    public function testSaldoValeSeisMesesDepoisDaCompetencia(): void
    {
        $r = new RegraPonto();
        $this->assertSame('2027-05', $r->validadeDe('2026-11'));
        $this->assertSame('2027-06', $r->validadeDe('2026-12'));
        $this->assertFalse($r->venceu('2026-11', new DateTimeImmutable('2027-05-31')));
        $this->assertTrue($r->venceu('2026-11', new DateTimeImmutable('2027-06-01')));
    }

    public function testValidadeConfiguravel(): void
    {
        $r = new RegraPonto(['bhValidadeMeses' => 12]);
        $this->assertSame('2027-11', $r->validadeDe('2026-11'));
    }

    public function testPadraoEOdaSolides(): void
    {
        $r = new RegraPonto();
        $this->assertSame(5, $r->toleranciaMin());
        $this->assertSame(19, $r->diaFechamento());
        $this->assertSame(22 * 60, $r->noturnaInicioMin());
        $this->assertSame(5 * 60, $r->noturnaFimMin());
        $this->assertTrue($r->noturnaFicta());
        $this->assertSame(720, $r->get('jornadaMaximaMin'));
        $this->assertFalse($r->get('heAtiva'));
    }

    public function testRecusaCampoDesconhecido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RegraPonto(['toleranciaMinutos' => 5]);
    }

    public function testRecusaFechamentoDepoisDo28(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RegraPonto(['diaFechamento' => 31]);
    }
}
