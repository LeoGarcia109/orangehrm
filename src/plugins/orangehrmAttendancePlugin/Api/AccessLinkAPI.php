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
use OrangeHRM\Attendance\Service\Access\AccessRules;
use OrangeHRM\Attendance\Service\Access\AccessService;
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
 * BR (025): o RH gera e revoga os links de cadastro (Admin e RH).
 *
 * GET    /api/v2/attendance/br/access-links?subunitId=&nameOrId=   situacao
 * POST   /api/v2/attendance/br/access-links {empNumbers: []} ou {subunitId}
 *        -> o link de cada um aparece SO' AGORA (o banco guarda o hash)
 * DELETE /api/v2/attendance/br/access-links {empNumbers: []}       revoga
 */
class AccessLinkAPI extends Endpoint implements CollectionEndpoint
{
    use AuthUserTrait;

    private const ROLES = ['Admin', 'RH'];

    public function getAll(): EndpointResult
    {
        $this->assertRole();
        $p = $this->getRequestParams();
        [$items, $total] = (new AccessService())->listForHr(
            $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'subunitId'),
            $p->getStringOrNull(RequestParams::PARAM_TYPE_QUERY, 'nameOrId'),
            $p->getInt(RequestParams::PARAM_TYPE_QUERY, CommonParams::PARAMETER_LIMIT, 50),
            $p->getInt(RequestParams::PARAM_TYPE_QUERY, CommonParams::PARAMETER_OFFSET, 0)
        );
        $counts = array_count_values(array_column($items, 'status'));
        return new EndpointCollectionResult(
            ArrayModel::class,
            $items,
            new ParameterBag([CommonParams::PARAMETER_TOTAL => $total, 'statusCounts' => $counts])
        );
    }

    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('subunitId', new Rule(Rules::POSITIVE))),
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('nameOrId', new Rule(Rules::STRING_TYPE))),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(CommonParams::PARAMETER_LIMIT, new Rule(Rules::ZERO_OR_POSITIVE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(CommonParams::PARAMETER_OFFSET, new Rule(Rules::ZERO_OR_POSITIVE))
            ),
        );
    }

    public function create(): EndpointResult
    {
        $this->assertRole();
        $service = new AccessService();
        $p = $this->getRequestParams();
        $empNumbers = $p->getArrayOrNull(RequestParams::PARAM_TYPE_BODY, 'empNumbers') ?? [];
        $subunitId = $p->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'subunitId');
        $onlyWithout = $p->getBooleanOrNull(RequestParams::PARAM_TYPE_BODY, 'onlyWithoutAccess') ?? true;
        // BR (027): link de admissao (ficha + documentos + senha e PIN)
        $onboarding = $p->getBooleanOrNull(RequestParams::PARAM_TYPE_BODY, 'onboarding') === true;
        if ($subunitId !== null) {
            $empNumbers = $service->activeInUnit($subunitId);
        }
        $empNumbers = array_values(array_unique(array_map('intval', $empNumbers)));
        if ($subunitId !== null && $onlyWithout) {
            [$list] = $service->listForHr($subunitId, null, 2000, 0);
            $skip = array_column(array_filter(
                $list,
                static fn ($i) => in_array($i['status'], [AccessRules::STATUS_REGISTERED, AccessRules::STATUS_LINK_SENT], true)
            ), 'empNumber');
            $empNumbers = array_values(array_diff($empNumbers, $skip));
        }
        $me = $this->getAuthUser()->getEmpNumber();
        $out = [];
        foreach ($empNumbers as $empNumber) {
            $contact = $service->contactFor($empNumber);
            try {
                $link = $service->issueLink($empNumber, $me, $onboarding);
                $out[] = $contact + [
                    'empNumber' => $empNumber,
                    'url' => $link['url'],
                    'expiresAt' => $link['expiresAt'],
                    'purpose' => $link['purpose'],
                    'message' => AccessRules::message($contact['firstName'], $link['url'], $service->linkDays(), $link['purpose']),
                    'error' => null,
                ];
            } catch (AccessRuleException $e) {
                $out[] = $contact + ['empNumber' => $empNumber, 'url' => null, 'error' => $e->getMessage()];
            }
        }
        return new EndpointResourceResult(ArrayModel::class, $out);
    }

    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('empNumbers', new Rule(Rules::ARRAY_TYPE))),
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('subunitId', new Rule(Rules::POSITIVE))),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('onlyWithoutAccess', new Rule(Rules::BOOL_TYPE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('onboarding', new Rule(Rules::BOOL_TYPE))
            ),
        );
    }

    public function delete(): EndpointResult
    {
        $this->assertRole();
        $service = new AccessService();
        $me = $this->getAuthUser()->getEmpNumber();
        $done = [];
        foreach ($this->getRequestParams()->getArray(RequestParams::PARAM_TYPE_BODY, 'empNumbers') as $empNumber) {
            if ($service->revokeLinks((int)$empNumber, $me) > 0) {
                $done[] = (int)$empNumber;
            }
        }
        return new EndpointResourceResult(ArrayModel::class, $done);
    }

    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        return new ParamRuleCollection(new ParamRule('empNumbers', new Rule(Rules::ARRAY_TYPE)));
    }

    private function assertRole(): void
    {
        if (!in_array($this->getAuthUser()->getUserRoleName(), self::ROLES, true)) {
            throw $this->getForbiddenException();
        }
    }
}
