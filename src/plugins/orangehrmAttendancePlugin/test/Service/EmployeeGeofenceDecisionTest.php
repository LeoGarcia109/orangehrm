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

use OrangeHRM\Attendance\Service\GeofenceService;
use OrangeHRM\Attendance\Service\PunchPendencyRules as R;
use OrangeHRM\Entity\GeofenceLocation;
use OrangeHRM\Tests\Util\TestCase;

/**
 * Cerca por pessoa (migracao 022): a batida vale dentro de qualquer cerca do
 * posto ou da propria pessoa (quem cobre outro posto).
 *
 * @group Attendance
 * @group Geofence
 */
class EmployeeGeofenceDecisionTest extends TestCase
{
    // Posto da pessoa (Itajuipe) e o posto que ela cobre (Itabuna, ~16 km)
    private const HOME = [-14.676963, -39.377871];
    private const OTHER = [-14.792351, -39.281787];
    private const NOWHERE = [-14.9, -39.6];

    private GeofenceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GeofenceService();
    }

    private function location(string $name, array $point, int $radius = 300, ?int $id = null): GeofenceLocation
    {
        $location = new GeofenceLocation();
        if ($id !== null) {
            $location->setId($id);
        }
        $location->setName($name);
        $location->setLatitude(sprintf('%.8f', $point[0]));
        $location->setLongitude(sprintf('%.8f', $point[1]));
        $location->setRadius($radius);
        return $location;
    }

    private function decide(array $unit, array $personal, array $point): array
    {
        return $this->service->decide(
            true,
            true,
            true,
            GeofenceService::mergeLocations($unit, $personal),
            $point[0],
            $point[1]
        );
    }

    public function testInsideTheStationFence(): void
    {
        $decision = $this->decide([$this->location('Posto', self::HOME)], [], self::HOME);
        $this->assertTrue($decision['valid']);
        $this->assertSame('Posto', $decision['nearestName']);
    }

    public function testInsideThePersonalFenceOfAnotherStation(): void
    {
        $decision = $this->decide(
            [$this->location('Posto', self::HOME)],
            [$this->location('Outro posto', self::OTHER)],
            self::OTHER
        );
        $this->assertTrue($decision['valid']);
        $this->assertSame('Outro posto', $decision['nearestName']);
    }

    /**
     * Sem a cerca extra, a mesma batida no outro posto e' fora da cerca --
     * e no modo pendencia vai para o gestor em vez de sumir.
     */
    public function testWithoutThePersonalFenceTheOtherStationIsOutside(): void
    {
        $decision = $this->decide([$this->location('Posto', self::HOME)], [], self::OTHER);
        $this->assertFalse($decision['valid']);
        $this->assertSame('outside_allowed_area', $decision['reason']);
        $this->assertSame('Posto', $decision['nearestName']);
        $this->assertGreaterThan(10000, $decision['nearestDistance']);

        $outcome = R::outcome(R::MODE_PENDING, $decision, [], false);
        $this->assertSame(R::ACTION_PENDING, $outcome['action']);
        $this->assertSame([R::REASON_OUTSIDE], $outcome['reasons']);
    }

    public function testOutsideEveryFence(): void
    {
        $decision = $this->decide(
            [$this->location('Posto', self::HOME)],
            [$this->location('Outro posto', self::OTHER)],
            self::NOWHERE
        );
        $this->assertFalse($decision['valid']);
    }

    /**
     * Uma pessoa so' com cerca extra (posto sem cerca cadastrada) ainda bate
     * dentro da cerca dela, em vez de cair em "posto sem cerca".
     */
    public function testPersonalFenceAloneIsEnough(): void
    {
        $decision = $this->decide([], [$this->location('Outro posto', self::OTHER)], self::OTHER);
        $this->assertTrue($decision['valid']);
    }

    public function testTheSameFenceTwiceIsCountedOnce(): void
    {
        $merged = GeofenceService::mergeLocations(
            [$this->location('Posto', self::HOME, 300, 7)],
            [$this->location('Posto', self::HOME, 300, 7), $this->location('Outro', self::OTHER, 300, 8)]
        );
        $this->assertCount(2, $merged);
    }
}
