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
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;
use OrangeHRM\Attendance\Service\TimeBankService;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CollectionEndpoint;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointCollectionResult;
use OrangeHRM\Core\Api\V2\EndpointResult;
use OrangeHRM\Core\Api\V2\Model\ArrayModel;
use OrangeHRM\Core\Api\V2\ParameterBag;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\Employee;

/**
 * GET /api/v2/attendance/br/work-time-report?empNumber=1&fromDate=2024-01-01&toDate=2024-01-31
 *
 * Brazilian work time report: overtime, night bonus, intrajourney intervals,
 * and time bank balance per employee per period.
 *
 * BR (021): sem fromDate/toDate, o periodo e' o mes do ponto que contem
 * `dia` (ou hoje) - de 20 a 19 na regra do HRR. Quem tem escala e' apurado
 * pela escala (TimeBankService). So' se ve quem se pode ver: o proprio
 * funcionario, ou quem o perfil alcanca (Admin/RH todos, Supervisor a equipe).
 */
class WorkTimeReportAPI extends Endpoint implements CollectionEndpoint
{
    use EntityManagerHelperTrait;
    use AuthUserTrait;
    use UserRoleManagerTrait;

    public const PARAMETER_DAY = 'dia';

    public const PARAMETER_EMP_NUMBER = 'empNumber';
    public const PARAMETER_FROM_DATE = 'fromDate';
    public const PARAMETER_TO_DATE = 'toDate';
    public const PARAMETER_BUSINESS_DAYS = 'businessDays';

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $empNumber = $this->getRequestParams()->getInt(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_EMP_NUMBER
        );
        if ($empNumber !== $this->getAuthUser()->getEmpNumber()
            && !in_array($empNumber, array_map('intval', $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class)), true)
        ) {
            throw $this->getRecordNotFoundException();
        }
        $fromDate = $this->getRequestParams()->getDateTimeOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_FROM_DATE
        );
        $toDate = $this->getRequestParams()->getDateTimeOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_TO_DATE
        );
        $em = $this->getEntityManager();
        if ($fromDate === null || $toDate === null) {
            $dia = $this->getRequestParams()->getDateTimeOrNull(RequestParams::PARAM_TYPE_QUERY, self::PARAMETER_DAY)
                ?? new DateTime('today');
            [$ini, $fim] = (new EscalaRepositorio($em->getConnection()))->regraVigente()->periodoDe($dia);
            $fromDate = new DateTime($ini->format('Y-m-d'));
            $toDate = new DateTime($fim->format('Y-m-d'));
        }
        $businessDays = $this->getRequestParams()->getIntOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_BUSINESS_DAYS
        );

        $timeBankService = new TimeBankService($em);
        $result = $timeBankService->calculatePeriod($empNumber, $fromDate, $toDate, $businessDays);

        // Also get current accumulated balance
        $balance = $timeBankService->getCurrentBalance($empNumber);
        $result['accumulatedBalance'] = $balance;

        // One record in the collection. The extra nesting of [[$result]] would
        // serialise as data[[{...}]], so data[0] came back as an array and every
        // field the report page reads off it resolved to undefined.
        return new EndpointCollectionResult(
            ArrayModel::class,
            [$result],
            new ParameterBag([CommonParams::PARAMETER_TOTAL => 1])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(
                self::PARAMETER_EMP_NUMBER,
                new Rule(Rules::POSITIVE)
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_FROM_DATE, new Rule(Rules::API_DATE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_TO_DATE, new Rule(Rules::API_DATE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_DAY, new Rule(Rules::API_DATE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_BUSINESS_DAYS,
                    new Rule(Rules::POSITIVE)
                )
            ),
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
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
