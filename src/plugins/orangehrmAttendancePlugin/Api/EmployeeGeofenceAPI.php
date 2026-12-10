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

namespace OrangeHRM\Attendance\Api;

use OrangeHRM\Attendance\Service\BrAccessScope;
use OrangeHRM\Attendance\Service\EmployeeGeofenceService;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CollectionEndpoint;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointCollectionResult;
use OrangeHRM\Core\Api\V2\EndpointResourceResult;
use OrangeHRM\Core\Api\V2\EndpointResult;
use OrangeHRM\Core\Api\V2\Model\ArrayModel;
use OrangeHRM\Core\Api\V2\ParameterBag;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\Employee;

/**
 * BR (022): cercas extras por pessoa (so' Admin e RH, pela permissao).
 *
 * GET    /api/v2/attendance/br/employee-geofences[?empNumber=]
 * POST   /api/v2/attendance/br/employee-geofences  {empNumber, locationId}
 * DELETE /api/v2/attendance/br/employee-geofences  {ids: []}
 */
class EmployeeGeofenceAPI extends Endpoint implements CollectionEndpoint
{
    use AuthUserTrait;
    use UserRoleManagerTrait;

    public const PARAMETER_LOCATION_ID = 'locationId';

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $empNumber = $this->getRequestParams()->getIntOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            CommonParams::PARAMETER_EMP_NUMBER
        );
        $service = new EmployeeGeofenceService();
        $items = $service->list(
            $empNumber,
            array_map('intval', $this->getAccessibleEmpNumbers())
        );
        return new EndpointCollectionResult(
            ArrayModel::class,
            $items,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => count($items),
                'locations' => $service->allLocations(),
            ])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(CommonParams::PARAMETER_EMP_NUMBER, new Rule(Rules::POSITIVE))
            ),
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        $empNumber = $this->getRequestParams()->getInt(
            RequestParams::PARAM_TYPE_BODY,
            CommonParams::PARAMETER_EMP_NUMBER
        );
        $locationId = $this->getRequestParams()->getInt(
            RequestParams::PARAM_TYPE_BODY,
            self::PARAMETER_LOCATION_ID
        );
        $service = new EmployeeGeofenceService();
        if (!BrAccessScope::canSee($empNumber, $this->getAccessibleEmpNumbers())
            || !$service->locationExists($locationId)
        ) {
            throw $this->getRecordNotFoundException();
        }
        $added = $service->add(
            $empNumber,
            $locationId,
            EmployeeGeofenceService::ORIGIN_HR,
            $this->getAuthUser()->getEmpNumber(),
            $this->getAuthUser()->getUserId()
        );
        return new EndpointResourceResult(
            ArrayModel::class,
            ['empNumber' => $empNumber, 'locationId' => $locationId, 'added' => $added]
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_EMP_NUMBER, new Rule(Rules::POSITIVE)),
            new ParamRule(self::PARAMETER_LOCATION_ID, new Rule(Rules::POSITIVE)),
        );
    }

    /**
     * @inheritDoc
     */
    public function delete(): EndpointResult
    {
        $ids = $this->getRequestParams()->getArray(RequestParams::PARAM_TYPE_BODY, CommonParams::PARAMETER_IDS);
        $service = new EmployeeGeofenceService();
        $removed = [];
        foreach ($ids as $id) {
            $row = $service->find((int)$id);
            if ($row === null || !BrAccessScope::canSee((int)$row['emp_number'], $this->getAccessibleEmpNumbers())) {
                continue;
            }
            $service->remove((int)$id, $this->getAuthUser()->getEmpNumber(), $this->getAuthUser()->getUserId());
            $removed[] = (int)$id;
        }
        return new EndpointResourceResult(ArrayModel::class, $removed);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_IDS, new Rule(Rules::ARRAY_TYPE)),
        );
    }

    /**
     * @return array<int|string>
     */
    private function getAccessibleEmpNumbers(): array
    {
        return $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class);
    }
}
