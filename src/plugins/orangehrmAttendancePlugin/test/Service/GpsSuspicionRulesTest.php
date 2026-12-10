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
use DateTimeZone;
use OrangeHRM\Attendance\Service\GpsSuspicionRules as G;
use OrangeHRM\Tests\Util\TestCase;

/**
 * Sinais de GPS falso (migracao 022).
 *
 * @group Attendance
 * @group PunchPendency
 */
class GpsSuspicionRulesTest extends TestCase
{
    // Praca de Itajuipe-BA, com a precisao que o navegador entrega
    private const LAT = -14.6769634127;
    private const LNG = -39.3778712291;

    private function quando(string $time): DateTime
    {
        return new DateTime('2026-12-10 ' . $time, new DateTimeZone('UTC'));
    }

    public function testARealPhoneFixRaisesNothing(): void
    {
        $this->assertSame([], G::evaluate(self::LAT, self::LNG, 12.0, null, $this->quando('09:00')));
    }

    public function testSubMeterAccuracyIsSuspicious(): void
    {
        $this->assertSame([G::SIGNAL_ACCURACY], G::evaluate(self::LAT, self::LNG, 0.0, null, $this->quando('09:00')));
        $this->assertSame([], G::evaluate(self::LAT, self::LNG, null, null, $this->quando('09:00')), 'sem precisao informada nao acusa');
    }

    public function testTypedCoordinatesAreSuspicious(): void
    {
        $this->assertSame([G::SIGNAL_TYPED], G::evaluate(-14.677, -39.3779, 10.0, null, $this->quando('09:00')));
        // so' uma das duas curta nao basta
        $this->assertSame([], G::evaluate(-14.677, self::LNG, 10.0, null, $this->quando('09:00')));
    }

    public function testImpossibleTravelIsSuspicious(): void
    {
        // Itabuna -> Itajuipe (~16 km) em 2 minutos
        $previous = ['latitude' => -14.7923512, 'longitude' => -39.2817871, 'at' => $this->quando('09:00')];
        $this->assertSame(
            [G::SIGNAL_TRAVEL],
            G::evaluate(self::LAT, self::LNG, 10.0, $previous, $this->quando('09:02'))
        );
        // o mesmo trajeto em 40 minutos e' de carro
        $this->assertSame([], G::evaluate(self::LAT, self::LNG, 10.0, $previous, $this->quando('09:40')));
    }

    public function testShortHopsNeverCountAsTravel(): void
    {
        $previous = ['latitude' => self::LAT + 0.01, 'longitude' => self::LNG, 'at' => $this->quando('09:00')];
        $this->assertSame([], G::evaluate(self::LAT, self::LNG, 10.0, $previous, $this->quando('09:00')));
    }

    public function testDecimals(): void
    {
        $this->assertSame(4, G::decimals(-14.6769));
        $this->assertSame(0, G::decimals(-14.0));
        $this->assertGreaterThan(4, G::decimals(self::LAT));
    }
}
