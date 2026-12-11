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

use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Service\Access\KioskService;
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

/**
 * BR (026): computadores do posto -- registrar (devolve o token SO' AGORA,
 * para o navegador do aparelho guardar), listar e revogar. Admin e RH.
 */
class KioskDeviceAPI extends Endpoint implements CollectionEndpoint
{
    use AuthUserTrait;

    private const ROLES = ['Admin', 'RH'];

    public function getAll(): EndpointResult
    {
        $this->assertRole();
        $items = (new KioskService())->listDevices();
        return new EndpointCollectionResult(
            ArrayModel::class,
            $items,
            new ParameterBag([CommonParams::PARAMETER_TOTAL => count($items)])
        );
    }

    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection();
    }

    public function create(): EndpointResult
    {
        $this->assertRole();
        $p = $this->getRequestParams();
        try {
            $device = (new KioskService())->registerDevice(
                $p->getInt(RequestParams::PARAM_TYPE_BODY, 'subunitId'),
                $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'name') ?? '',
                $this->getAuthUser()->getEmpNumber()
            );
        } catch (AccessRuleException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        return new EndpointResourceResult(ArrayModel::class, $device);
    }

    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule('subunitId', new Rule(Rules::POSITIVE)),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('name', new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [0, 100]))
            ),
        );
    }

    public function delete(): EndpointResult
    {
        $this->assertRole();
        $service = new KioskService();
        $done = [];
        foreach ($this->getRequestParams()->getArray(RequestParams::PARAM_TYPE_BODY, CommonParams::PARAMETER_IDS) as $id) {
            if ($service->revokeDevice((int)$id, $this->getAuthUser()->getEmpNumber())) {
                $done[] = (int)$id;
            }
        }
        return new EndpointResourceResult(ArrayModel::class, $done);
    }

    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        return new ParamRuleCollection(new ParamRule(CommonParams::PARAMETER_IDS, new Rule(Rules::ARRAY_TYPE)));
    }

    private function assertRole(): void
    {
        if (!in_array($this->getAuthUser()->getUserRoleName(), self::ROLES, true)) {
            throw $this->getForbiddenException();
        }
    }
}
