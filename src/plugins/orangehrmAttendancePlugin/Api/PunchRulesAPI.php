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

use DateTime;
use DateTimeZone;
use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Service\PunchPendencyRules;
use OrangeHRM\Attendance\Service\PunchPhotoRules;
use OrangeHRM\Attendance\Service\PunchRuleSettings;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointResourceResult;
use OrangeHRM\Core\Api\V2\EndpointResult;
use OrangeHRM\Core\Api\V2\Model\ArrayModel;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Core\Api\V2\ResourceEndpoint;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;

/**
 * BR (022): as regras da batida -- foto, fora da cerca, GPS suspeito.
 *
 * GET /api/v2/attendance/br/punch-rules  - todos (a pagina de ponto precisa
 *                                          saber se a foto e' obrigatoria)
 * PUT /api/v2/attendance/br/punch-rules  - Admin e RH
 *
 * Cada mudanca fica registrada em attendance.br.punch_rules.ultima_mudanca
 * (quem, quando, antes e depois).
 */
class PunchRulesAPI extends Endpoint implements ResourceEndpoint
{
    use AuthUserTrait;
    use ConfigServiceTrait;

    public const KEY_LAST_CHANGE = 'attendance.br.punch_rules.ultima_mudanca';

    /**
     * @inheritDoc
     */
    public function getOne(): EndpointResult
    {
        $data = (new PunchRuleSettings())->toArray();
        $last = $this->getConfigService()->getConfigDao()->getValue(self::KEY_LAST_CHANGE);
        $data['lastChange'] = $last ? json_decode($last, true) : null;
        return new EndpointResourceResult(ArrayModel::class, $data);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        $paramRules = new ParamRuleCollection();
        $paramRules->addExcludedParamKey(CommonParams::PARAMETER_ID);
        return $paramRules;
    }

    /**
     * @inheritDoc
     */
    public function update(): EndpointResult
    {
        $values = [];
        $params = $this->getRequestParams();
        $photoMode = $params->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'photoMode');
        if ($photoMode !== null) {
            $values['photoMode'] = $photoMode;
        }
        $outsideMode = $params->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'outsideMode');
        if ($outsideMode !== null) {
            $values['outsideMode'] = $outsideMode;
        }
        $fakeGps = $params->getBooleanOrNull(RequestParams::PARAM_TYPE_BODY, 'fakeGpsCheck');
        if ($fakeGps !== null) {
            $values['fakeGpsCheck'] = $fakeGps;
        }
        $late = $params->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'lateMinutes');
        if ($late !== null) {
            $values['lateMinutes'] = $late;
        }
        $perMonth = $params->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'correctionMaxPerMonth');
        if ($perMonth !== null) {
            $values['correctionMaxPerMonth'] = $perMonth;
        }
        $maxDays = $params->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'correctionMaxDays');
        if ($maxDays !== null) {
            $values['correctionMaxDays'] = $maxDays;
        }

        try {
            [$before, $after] = (new PunchRuleSettings())->update($values);
        } catch (AttendanceServiceException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }

        $this->getConfigService()->getConfigDao()->setValue(self::KEY_LAST_CHANGE, json_encode([
            'empNumber' => $this->getAuthUser()->getEmpNumber(),
            'userId' => $this->getAuthUser()->getUserId(),
            'at' => (new DateTime('now', new DateTimeZone('America/Bahia')))->format('Y-m-d H:i'),
            'before' => $before,
            'after' => $after,
        ], JSON_UNESCAPED_UNICODE));

        return $this->getOne();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        $paramRules = new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('photoMode', new Rule(Rules::IN, [PunchPhotoRules::modes()]))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    'outsideMode',
                    new Rule(Rules::IN, [[PunchPendencyRules::MODE_PENDING, PunchPendencyRules::MODE_REFUSE]])
                )
            ),
            // Corpo JSON: BOOL_TYPE dentro do notRequiredParamRule (ver
            // BrOptionalFlagValidationTest).
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('fakeGpsCheck', new Rule(Rules::BOOL_TYPE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('lateMinutes', new Rule(Rules::INT_TYPE), new Rule(Rules::BETWEEN, [0, 1440]))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule('correctionMaxPerMonth', new Rule(Rules::INT_TYPE), new Rule(Rules::BETWEEN, [0, 100]))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    'correctionMaxDays',
                    new Rule(Rules::INT_TYPE),
                    new Rule(Rules::BETWEEN, [0, PunchRuleSettings::MAX_CORRECTION_MAX_DAYS])
                )
            ),
        );
        $paramRules->addExcludedParamKey(CommonParams::PARAMETER_ID);
        return $paramRules;
    }

    /**
     * @inheritDoc
     */
    public function delete(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }
}
