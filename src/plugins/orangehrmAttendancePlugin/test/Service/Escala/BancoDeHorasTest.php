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
use OrangeHRM\Attendance\Service\Escala\BancoDeHoras;
use OrangeHRM\Attendance\Service\Escala\RegraPonto;
use PHPUnit\Framework\TestCase;

/**
 * @group Attendance
 * @group Escala
 */
class BancoDeHorasTest extends TestCase
{
    private function banco(array $regra = []): BancoDeHoras
    {
        return new BancoDeHoras(new RegraPonto($regra));
    }

    private function mov(string $comp, int $min, string $tipo): array
    {
        return ['competencia' => $comp, 'minutos' => $min, 'tipo' => $tipo];
    }

    public function testSaldoESomaDasCompetencias(): void
    {
        $r = $this->banco()->calcular(['2026-10' => 300, '2026-11' => 120], [], new DateTimeImmutable('2026-12-10'));
        $this->assertSame(420, $r['saldoMin']);
        $this->assertSame(0, $r['negativoMin']);
        $this->assertSame(['2026-10', '2026-11'], array_column($r['lotes'], 'competencia'));
        $this->assertSame('2027-04', $r['lotes'][0]['validade']);
    }

    public function testHoraExtraPagaSaiDoCreditoMaisAntigo(): void
    {
        $r = $this->banco()->calcular(
            ['2026-10' => 300, '2026-11' => 120],
            [$this->mov('2026-12', -360, BancoDeHoras::HE_PAGA)],
            new DateTimeImmutable('2026-12-21')
        );
        $this->assertSame(60, $r['saldoMin']);
        $this->assertSame([['competencia' => '2026-11', 'validade' => '2027-05', 'vencida' => false, 'saldoMin' => 60]], $r['lotes']);
    }

    public function testNegativoDoMesConsomeOCreditoAntigoEOQueFaltaFicaNegativo(): void
    {
        $r = $this->banco()->calcular(['2026-10' => 100, '2026-11' => -250], [], new DateTimeImmutable('2026-12-01'));
        $this->assertSame(-150, $r['saldoMin']);
        $this->assertSame(-150, $r['negativoMin']);
        $this->assertSame([], $r['lotes']);
    }

    public function testDescontoNaFolhaZeraONegativo(): void
    {
        $r = $this->banco()->calcular(
            ['2026-11' => -150, '2026-12' => 90],
            [$this->mov('2026-12', 60, BancoDeHoras::DESCONTO_FOLHA)],
            new DateTimeImmutable('2026-12-20')
        );
        // -150 + 90 = -60; descontado 60 -> zero
        $this->assertSame(0, $r['saldoMin']);
        $this->assertSame(0, $r['negativoMin']);
    }

    public function testCreditoDepoisDoNegativoPrimeiroCobreONegativo(): void
    {
        $r = $this->banco()->calcular(['2026-10' => -60, '2026-11' => 100], [], new DateTimeImmutable('2026-12-01'));
        $this->assertSame(40, $r['saldoMin']);
        $this->assertSame([['competencia' => '2026-11', 'validade' => '2027-05', 'vencida' => false, 'saldoMin' => 40]], $r['lotes']);
    }

    public function testEstornoDaHoraExtraDevolveOSaldo(): void
    {
        $r = $this->banco()->calcular(
            ['2026-11' => 200],
            [
                $this->mov('2026-12', -120, BancoDeHoras::HE_PAGA),
                $this->mov('2026-12', 120, BancoDeHoras::ESTORNO),
            ],
            new DateTimeImmutable('2026-12-21')
        );
        $this->assertSame(200, $r['saldoMin']);
    }

    public function testVencidoMantidoContinuaNoSaldoMarcado(): void
    {
        // competencia 05/2026 vale ate 11/2026; em 12/2026 ja venceu
        $r = $this->banco()->calcular(['2026-05' => 90, '2026-11' => 30], [], new DateTimeImmutable('2026-12-05'));
        $this->assertSame(120, $r['saldoMin']);
        $this->assertSame(90, $r['vencidoMin']);
        $this->assertTrue($r['lotes'][0]['vencida']);
        $this->assertFalse($r['lotes'][1]['vencida']);
        $this->assertSame(0, $r['perdidoMin']);
    }

    public function testVencidoMantidoEOPrimeiroASerPago(): void
    {
        $r = $this->banco()->calcular(
            ['2026-05' => 90, '2026-11' => 30],
            [$this->mov('2026-12', -90, BancoDeHoras::HE_PAGA)],
            new DateTimeImmutable('2026-12-21')
        );
        $this->assertSame(30, $r['saldoMin']);
        $this->assertSame(0, $r['vencidoMin']);
    }

    public function testVencidoZeradoSaiDoSaldo(): void
    {
        $r = $this->banco(['bhVencimento' => 'ZERAR'])->calcular(
            ['2026-05' => 90, '2026-11' => 30],
            [],
            new DateTimeImmutable('2026-12-05')
        );
        $this->assertSame(30, $r['saldoMin']);
        $this->assertSame(90, $r['perdidoMin']);
        $this->assertSame('2026-05', $r['perdidos'][0]['competencia']);
    }

    public function testComZerarONegativoNaoUsaCreditoJaVencido(): void
    {
        // 05/2026 vence no fim de 11/2026; o negativo de 12/2026 chega depois
        $r = $this->banco(['bhVencimento' => 'ZERAR'])->calcular(
            ['2026-05' => 90, '2026-12' => -30],
            [],
            new DateTimeImmutable('2026-12-20')
        );
        $this->assertSame(-30, $r['saldoMin']);
        $this->assertSame(90, $r['perdidoMin']);
    }

    public function testValidadeSegueARegra(): void
    {
        $r = $this->banco(['bhValidadeMeses' => 3])->calcular(['2026-08' => 10], [], new DateTimeImmutable('2026-12-01'));
        $this->assertSame('2026-11', $r['lotes'][0]['validade']);
        $this->assertTrue($r['lotes'][0]['vencida']);
    }

    public function testSaldoInicialDaSolides(): void
    {
        $r = $this->banco()->calcular(
            ['2026-12' => 30],
            [$this->mov('2026-11', 600, BancoDeHoras::SALDO_INICIAL)],
            new DateTimeImmutable('2026-12-20')
        );
        $this->assertSame(630, $r['saldoMin']);
        $this->assertSame('2026-11', $r['lotes'][0]['competencia']);
    }

    /**
     * @dataProvider sinaisErrados
     */
    public function testMovimentoComSinalErradoERecusado(string $tipo, int $min): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->banco()->calcular([], [$this->mov('2026-12', $min, $tipo)], new DateTimeImmutable('2026-12-20'));
    }

    public function sinaisErrados(): array
    {
        return [
            'hora extra paga positiva' => [BancoDeHoras::HE_PAGA, 60],
            'desconto negativo' => [BancoDeHoras::DESCONTO_FOLHA, -60],
            'estorno zero' => [BancoDeHoras::ESTORNO, 0],
            'tipo desconhecido' => ['AJUSTE', 10],
        ];
    }

    public function testApuradoPorCompetenciaSoAteAVespera(): void
    {
        $dias = [
            ['data' => '2026-11-30', 'saldoMin' => 10],
            ['data' => '2026-12-01', 'saldoMin' => 20],
            ['data' => '2026-12-02', 'saldoMin' => -5],
            ['data' => '2026-12-03', 'saldoMin' => 99],
        ];
        $this->assertSame(['2026-11' => 10, '2026-12' => 15], BancoDeHoras::apuradoPorCompetencia($dias, '2026-12-02'));
        $this->assertSame(['2026-12' => 15], BancoDeHoras::apuradoPorCompetencia($dias, '2026-12-02', '2026-12-01'));
    }

    public function testRegraRecusaVencimentoEInicioInvalidos(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RegraPonto(['bhVencimento' => 'PAGAR']);
    }

    public function testRegraRecusaInicioInvalido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RegraPonto(['bhInicio' => '2026-02-30']);
    }

    public function testRegraAceitaInicioVazio(): void
    {
        $this->assertNull((new RegraPonto(['bhInicio' => '']))->bhInicio());
        $this->assertSame('2026-12-20', (new RegraPonto(['bhInicio' => '2026-12-20']))->bhInicio());
    }
}
