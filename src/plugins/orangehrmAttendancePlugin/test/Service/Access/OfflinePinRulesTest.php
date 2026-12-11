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

use OrangeHRM\Attendance\Service\Access\AppPasswordRules;
use OrangeHRM\Attendance\Service\Access\OfflinePinRules;
use OrangeHRM\Tests\Util\TestCase;

/**
 * @group Attendance
 */
class OfflinePinRulesTest extends TestCase
{
    public function testTheProofOnlyComesFromTheRightPin(): void
    {
        $salt = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
        $key = OfflinePinRules::deriveKey('482913', $salt, 1000);
        $msg = OfflinePinRules::message(28, '2026-12-11', '06:02', '-3');
        $this->assertSame('28|2026-12-11 06:02|-3|IN', $msg);
        // a prova da entrada nao serve para a saida
        $this->assertFalse(OfflinePinRules::verify($key, OfflinePinRules::message(28, '2026-12-11', '06:02', '-3', 'OUT'), OfflinePinRules::proof($key, $msg)));
        $proof = OfflinePinRules::proof($key, $msg);
        $this->assertTrue(OfflinePinRules::verify($key, $msg, $proof));
        $wrong = OfflinePinRules::deriveKey('482914', $salt, 1000);
        $this->assertFalse(OfflinePinRules::verify($key, $msg, OfflinePinRules::proof($wrong, $msg)));
        // a prova vale so' para aquela hora
        $this->assertFalse(OfflinePinRules::verify($key, OfflinePinRules::message(28, '2026-12-11', '06:03', '-3'), $proof));
        $this->assertFalse(OfflinePinRules::verify($key, $msg, 'lixo'));
    }

    /**
     * Mesmo calculo do celular (WebCrypto PBKDF2 + HMAC): vetor conhecido.
     */
    public function testKnownVector(): void
    {
        $key = OfflinePinRules::deriveKey('123456', 'sal', 1);
        $this->assertSame(hash_pbkdf2('sha256', '123456', 'sal', 1, 32, true), $key);
        $this->assertSame(64, strlen(OfflinePinRules::verifier($key)));
    }

    public function testAppPassword(): void
    {
        $this->assertTrue(AppPasswordRules::isAcceptable('posto2026'));
        $this->assertTrue(AppPasswordRules::isAcceptable('Ponto#2026x'));
        $this->assertFalse(AppPasswordRules::isAcceptable('abc123'));
        $this->assertFalse(AppPasswordRules::isAcceptable('12345678'));
        $this->assertFalse(AppPasswordRules::isAcceptable('abcdefgh'));
        $this->assertFalse(AppPasswordRules::isAcceptable('posto 2026'));
        $this->assertSame(['pelo menos um numero'], AppPasswordRules::problems('somenteletras'));
    }
}
