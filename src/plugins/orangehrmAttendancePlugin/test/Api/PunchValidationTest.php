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

namespace OrangeHRM\Tests\Attendance\Api;

use OrangeHRM\Attendance\Api\EmployeeGeofenceAPI;
use OrangeHRM\Attendance\Api\MyAttendanceRecordAPI;
use OrangeHRM\Attendance\Api\PunchPendencyAPI;
use OrangeHRM\Attendance\Api\PunchRulesAPI;
use OrangeHRM\Core\Api\V2\Exception\InvalidParamException;
use OrangeHRM\Core\Api\V2\Request;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Validator;
use OrangeHRM\Framework\Http\Request as HttpRequest;
use OrangeHRM\Tests\Util\TestCase;

/**
 * As regras de validacao reais das APIs da 022: foto e precisao opcionais na
 * batida, e os corpos da fila de pendencias, das cercas por pessoa e das
 * regras. (O incidente de 27/09 foi um opcional que recusava a ausencia.)
 *
 * @group Attendance
 * @group Validation
 */
class PunchValidationTest extends TestCase
{
    private function api(string $class)
    {
        return new $class(new Request(new HttpRequest()));
    }

    private function accepted(array $payload, ParamRuleCollection $rules): bool
    {
        try {
            Validator::validate($payload, $rules);
            return true;
        } catch (InvalidParamException $e) {
            return false;
        }
    }

    private function punch(array $extra = []): array
    {
        return array_merge([
            'date' => '2026-12-10',
            'time' => '09:49',
            'timezoneOffset' => -3,
            'timezoneName' => 'America/Bahia',
            'latitude' => -14.676963,
            'longitude' => -39.377871,
        ], $extra);
    }

    public function testAPunchWithoutPhotoAndAccuracyStillValidates(): void
    {
        $rules = $this->api(MyAttendanceRecordAPI::class)->getValidationRuleForCreate();
        $this->assertTrue($this->accepted($this->punch(), $rules));
        $this->assertTrue($this->accepted($this->punch(['photo' => null, 'accuracy' => null]), $rules));
    }

    public function testAPunchWithPhotoAndAccuracyValidates(): void
    {
        $rules = $this->api(MyAttendanceRecordAPI::class)->getValidationRuleForUpdate();
        $this->assertTrue($this->accepted(
            $this->punch(['photo' => 'data:image/jpeg;base64,/9j/4AAQ', 'accuracy' => 12.5]),
            $rules
        ));
        $this->assertFalse($this->accepted($this->punch(['accuracy' => -1]), $rules));
    }

    public function testThePendencyQueueLoadsWithAndWithoutFilters(): void
    {
        $rules = $this->api(PunchPendencyAPI::class)->getValidationRuleForGetAll();
        $this->assertTrue($this->accepted([], $rules));
        $this->assertTrue($this->accepted(['queue' => 'true', 'status' => 'PENDING'], $rules));
        $this->assertFalse($this->accepted(['status' => 'TALVEZ'], $rules));
    }

    public function testDecisionBodies(): void
    {
        $rules = $this->api(PunchPendencyAPI::class)->getValidationRuleForUpdate();
        $this->assertTrue($this->accepted(['id' => 1, 'action' => 'approve'], $rules));
        $this->assertTrue($this->accepted(['id' => 1, 'action' => 'reject', 'note' => 'longe do posto'], $rules));
        $this->assertTrue($this->accepted(
            ['id' => 1, 'action' => 'justify', 'justification' => 'TROCA_DE_PLANTAO', 'justificationNote' => 'cobri o Joao'],
            $rules
        ));
        $this->assertFalse($this->accepted(['id' => 1, 'action' => 'apagar'], $rules));
        $this->assertFalse($this->accepted(['id' => 1, 'action' => 'justify', 'justification' => 'PREGUICA'], $rules));
    }

    public function testEmployeeGeofenceBodies(): void
    {
        $api = $this->api(EmployeeGeofenceAPI::class);
        $this->assertTrue($this->accepted([], $api->getValidationRuleForGetAll()));
        $this->assertTrue($this->accepted(['empNumber' => 5, 'locationId' => 3], $api->getValidationRuleForCreate()));
        $this->assertTrue($this->accepted(['ids' => [1, 2]], $api->getValidationRuleForDelete()));
    }

    public function testRulesBodies(): void
    {
        $rules = $this->api(PunchRulesAPI::class)->getValidationRuleForUpdate();
        $this->assertTrue($this->accepted(['id' => 0, 'photoMode' => 'opcional'], $rules));
        $this->assertTrue($this->accepted(['id' => 0, 'outsideMode' => 'recusar', 'fakeGpsCheck' => false], $rules));
        $this->assertTrue($this->accepted(['id' => 0, 'lateMinutes' => 0], $rules));
        $this->assertFalse($this->accepted(['id' => 0, 'photoMode' => 'sempre'], $rules));
        $this->assertFalse($this->accepted(['id' => 0, 'outsideMode' => 'ignorar'], $rules));
    }
}
