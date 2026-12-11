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
use Exception;
use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Service\Access\OfflinePinRules;
use OrangeHRM\Attendance\Service\Access\PunchPinService;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Attendance\Service\OfflinePunchWindow;
use OrangeHRM\Attendance\Traits\Service\AttendanceServiceTrait;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Core\Traits\Service\NumberHelperTrait;
use OrangeHRM\Entity\WorkflowStateMachine;

class MyAttendanceRecordAPI extends EmployeeAttendanceRecordAPI
{
    use AttendanceServiceTrait;
    use AuthUserTrait;
    use ConfigServiceTrait;
    use NumberHelperTrait;

    /**
     * @inheritDoc
     */
    protected function getEmpNumber(): int
    {
        return $this->getAuthUser()->getEmpNumber();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        $paramRuleCollection = parent::getValidationRuleForGetAll();
        $paramRuleCollection->removeParamValidation(CommonParams::PARAMETER_EMP_NUMBER);
        return $paramRuleCollection;
    }

    /**
     * @inheritDoc
     */
    /**
     * BR (023): aqui a batida e' sempre do proprio usuario (o empNumber vem do
     * login), com a conferencia do relogio. E' o unico caminho de bater.
     */
    protected function assertPunchByOwnerOnly(): void
    {
        // BR (025): PIN em toda batida, inclusive no celular ja' logado.
        try {
            // BR (029): sem internet o celular conferiu o PIN e manda so' a prova
            $proof = $this->getRequestParams()->getStringOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_PIN_PROOF);
            if ($this->isOfflineSync() && $proof !== null) {
                $params = $this->getRequestParams();
                (new PunchPinService())->verifyOfflineProof(
                    (int)$this->getAuthUser()->getEmpNumber(),
                    $proof,
                    OfflinePinRules::message(
                        (int)$this->getAuthUser()->getEmpNumber(),
                        $params->getString(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_DATE),
                        $params->getString(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_TIME),
                        (string)$params->getFloat(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_TIMEZONE_OFFSET),
                        $this->currentPunch
                    )
                );
                return;
            }
            (new PunchPinService())->verify(
                (int)$this->getAuthUser()->getEmpNumber(),
                $this->getRequestParams()->getStringOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_PIN),
                $this->isOfflineSync() ? 'CELULAR_SEM_SINAL' : 'APP'
            );
        } catch (AccessRuleException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
    }

    protected function extractPunchDateTime(string $dateTime, float $timezoneOffset): DateTime
    {
        $timezone = $this->getDateTimeHelper()->getTimezoneByTimezoneOffset($timezoneOffset);
        $userDateTime = new DateTime($dateTime, $timezone);

        // BR: a punch taken without signal cannot match the server clock --
        // only the device witnessed it. It is checked against the offline
        // window instead, which the employer opts into and bounds.
        if ($this->isOfflineSync()) {
            OfflinePunchWindow::assertAcceptable(
                $this->getConfigService()->getAttendanceBrOfflinePunchEnabled(),
                $userDateTime,
                $this->getDateTimeHelper()->getNow($timezone),
                $this->getConfigService()->getAttendanceBrOfflinePunchMaxHours()
            );
            return $userDateTime;
        }

        //user can change current time config disabled and system generated date time is not valid
        if (!$this->getAttendanceService()->canUserChangeCurrentTime() && !$this->isCurrantDateTimeValid(
            $dateTime,
            $timezone
        )) {
            throw AttendanceServiceException::invalidDateTime();
        }
        return $userDateTime;
    }

    /**
     * If the configuration disabled for users to edit the date time, we should check the user provided timestamp with the
     * exact timestamp in the user's timezone. Those two should be same if the user provides true data. The margin of error
     * can be +/- 180 seconds
     * @param string $dateTime
     * @param DateTimeZone $timezone
     * @return bool
     * @throws Exception
     */
    protected function isCurrantDateTimeValid(string $dateTime, DateTimeZone $timezone): bool
    {
        $currentDateTime = $this->getDateTimeHelper()->getNow($timezone);
        $userProvidedDateTime = new DateTime($dateTime, $timezone);
        $dateTimeDifference = $currentDateTime->getTimestamp() - $userProvidedDateTime->getTimestamp();
        return ($dateTimeDifference < 180 && $dateTimeDifference > -180);
    }

    /**
     * @param array $allowedActions
     * @return void
     */
    protected function userAllowedPunchInActions(array $allowedActions): void
    {
        $allowed = in_array(
            WorkflowStateMachine::ATTENDANCE_ACTION_EDIT_PUNCH_TIME,
            $allowedActions
        );
    }

    /**
     * @param array $allowedActions
     * @return void
     */
    protected function userAllowedPunchOutActions(array $allowedActions): void
    {
        $allowed = in_array(
            WorkflowStateMachine::ATTENDANCE_ACTION_EDIT_PUNCH_TIME,
            $allowedActions
        );
    }
}
