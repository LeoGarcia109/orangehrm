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

namespace OrangeHRM\Tests\Attendance\Service;

use DateTime;
use OrangeHRM\Attendance\Exception\PunchOwnershipException;
use OrangeHRM\Attendance\Service\PunchOwnershipRules;
use OrangeHRM\Tests\Util\TestCase;

/**
 * A batida e' do funcionario (regra do HRR, 10/12/2026). RH, Admin e gestor
 * nao criam, nao mudam e nao apagam a batida de outra pessoa; corrigir e'
 * pedido do proprio funcionario, que so' o RH decide, e nunca o proprio.
 *
 * @group Attendance
 */
class PunchOwnershipRulesTest extends TestCase
{
    public function testTheOwnerMayWriteHisPunch(): void
    {
        $this->expectNotToPerformAssertions();
        PunchOwnershipRules::assertMayWrite(28, 28);
    }

    public function testNobodyElseMayWriteIt(): void
    {
        try {
            PunchOwnershipRules::assertMayWrite(28, 100);
            $this->fail('RH mexeu na batida de outra pessoa');
        } catch (PunchOwnershipException $e) {
            $this->assertTrue($e->isForbidden());
        }
    }

    public function testAUserWithoutEmployeeIsNeverTheOwner(): void
    {
        $this->assertFalse(PunchOwnershipRules::isOwner(0, 0));
    }

    public function testOnlyTheOwnerRequestsACorrection(): void
    {
        PunchOwnershipRules::assertMayRequest(100, 100);
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertMayRequest(28, 100);
    }

    public function testRhDecidesSomebodyElsesRequest(): void
    {
        $this->expectNotToPerformAssertions();
        PunchOwnershipRules::assertMayDecide('RH', 28, 100);
    }

    /**
     * Ruan (resposta 22) tirava chefe de pista e gestor; o Admin decide
     * (Leandro, 10/12/2026).
     */
    public function testAdminDecidesToo(): void
    {
        $this->expectNotToPerformAssertions();
        PunchOwnershipRules::assertMayDecide('Admin', 1, 100);
    }

    public function testSupervisorAndEssDoNotDecide(): void
    {
        foreach (['Supervisor', 'ESS'] as $role) {
            try {
                PunchOwnershipRules::assertMayDecide($role, 1, 100);
                $this->fail($role . ' decidiu pedido de correcao');
            } catch (PunchOwnershipException $e) {
                $this->assertTrue($e->isForbidden());
            }
        }
    }

    public function testNobodyDecidesHisOwnRequest(): void
    {
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertMayDecide('RH', 28, 28);
    }

    public function testAMissingPunchNeedsTheEntry(): void
    {
        $now = new DateTime('2026-12-10 20:00');
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRequestedTimes(null, new DateTime('2026-12-10 18:00'), $now, false);
    }

    public function testAnExistingRecordMayFixOnlyTheExit(): void
    {
        $this->expectNotToPerformAssertions();
        $now = new DateTime('2026-12-10 20:00');
        PunchOwnershipRules::assertRequestedTimes(null, new DateTime('2026-12-10 18:00'), $now, true);
    }

    public function testSomeTimeHasToBeGiven(): void
    {
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRequestedTimes(null, null, new DateTime(), true);
    }

    public function testTheFutureIsRefused(): void
    {
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRequestedTimes(
            new DateTime('2026-12-11 06:00'),
            null,
            new DateTime('2026-12-10 20:00'),
            true
        );
    }

    public function testTheExitComesAfterTheEntry(): void
    {
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRequestedTimes(
            new DateTime('2026-12-10 18:00'),
            new DateTime('2026-12-10 06:00'),
            new DateTime('2026-12-10 20:00'),
            false
        );
    }

    public function testTooOldIsRefused(): void
    {
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRequestedTimes(
            new DateTime('2026-09-01 06:00'),
            null,
            new DateTime('2026-12-10 20:00'),
            false
        );
    }

    public function testTheLimitComesFromTheSetting(): void
    {
        $this->expectNotToPerformAssertions();
        // 100 dias atras: passa com limite 120 e com 0 (sem limite)
        $now = new DateTime('2026-12-10 20:00');
        $old = new DateTime('2026-09-01 06:00');
        PunchOwnershipRules::assertRequestedTimes($old, null, $now, false, 120);
        PunchOwnershipRules::assertRequestedTimes($old, null, $now, false, 0);
    }

    public function testAShorterLimitRefuses(): void
    {
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRequestedTimes(
            new DateTime('2026-12-01 06:00'),
            null,
            new DateTime('2026-12-10 20:00'),
            false,
            7
        );
    }

    public function testAnOvernightShiftIsFine(): void
    {
        $this->expectNotToPerformAssertions();
        PunchOwnershipRules::assertRequestedTimes(
            new DateTime('2026-12-09 18:00'),
            new DateTime('2026-12-10 06:00'),
            new DateTime('2026-12-10 20:00'),
            false
        );
    }

    public function testARejectionHasToSayWhy(): void
    {
        PunchOwnershipRules::assertRejectNote('Nao estava no posto nesse horario');
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertRejectNote('  ');
    }

    public function testMonthlyLimit(): void
    {
        PunchOwnershipRules::assertMonthlyLimit(50, 0);
        PunchOwnershipRules::assertMonthlyLimit(2, 3);
        $this->expectException(PunchOwnershipException::class);
        PunchOwnershipRules::assertMonthlyLimit(3, 3);
    }
}
