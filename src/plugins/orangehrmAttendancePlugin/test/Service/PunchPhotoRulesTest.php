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

use OrangeHRM\Attendance\Exception\PunchRuleException;
use OrangeHRM\Attendance\Service\PunchPhotoRules as F;
use OrangeHRM\Tests\Util\TestCase;

/**
 * Foto na batida (migracao 022): quando e' exigida, o que conta como foto e
 * como se prova que o arquivo e' o da batida.
 *
 * @group Attendance
 * @group PunchPhoto
 */
class PunchPhotoRulesTest extends TestCase
{
    private const SECRET = 'segredo-de-teste';

    private function jpeg(): string
    {
        return "\xFF\xD8\xFF\xE0" . str_repeat('x', 200);
    }

    public function testRequiredModeRefusesASelfPunchWithoutPhoto(): void
    {
        $this->expectException(PunchRuleException::class);
        F::assertPresence(F::MODE_REQUIRED, true, false);
    }

    public function testOptionalAndOffModesAcceptWithoutPhoto(): void
    {
        F::assertPresence(F::MODE_OPTIONAL, true, false);
        F::assertPresence(F::MODE_OFF, true, false);
        $this->addToAssertionCount(2);
    }

    /**
     * Quem esta na frente da camera numa batida por procuracao e' o gestor.
     */
    public function testProxyPunchNeverNeedsAPhoto(): void
    {
        F::assertPresence(F::MODE_REQUIRED, false, false);
        $this->assertFalse(F::shouldStore(F::MODE_REQUIRED, false, true));
    }

    public function testOffModeDropsThePhotoEvenWhenSent(): void
    {
        $this->assertFalse(F::shouldStore(F::MODE_OFF, true, true));
        $this->assertTrue(F::shouldStore(F::MODE_OPTIONAL, true, true));
        $this->assertTrue(F::shouldStore(F::MODE_REQUIRED, true, true));
    }

    public function testMissingSettingMeansRequired(): void
    {
        $this->assertSame(F::MODE_REQUIRED, F::normalizeMode(null));
        $this->assertSame(F::MODE_REQUIRED, F::normalizeMode('talvez'));
    }

    public function testADataUriFromTheCameraIsDecoded(): void
    {
        $photo = F::decode('data:image/jpeg;base64,' . base64_encode($this->jpeg()), 1024);
        $this->assertSame('image/jpeg', $photo['mime']);
        $this->assertSame($this->jpeg(), $photo['content']);
    }

    public function testSomethingThatIsNotAnImageIsRefused(): void
    {
        $this->expectException(PunchRuleException::class);
        F::decode(base64_encode('%PDF-1.4 nao e foto'), 1024);
    }

    public function testATooLargePhotoIsRefused(): void
    {
        $this->expectException(PunchRuleException::class);
        F::decode(base64_encode($this->jpeg()), 100);
    }

    public function testIntegrity(): void
    {
        $content = $this->jpeg();
        $sha = hash('sha256', $content);
        $signature = F::signature(42, 'IN', $sha, self::SECRET);

        $this->assertSame('integra', F::integrity($content, 42, 'IN', $sha, $signature, self::SECRET));
        $this->assertSame('violada', F::integrity($content . 'x', 42, 'IN', $sha, $signature, self::SECRET), 'arquivo trocado');
        $this->assertSame('violada', F::integrity($content, 42, 'OUT', $sha, $signature, self::SECRET), 'foto de outra batida');
        $this->assertSame('ausente', F::integrity(null, 42, 'IN', $sha, $signature, self::SECRET));
    }
}
