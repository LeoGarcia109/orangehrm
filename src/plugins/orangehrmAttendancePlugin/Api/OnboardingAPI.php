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
use OrangeHRM\Attendance\Service\Access\OnboardingService;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CollectionEndpoint;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointCollectionResult;
use OrangeHRM\Core\Api\V2\EndpointResourceResult;
use OrangeHRM\Core\Api\V2\EndpointResult;
use OrangeHRM\Core\Api\V2\Model\ArrayModel;
use OrangeHRM\Core\Api\V2\ParameterBag;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Core\Api\V2\ResourceEndpoint;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;

/**
 * BR (027): admissoes -- o RH confere a ficha e os documentos (Admin e RH).
 *
 * GET /api/v2/attendance/br/onboardings?status=      lista
 * GET /api/v2/attendance/br/onboardings?onboardingId=        uma admissao, com documentos
 * GET /api/v2/attendance/br/onboardings?config=true  documentos e textos
 * PUT /api/v2/attendance/br/onboardings {action: doc_approve|doc_reject, docId, note}
 * PUT ... {action: approve|return, id, note}
 * PUT ... {action: config, docs, welcome, farewell}
 */
class OnboardingAPI extends Endpoint implements CollectionEndpoint, ResourceEndpoint
{
    use AuthUserTrait;

    private const ROLES = ['Admin', 'RH'];

    public function getAll(): EndpointResult
    {
        $this->assertRole();
        $p = $this->getRequestParams();
        $service = new OnboardingService();
        try {
            if ($p->getStringOrNull(RequestParams::PARAM_TYPE_QUERY, 'config') === 'true') {
                return new EndpointResourceResult(ArrayModel::class, ['docs' => $service->docsConfig()] + $service->texts());
            }
            $id = $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'onboardingId');
            if ($id !== null) {
                return new EndpointResourceResult(ArrayModel::class, $service->detailForHr($id));
            }
        } catch (AccessRuleException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        $items = $service->listForHr($p->getStringOrNull(RequestParams::PARAM_TYPE_QUERY, 'status'));
        return new EndpointCollectionResult(
            ArrayModel::class,
            $items,
            new ParameterBag([CommonParams::PARAMETER_TOTAL => count($items)])
        );
    }

    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('status', new Rule(Rules::IN, [['RASCUNHO', 'ENVIADO', 'DEVOLVIDO', 'APROVADO']]))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('onboardingId', new Rule(Rules::POSITIVE))),
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('config', new Rule(Rules::STRING_TYPE))),
        );
    }

    public function update(): EndpointResult
    {
        $this->assertRole();
        $p = $this->getRequestParams();
        $service = new OnboardingService();
        $me = $this->getAuthUser()->getEmpNumber();
        $note = $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'note');
        try {
            switch ($p->getString(RequestParams::PARAM_TYPE_BODY, 'action')) {
                case 'doc_approve':
                case 'doc_reject':
                    $service->decideDoc(
                        $p->getInt(RequestParams::PARAM_TYPE_BODY, 'docId'),
                        $p->getString(RequestParams::PARAM_TYPE_BODY, 'action') === 'doc_approve',
                        $note,
                        $me
                    );
                    break;
                case 'approve':
                    $service->approve($p->getInt(RequestParams::PARAM_TYPE_BODY, CommonParams::PARAMETER_ID), $note, $me);
                    break;
                case 'return':
                    $service->giveBack($p->getInt(RequestParams::PARAM_TYPE_BODY, CommonParams::PARAMETER_ID), $note, $me);
                    break;
                case 'config':
                    return new EndpointResourceResult(ArrayModel::class, $service->saveConfig(
                        $p->getArrayOrNull(RequestParams::PARAM_TYPE_BODY, 'docs'),
                        $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'welcome'),
                        $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'farewell'),
                        $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'privacy')
                    ));
            }
        } catch (AccessRuleException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        return new EndpointResourceResult(ArrayModel::class, ['ok' => true]);
    }

    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        $rules = new ParamRuleCollection(
            new ParamRule('action', new Rule(Rules::IN, [['doc_approve', 'doc_reject', 'approve', 'return', 'config']])),
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('docId', new Rule(Rules::POSITIVE))),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(CommonParams::PARAMETER_ID, new Rule(Rules::POSITIVE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('note', new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [0, 255])),
                true
            ),
            $this->getValidationDecorator()->notRequiredParamRule(new ParamRule('docs', new Rule(Rules::ARRAY_TYPE))),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('welcome', new Rule(Rules::STRING_TYPE)),
                true
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('farewell', new Rule(Rules::STRING_TYPE)),
                true
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('privacy', new Rule(Rules::STRING_TYPE)),
                true
            ),
        );
        return $rules;
    }

    public function getOne(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }

    public function create(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }

    public function delete(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }

    private function assertRole(): void
    {
        if (!in_array($this->getAuthUser()->getUserRoleName(), self::ROLES, true)) {
            throw $this->getForbiddenException();
        }
    }
}
