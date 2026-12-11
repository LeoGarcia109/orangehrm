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

namespace OrangeHRM\Tests\Attendance\Service\Access;

use DateTime;
use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Service\Access\AccessRules;
use OrangeHRM\Attendance\Service\Access\PinRules;
use OrangeHRM\Tests\Util\TestCase;

/**
 * @group Attendance
 */
class PinRulesTest extends TestCase
{
    /**
     * @dataProvider obviousPins
     */
    public function testObviousPinsAreRefused(string $pin): void
    {
        $this->assertTrue(PinRules::isObvious($pin), $pin);
    }

    public function obviousPins(): array
    {
        return array_map(fn ($p) => [$p], [
            '123456', '654321', '000000', '999999', '012345', '890123', '121212',
            '123123', '112233', '111222', '101010', '898989',
        ]);
    }

    /**
     * @dataProvider fairPins
     */
    public function testFairPinsPass(string $pin): void
    {
        $this->assertFalse(PinRules::isObvious($pin), $pin);
        PinRules::assertAcceptable($pin);
    }

    public function fairPins(): array
    {
        return array_map(fn ($p) => [$p], ['482913', '730561', '264809', '915372']);
    }

    public function testTheBirthdayIsRefused(): void
    {
        $birth = new DateTime('1990-12-05');
        $this->assertTrue(PinRules::isObvious('051290', $birth));
        $this->assertTrue(PinRules::isObvious('901205', $birth));
        $this->assertTrue(PinRules::isObvious('051219', $birth));
        $this->assertFalse(PinRules::isObvious('482913', $birth));
    }

    public function testOnlySixDigits(): void
    {
        foreach (['12345', '1234567', 'abcdef', '48 913'] as $pin) {
            try {
                PinRules::assertAcceptable($pin);
                $this->fail($pin);
            } catch (AccessRuleException $e) {
                $this->assertStringContainsString('6 numeros', $e->getMessage());
            }
        }
    }

    public function testFiveWrongPinsLockForFifteenMinutes(): void
    {
        $now = new DateTime('2026-12-10 08:00:00');
        [$failed, $until] = PinRules::afterFailure(3, 5, 15, $now);
        $this->assertSame(4, $failed);
        $this->assertNull($until);
        [$failed, $until] = PinRules::afterFailure(4, 5, 15, $now);
        $this->assertSame(5, $failed);
        $this->assertSame('2026-12-10 08:15:00', $until->format('Y-m-d H:i:s'));
        $this->assertTrue(PinRules::isLocked($until, new DateTime('2026-12-10 08:14:59')));
        $this->assertFalse(PinRules::isLocked($until, new DateTime('2026-12-10 08:15:00')));
        $this->assertSame(1, PinRules::attemptsLeft(4, 5));
    }

    public function testIdentityCheck(): void
    {
        $this->assertTrue(AccessRules::sameCpf('025.114.385-69', '02511438569'));
        $this->assertFalse(AccessRules::sameCpf('02511438560', '02511438569'));
        $this->assertFalse(AccessRules::sameCpf('', ''));
        $this->assertTrue(AccessRules::sameDate('1990-12-05', new DateTime('1990-12-05')));
        $this->assertFalse(AccessRules::sameDate('1990-12-06', new DateTime('1990-12-05')));
        $this->assertFalse(AccessRules::sameDate('1990-12-05', null));
    }

    public function testStatusForTheHrScreen(): void
    {
        $now = new DateTime('2026-12-10 08:00');
        $later = new DateTime('2026-12-17 08:00');
        $this->assertSame(AccessRules::STATUS_NO_LINK, AccessRules::status(false, false, null, null, false, null, $now));
        $this->assertSame(AccessRules::STATUS_INCOMPLETE, AccessRules::status(false, false, null, null, false, 'CPF', $now));
        $this->assertSame(AccessRules::STATUS_LINK_SENT, AccessRules::status(false, false, null, $later, false, null, $now));
        $this->assertSame(AccessRules::STATUS_LINK_EXPIRED, AccessRules::status(false, false, null, null, true, null, $now));
        $this->assertSame(AccessRules::STATUS_REGISTERED, AccessRules::status(true, true, null, null, false, null, $now));
        $this->assertSame(
            AccessRules::STATUS_LOCKED,
            AccessRules::status(true, true, new DateTime('2026-12-10 08:10'), null, false, null, $now)
        );
        // usuario sem PIN (RH/Admin antigos) nao conta como cadastrado
        $this->assertSame(AccessRules::STATUS_NO_LINK, AccessRules::status(true, false, null, null, false, null, $now));
    }

    public function testWhatsappNumber(): void
    {
        $this->assertSame('5573991243342', AccessRules::whatsappNumber('(73) 99124-3342'));
        $this->assertSame('557398866194', AccessRules::whatsappNumber('(73) 9886-6194'));
        $this->assertSame('5573991243342', AccessRules::whatsappNumber('+55 73 99124-3342'));
        $this->assertNull(AccessRules::whatsappNumber('123'));
        $this->assertNull(AccessRules::whatsappNumber(null));
    }
}
