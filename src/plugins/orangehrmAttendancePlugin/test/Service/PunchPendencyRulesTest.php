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
use OrangeHRM\Attendance\Service\PunchPendencyRules as R;
use OrangeHRM\Entity\AttendanceRecord;
use OrangeHRM\Tests\Util\TestCase;

/**
 * Pendencia em vez de recusa (migracao 022): quando a batida vai para o
 * gestor, quando e' recusada, e o que cada um pode fazer com ela.
 *
 * @group Attendance
 * @group PunchPendency
 */
class PunchPendencyRulesTest extends TestCase
{
    private const INSIDE = ['valid' => true, 'reason' => null];
    private const OUTSIDE = ['valid' => false, 'reason' => 'outside_allowed_area'];
    private const NO_GPS = ['valid' => false, 'reason' => 'missing_coordinates'];
    private const NO_UNIT = ['valid' => false, 'reason' => 'missing_subunit'];
    private const NO_FENCE = ['valid' => false, 'reason' => 'geofence_not_configured'];

    public function testInsideTheFenceIsAcceptedInBothModes(): void
    {
        foreach ([R::MODE_PENDING, R::MODE_REFUSE] as $mode) {
            $outcome = R::outcome($mode, self::INSIDE, [], false);
            $this->assertSame(R::ACTION_ACCEPT, $outcome['action'], $mode);
            $this->assertSame([], $outcome['reasons']);
        }
    }

    /**
     * @dataProvider pendencyReasons
     */
    public function testEachProblemBecomesAPendencyWithItsReason(array $geofence, array $signals, bool $late, array $reasons): void
    {
        $outcome = R::outcome(R::MODE_PENDING, $geofence, $signals, $late);

        $this->assertSame(R::ACTION_PENDING, $outcome['action']);
        $this->assertSame($reasons, $outcome['reasons']);
        $this->assertNull($outcome['refuse']);
    }

    public function pendencyReasons(): array
    {
        return [
            'fora da cerca' => [self::OUTSIDE, [], false, [R::REASON_OUTSIDE]],
            'sem GPS' => [self::NO_GPS, [], false, [R::REASON_NO_GPS]],
            'GPS suspeito dentro da cerca' => [self::INSIDE, ['PRECISAO_IMPOSSIVEL'], false, [R::REASON_FAKE_GPS]],
            'atraso' => [self::INSIDE, [], true, [R::REASON_LATE]],
            'sem posto' => [self::NO_UNIT, [], false, [R::REASON_NO_UNIT]],
            'posto sem cerca' => [self::NO_FENCE, [], false, [R::REASON_NO_FENCE]],
            'tudo junto' => [self::OUTSIDE, ['COORDENADA_DIGITADA'], true,
                [R::REASON_OUTSIDE, R::REASON_FAKE_GPS, R::REASON_LATE]],
        ];
    }

    public function testRefuseModeKeepsTheOldBehaviour(): void
    {
        $this->assertSame(
            ['action' => R::ACTION_REFUSE, 'reasons' => [], 'refuse' => 'outside_allowed_area'],
            R::outcome(R::MODE_REFUSE, self::OUTSIDE, [], false)
        );
        $this->assertSame('missing_coordinates', R::outcome(R::MODE_REFUSE, self::NO_GPS, [], false)['refuse']);
    }

    public function testRefuseModeRefusesSuspiciousGpsToo(): void
    {
        $outcome = R::outcome(R::MODE_REFUSE, self::INSIDE, ['DESLOCAMENTO_IMPOSSIVEL'], false);
        $this->assertSame(R::ACTION_REFUSE, $outcome['action']);
        $this->assertSame('gps_suspicious', $outcome['refuse']);
    }

    /**
     * No modo recusar a fila offline continua valendo ate' o limite dela.
     */
    public function testRefuseModeDoesNotHoldLatePunches(): void
    {
        $this->assertSame(R::ACTION_ACCEPT, R::outcome(R::MODE_REFUSE, self::INSIDE, [], true)['action']);
    }

    public function testUnknownModeFallsBackToPendency(): void
    {
        $this->assertSame(R::ACTION_PENDING, R::outcome('qualquer', self::OUTSIDE, [], false)['action']);
        $this->assertSame(R::MODE_PENDING, R::normalizeMode(null));
    }

    public function testLatenessOnlyCountsForOfflinePunchesPastTheLimit(): void
    {
        $this->assertTrue(R::isLate(true, 61, 60));
        $this->assertFalse(R::isLate(true, 60, 60));
        $this->assertFalse(R::isLate(false, 500, 60), 'batida online nao tem atraso');
        $this->assertFalse(R::isLate(true, 500, 0), 'limite 0 desliga');
    }

    public function testRecordStatusFollowsItsPunches(): void
    {
        $this->assertNull(R::aggregate([]));
        $this->assertSame(R::STATUS_PENDING, R::aggregate([R::STATUS_PENDING]));
        $this->assertSame(R::STATUS_PENDING, R::aggregate([R::STATUS_APPROVED, R::STATUS_PENDING]));
        $this->assertSame(R::STATUS_APPROVED, R::aggregate([R::STATUS_APPROVED, R::STATUS_APPROVED]));
        $this->assertSame(R::STATUS_REJECTED, R::aggregate([R::STATUS_PENDING, R::STATUS_REJECTED]));
    }

    /**
     * O ponto de integracao com o calculo de jornada.
     */
    public function testOnlyNormalOrApprovedRecordsCountForTheCalculation(): void
    {
        $this->assertTrue(R::countsForCalculation(null));
        $this->assertTrue(R::countsForCalculation(R::STATUS_APPROVED));
        $this->assertFalse(R::countsForCalculation(R::STATUS_PENDING));
        $this->assertFalse(R::countsForCalculation(R::STATUS_REJECTED));

        $record = new AttendanceRecord();
        $this->assertTrue($record->countsForCalculation());
        $record->setBrPendencyStatus(R::STATUS_PENDING);
        $this->assertFalse($record->countsForCalculation());
        $record->setBrPendencyStatus(R::STATUS_APPROVED);
        $this->assertTrue($record->countsForCalculation());
    }

    public function testManagerApprovesWithoutNote(): void
    {
        R::assertDecidable(R::STATUS_PENDING, R::STATUS_APPROVED, null, 10, 20, null, null);
        $this->addToAssertionCount(1);
    }

    public function testRejectingNeedsANote(): void
    {
        $this->expectException(PunchRuleException::class);
        R::assertDecidable(R::STATUS_PENDING, R::STATUS_REJECTED, '  ', 10, 20, null, null);
    }

    public function testNobodyDecidesTheirOwnPunch(): void
    {
        $this->expectException(PunchRuleException::class);
        R::assertDecidable(R::STATUS_PENDING, R::STATUS_APPROVED, null, 10, 10, null, null);
    }

    public function testDecidingTwiceIsRefused(): void
    {
        $this->expectException(PunchRuleException::class);
        R::assertDecidable(R::STATUS_APPROVED, R::STATUS_REJECTED, 'nao', 10, 20, null, null);
    }

    public function testTheSolidesJustificationsAreAvailable(): void
    {
        $this->assertSame(
            ['ESQUECIMENTO', 'SISTEMA_INDISPONIVEL', 'EM_SERVICO', 'TROCA_DE_PLANTAO'],
            R::justifications()
        );
    }

    public function testOnDutyIsManagerOnlyAndNeedsANote(): void
    {
        try {
            R::assertEmployeeMayJustify(R::STATUS_PENDING, true, R::JUSTIFICATION_ON_DUTY, 'entrega');
            $this->fail('funcionario usou "Em servico"');
        } catch (PunchRuleException $e) {
            $this->addToAssertionCount(1);
        }
        try {
            R::assertDecidable(R::STATUS_PENDING, R::STATUS_APPROVED, null, 10, 20, R::JUSTIFICATION_ON_DUTY, null);
            $this->fail('"Em servico" sem observacao');
        } catch (PunchRuleException $e) {
            $this->addToAssertionCount(1);
        }
        R::assertDecidable(R::STATUS_PENDING, R::STATUS_APPROVED, null, 10, 20, R::JUSTIFICATION_ON_DUTY, 'Levou nota ao banco');
    }

    public function testShiftSwapNeedsANoteForgettingDoesNot(): void
    {
        R::assertEmployeeMayJustify(R::STATUS_PENDING, true, R::JUSTIFICATION_FORGOT, null);
        R::assertEmployeeMayJustify(R::STATUS_PENDING, true, R::JUSTIFICATION_SYSTEM_DOWN, null);
        $this->expectException(PunchRuleException::class);
        R::assertEmployeeMayJustify(R::STATUS_PENDING, true, R::JUSTIFICATION_SHIFT_SWAP, '');
    }

    public function testOnlyTheOwnerJustifies(): void
    {
        $this->expectException(PunchRuleException::class);
        R::assertEmployeeMayJustify(R::STATUS_PENDING, false, R::JUSTIFICATION_FORGOT, null);
    }

    public function testUnknownJustificationIsRefused(): void
    {
        $this->expectException(PunchRuleException::class);
        R::assertJustification('PREGUICA', null, true);
    }
}
