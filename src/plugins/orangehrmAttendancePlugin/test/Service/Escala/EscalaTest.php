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
use OrangeHRM\Attendance\Service\Escala\Escala;
use OrangeHRM\Attendance\Service\Escala\FaseDesconhecidaException;
use OrangeHRM\Attendance\Service\Escala\Jornada;
use PHPUnit\Framework\TestCase;

/**
 * @group Attendance
 * @group Escala
 */
class EscalaTest extends TestCase
{
    public static function dozePorTrintaESeis(): Escala
    {
        return new Escala(1, 'ESCALA 12X36 06:00 AS 18:00', Escala::TIPO_CICLO, '12X36', [
            Escala::DIA_CICLO => Jornada::deHorarios(['06:00', '12:00', '13:00', '18:00']),
        ]);
    }

    public static function comercial(): Escala
    {
        $semana = Jornada::deHorarios(['08:00', '12:00', '14:00', '18:00']);
        return new Escala(2, 'COMERCIAL 08:00 AS 18:00', Escala::TIPO_SEMANAL, 'COMERCIAL', [
            1 => $semana, 2 => $semana, 3 => $semana, 4 => $semana, 5 => $semana,
            6 => Jornada::deHorarios(['08:00', '12:00']),
        ]);
    }

    public static function noturna(): Escala
    {
        return new Escala(3, 'ESCALA 18:00 AS 06:00', Escala::TIPO_CICLO, '12X36', [
            Escala::DIA_CICLO => Jornada::deHorarios(['18:00', '00:00', '01:00', '06:00']),
        ]);
    }

    private function d(string $s): DateTimeImmutable
    {
        return new DateTimeImmutable($s);
    }

    public function testJornadaDo12x36TemOnzeHorasPrevistas(): void
    {
        $j = Jornada::deHorarios(['06:00', '12:00', '13:00', '18:00']);
        $this->assertSame(660, $j->previstaMinutos());
        $this->assertFalse($j->atravessaMeiaNoite());
        $this->assertSame('06:00-12:00 / 13:00-18:00', $j->resumo());
    }

    public function testJornadaNoturnaAtravessaAMeiaNoiteEContinuaContando(): void
    {
        $j = Jornada::deHorarios(['18:00', '00:00', '01:00', '06:00']);
        $this->assertSame([[1080, 1440], [1500, 1800]], $j->periodos());
        $this->assertSame(660, $j->previstaMinutos());
        $this->assertTrue($j->atravessaMeiaNoite());
        $this->assertSame(['18:00', '00:00', '01:00', '06:00'], $j->horarios());
    }

    public function testJornadaDeUmPeriodoSoQueViraANoite(): void
    {
        $j = Jornada::deHorarios(['23:50', '05:50']);
        $this->assertSame(360, $j->previstaMinutos());
        $this->assertTrue($j->atravessaMeiaNoite());
    }

    public function testJornadaRecusaHorarioSemPar(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Jornada::deHorarios(['08:00', '12:00', '14:00']);
    }

    public function testJornadaRecusaHorarioInvalido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Jornada::deHorarios(['25:00', '12:00']);
    }

    public function testCicloDaFaseTrabalhaDiaSimDiaNao(): void
    {
        $e = self::dozePorTrintaESeis();
        $ref = $this->d('2026-12-02');
        $this->assertNotNull($e->jornadaDoDia($this->d('2026-12-02'), $ref));
        $this->assertNull($e->jornadaDoDia($this->d('2026-12-03'), $ref));
        $this->assertNotNull($e->jornadaDoDia($this->d('2026-12-04'), $ref));
        // dezembro tem 31 dias: 31/12 e' folga e 01/01 e' plantao (o ciclo nao "pula" o mes)
        $this->assertNull($e->jornadaDoDia($this->d('2026-12-31'), $ref));
        $this->assertNotNull($e->jornadaDoDia($this->d('2027-01-01'), $ref));
    }

    public function testCicloFuncionaParaTrasDaReferencia(): void
    {
        $e = self::dozePorTrintaESeis();
        $ref = $this->d('2026-12-02');
        $this->assertNotNull($e->jornadaDoDia($this->d('2026-11-30'), $ref));
        $this->assertNull($e->jornadaDoDia($this->d('2026-12-01'), $ref));
        $this->assertNotNull($e->jornadaDoDia($this->d('2026-10-01'), $ref)); // 62 dias antes
    }

    public function testDuasPessoasNaMesmaEscalaComFasesTrocadasCobremTodosOsDias(): void
    {
        $e = self::dozePorTrintaESeis();
        $a = $this->d('2026-12-01');
        $b = $this->d('2026-12-02');
        for ($i = 0; $i < 31; $i++) {
            $dia = $this->d('2026-12-01')->modify("+{$i} day");
            $this->assertNotSame(
                $e->jornadaDoDia($dia, $a) === null,
                $e->jornadaDoDia($dia, $b) === null,
                $dia->format('Y-m-d')
            );
        }
    }

    public function testCicloSemFaseAvisa(): void
    {
        $this->expectException(FaseDesconhecidaException::class);
        self::dozePorTrintaESeis()->jornadaDoDia($this->d('2026-12-02'), null);
    }

    public function testPlantaoNaoParaNoFeriado(): void
    {
        $e = self::dozePorTrintaESeis();
        $this->assertNotNull($e->jornadaDoDia($this->d('2026-12-24'), $this->d('2026-12-02'), true));
        $this->assertNotNull($e->jornadaDoDia($this->d('2026-12-25'), $this->d('2026-12-01'), true));
    }

    public function testComercialFolgaNoDomingoENoFeriadoESabadoTemQuatroHoras(): void
    {
        $e = self::comercial();
        $this->assertSame(480, $e->jornadaDoDia($this->d('2026-12-07'), null)->previstaMinutos()); // segunda
        $this->assertSame(240, $e->jornadaDoDia($this->d('2026-12-05'), null)->previstaMinutos()); // sabado
        $this->assertNull($e->jornadaDoDia($this->d('2026-12-06'), null)); // domingo
        $this->assertNull($e->jornadaDoDia($this->d('2026-12-25'), null, true)); // Natal (sexta)
        $this->assertSame(44 * 60, $e->minutosPorSemana());
    }

    public function testDozePorTrintaESeisDaTrintaEOitoHorasEMeiaPorSemanaEmMedia(): void
    {
        $this->assertSame(2310, self::dozePorTrintaESeis()->minutosPorSemana());
    }

    public function testNaoRegistraPontoNuncaEsperaNada(): void
    {
        $e = new Escala(9, 'Nao registra', Escala::TIPO_NAO_REGISTRA, 'NAO_REGISTRA', []);
        $this->assertNull($e->jornadaDoDia($this->d('2026-12-07'), null));
        $this->assertFalse($e->registraPonto());
        $this->assertSame(0, $e->minutosPorSemana());
    }

    public function testCicloSemJornadaERecusado(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Escala(null, 'x', Escala::TIPO_CICLO, '12X36', []);
    }
}
