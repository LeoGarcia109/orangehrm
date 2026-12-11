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
use OrangeHRM\Attendance\Api\Model\AttendanceRecordListModel;
use OrangeHRM\Attendance\Api\Model\AttendanceRecordModel;
use OrangeHRM\Attendance\Api\ValidationRules\EmployeeDataGroupReadPermissionRule;
use OrangeHRM\Attendance\Dto\AttendanceRecordSearchFilterParams;
use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Service\AttendanceAuditService;
use OrangeHRM\Attendance\Exception\PunchRuleException;
use OrangeHRM\Attendance\Service\GeofenceService;
use OrangeHRM\Attendance\Service\GpsSuspicionRules;
use OrangeHRM\Attendance\Service\PunchPendencyRules;
use OrangeHRM\Attendance\Service\PunchPendencyService;
use OrangeHRM\Attendance\Service\PunchPhotoRules;
use OrangeHRM\Attendance\Service\PunchPhotoService;
use OrangeHRM\Attendance\Service\PunchRuleSettings;
use OrangeHRM\Attendance\Service\ProxyPunchGuard;
use OrangeHRM\Attendance\Service\PunchOwnershipRules;
use OrangeHRM\Attendance\Exception\PunchOwnershipException;
use OrangeHRM\Attendance\Traits\Service\AttendanceServiceTrait;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CrudEndpoint;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointCollectionResult;
use OrangeHRM\Core\Api\V2\EndpointResourceResult;
use OrangeHRM\Core\Api\V2\EndpointResult;
use OrangeHRM\Core\Api\V2\Exception\ForbiddenException;
use OrangeHRM\Core\Api\V2\Model\ArrayModel;
use OrangeHRM\Core\Api\V2\ParameterBag;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Service\DateTimeHelperService;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Core\Traits\Service\DateTimeHelperTrait;
use OrangeHRM\Core\Traits\Service\NumberHelperTrait;
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\AttendanceAuditLog;
use OrangeHRM\Entity\AttendanceRecord;
use OrangeHRM\Entity\Employee;
use OrangeHRM\Entity\WorkflowStateMachine;

class EmployeeAttendanceRecordAPI extends Endpoint implements CrudEndpoint
{
    use AttendanceServiceTrait;
    use EntityManagerHelperTrait;
    use AuthUserTrait;
    use DateTimeHelperTrait;
    use UserRoleManagerTrait;
    use NumberHelperTrait;

    public const PARAMETER_DATE = 'date';
    public const PARAMETER_TIME = 'time';
    public const PARAMETER_TIMEZONE_OFFSET = 'timezoneOffset';
    public const PARAMETER_TIMEZONE_NAME = 'timezoneName';
    public const PARAMETER_NOTE = 'note';
    // BR: the punch was taken without signal and is being synced now
    public const PARAMETER_OFFLINE_SYNC = 'offlineSync';
    public const FILTER_FROM_DATE = 'fromDate';
    public const FILTER_TO_DATE = 'toDate';

    // BR: GPS coordinates captured at punch time (Portaria 673/2021)
    public const PARAMETER_LATITUDE = 'latitude';
    public const PARAMETER_LONGITUDE = 'longitude';
    // BR (022): precisao do GPS em metros e foto da batida (data URI)
    public const PARAMETER_ACCURACY = 'accuracy';
    public const PARAMETER_PHOTO = 'photo';
    // BR (025): PIN de 6 numeros, em toda batida
    public const PARAMETER_PIN = 'pin';
    // BR (029): prova HMAC do PIN conferido no celular sem internet
    public const PARAMETER_PIN_PROOF = 'pinProof';

    /** BR (029): IN no POST, OUT no PUT -- entra na prova do PIN offline. */
    protected string $currentPunch = 'IN';

    public const PARAMETER_RULE_NOTE_MAX_LENGTH = 250;

    /**
     * @OA\Get(
     *     path="/api/v2/attendance/employees/{empNumber}/records",
     *     tags={"Attendance/Employee Attendance"},
     *     summary="List an Employee's Attendance Records",
     *     operationId="list-an-employees-attendance-records",
     *     @OA\PathParameter(
     *         name="empNumber",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Parameter(
     *         name="date",
     *         in="query",
     *         required=false,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Parameter(
     *         name="fromDate",
     *         in="query",
     *         required=false,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Parameter(
     *         name="toDate",
     *         in="query",
     *         required=false,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Parameter(
     *         name="sortField",
     *         in="query",
     *         required=false,
     *         @OA\Schema(type="string", enum=AttendanceRecordSearchFilterParams::ALLOWED_SORT_FIELDS)
     *     ),
     *     @OA\Parameter(ref="#/components/parameters/sortOrder"),
     *     @OA\Parameter(ref="#/components/parameters/limit"),
     *     @OA\Parameter(ref="#/components/parameters/offset"),
     *     @OA\Response(
     *         response="200",
     *         description="Success",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/Attendance-AttendanceRecordListModel")
     *             ),
     *             @OA\Property(
     *                 property="meta",
     *                 type="object",
     *                 @OA\Property(property="total", type="integer"),
     *                 @OA\Property(
     *                     property="sum",
     *                     type="object",
     *                     @OA\Property(property="hours", type="integer"),
     *                     @OA\Property(property="minutes", type="integer"),
     *                     @OA\Property(property="label", type="string")
     *                 )
     *             )
     *         )
     *     )
     * )
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $attendanceRecordSearchFilterParams = new AttendanceRecordSearchFilterParams();
        $this->setSortingAndPaginationParams($attendanceRecordSearchFilterParams);
        $employeeNumber = $this->getEmpNumber();
        $date = $this->getRequestParams()->getString(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_DATE,
        );

        $fromDate = $this->getRequestParams()->getDateTimeOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::FILTER_FROM_DATE
        );

        $toDate = $this->getRequestParams()->getDateTimeOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::FILTER_TO_DATE
        );

        if ($fromDate != null && $toDate != null && $fromDate > $toDate) {
            throw $this->getInvalidParamException(["fromDate","toDate"]);
        }

        if ($fromDate == null && $toDate == null && $date == null) {
            $date = $this->getDateTimeHelper()->getNow()->format('Y-m-d');
            $attendanceRecordSearchFilterParams->setFromDate(new DateTime($date . ' ' . '00:00:00'));
            $attendanceRecordSearchFilterParams->setToDate(new DateTime($date . ' ' . '23:59:59'));
        } elseif ($fromDate == null && $toDate == null) {
            $attendanceRecordSearchFilterParams->setFromDate(new DateTime($date . ' ' . '00:00:00'));
            $attendanceRecordSearchFilterParams->setToDate(new DateTime($date . ' ' . '23:59:59'));
        } else {
            if (!$fromDate instanceof DateTime || !$toDate instanceof DateTime) {
                throw $this->getInvalidParamException(["fromDate", "toDate"]);
            }
            $attendanceRecordSearchFilterParams->setFromDate(
                new DateTime($fromDate->format('Y-m-d') . ' ' . '00:00:00')
            );

            $attendanceRecordSearchFilterParams->setToDate(
                new DateTime($toDate->format('Y-m-d') . ' ' . '23:59:59')
            );
        }

        $attendanceRecordSearchFilterParams->setEmployeeNumbers([$employeeNumber]);

        $attendanceRecords = $this->getAttendanceService()
            ->getAttendanceDao()
            ->getAttendanceRecordList($attendanceRecordSearchFilterParams);

        // BR (022): which punches of these records carry a photo
        $attendanceRecords = $this->withBrPhotos($attendanceRecords);

        $attendanceRecordCount = $this->getAttendanceService()
            ->getAttendanceDao()
            ->getAttendanceRecordListCount($attendanceRecordSearchFilterParams);

        $attendanceRecordTotalDuration = $this->getAttendanceService()
            ->getAttendanceDao()
            ->getTotalWorkingTime($attendanceRecordSearchFilterParams);
        $attendanceRecordTotalDuration = $attendanceRecordTotalDuration === null ? 0 : $attendanceRecordTotalDuration['total'];

        return new EndpointCollectionResult(
            AttendanceRecordListModel::class,
            [$attendanceRecords],
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => $attendanceRecordCount,
                'sum' => [
                    'hours' => floor($attendanceRecordTotalDuration / 3600),
                    'minutes' => ($attendanceRecordTotalDuration / 60) % 60,
                    'label' => $this->getNumberHelper()->numberFormat($attendanceRecordTotalDuration / 3600, 2),
                ],
            ])
        );
    }

    /**
     * @return int|null
     */
    protected function getEmpNumber(): ?int
    {
        return $this->getRequestParams()->getInt(
            RequestParams::PARAM_TYPE_ATTRIBUTE,
            CommonParams::PARAMETER_EMP_NUMBER
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_DATE,
                    new Rule(Rules::API_DATE)
                ),
            ),
            $this->getValidationDecorator()->requiredParamRule(
                new ParamRule(
                    CommonParams::PARAMETER_EMP_NUMBER,
                    new Rule(Rules::POSITIVE),
                    new Rule(Rules::ENTITY_ID_EXISTS, [Employee::class]),
                    new Rule(
                        EmployeeDataGroupReadPermissionRule::class,
                        ['apiv2_attendance_employee_attendance_record']
                    ),
                    new Rule(Rules::IN_ACCESSIBLE_ENTITY_ID, [Employee::class])
                )
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::FILTER_FROM_DATE,
                    new Rule(Rules::API_DATE)
                ),
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::FILTER_TO_DATE,
                    new Rule(Rules::API_DATE)
                ),
            ),
            ...$this->getSortingAndPaginationParamsRules(AttendanceRecordSearchFilterParams::ALLOWED_SORT_FIELDS)
        );
    }

    /**
     * @OA\Post(
     *     path="/api/v2/attendance/employees/{empNumber}/records",
     *     tags={"Attendance/Employee Attendance"},
     *     summary="Create an Employee's Attendance Record",
     *     operationId="create-an-employees-attendance-record",
     *     @OA\PathParameter(
     *         name="empNumber",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="date", type="string", format="date"),
     *             @OA\Property(property="time", type="string"),
     *             @OA\Property(property="timezoneOffset", type="string"),
     *             @OA\Property(property="timezoneName", type="string"),
     *             @OA\Property(property="note", type="string"),
     *             required={"date", "name", "time", "timezoneOffset", "timezoneName"}
     *         )
     *     ),
     *     @OA\Response(response="200",
     *         description="Success",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 ref="#/components/schemas/Attendance-AttendanceRecordModel"
     *             ),
     *             @OA\Property(property="meta", type="object")
     *         )
     *     )
     * )
     *
     * @inheritDoc
     */
    public function create(): EndpointResourceResult
    {
        $this->currentPunch = 'IN';
        $this->assertPunchByOwnerOnly();
        $this->beginTransaction();
        try {
            list(
                $empNumber,
                $date,
                $time,
                $timezoneOffset,
                $timezoneName,
                $note,
                $latitude,
                $longitude
            ) = $this->getCommonRequestParams();
            $allowedWorkflowItems = $this->getUserRoleManager()->getAllowedActions(
                WorkflowStateMachine::FLOW_ATTENDANCE,
                AttendanceRecord::STATE_INITIAL,
                [],
                [],
                [Employee::class => $empNumber]
            );
            $this->userAllowedPunchInActions(array_keys($allowedWorkflowItems));
            // BR: a punch recorded for someone else has to say why.
            if (!$this->isGeofenceApplicable()) {
                $this->validateProxyPunch($note);
            }
            $attendanceRecord = new AttendanceRecord();
            $attendanceRecord->getDecorator()->setEmployeeByEmpNumber($empNumber);
            $punchInDateTime = $this->extractPunchDateTime($date . ' ' . $time, $timezoneOffset);
            $punchInUTCDateTime = (clone $punchInDateTime)->setTimezone(
                new DateTimeZone(DateTimeHelperService::TIMEZONE_UTC)
            );
            // BR: self punches go through the fence (station + personal fences),
            // the photo and the fake-GPS signals; outside, it becomes a pendency
            // or is refused, as attendance.br.geofence.outside_mode says.
            $selfPunchPlan = $this->isGeofenceApplicable()
                ? $this->planSelfPunch($latitude, $longitude, $punchInUTCDateTime)
                : null;
            $overlappingPunchInRecords = $this->getAttendanceService()
                ->getAttendanceDao()
                ->checkForPunchInOverLappingRecordsForUpdate($punchInUTCDateTime, $empNumber);
            if ($overlappingPunchInRecords) {
                throw AttendanceServiceException::punchInOverlapFound();
            }
            $this->setPunchInAttendanceRecord(
                $attendanceRecord,
                AttendanceRecord::STATE_PUNCHED_IN,
                $punchInUTCDateTime,
                $punchInDateTime,
                $timezoneOffset,
                $timezoneName,
                $note
            );
            // BR: persist captured GPS coordinates (nullable — non-blocking when geofence is off)
            $attendanceRecord->setPunchInLatitude($latitude !== null ? (string)$latitude : null);
            $attendanceRecord->setPunchInLongitude($longitude !== null ? (string)$longitude : null);
            $attendanceRecord = $this->getAttendanceService()->getAttendanceDao()->savePunchRecord($attendanceRecord);
            $this->logProxyPunchIfApplicable($attendanceRecord, $note);
            $this->logOfflineSyncIfApplicable($attendanceRecord);
            $pendency = $this->applySelfPunchPlan($selfPunchPlan, $attendanceRecord, PunchPendencyService::PUNCH_IN);
            $this->commitTransaction();
            return new EndpointResourceResult(
                AttendanceRecordModel::class,
                $attendanceRecord,
                new ParameterBag(['pendency' => $pendency])
            );
        } catch (AttendanceServiceException $e) {
            $this->rollBackTransaction();
            throw $this->getBadRequestException($e->getMessage());
        } catch (Exception $e) {
            $this->rollBackTransaction();
            throw $e;
        }
    }

    /**
     * @return array
     */
    protected function getCommonRequestParams(): array
    {
        return [
            $this->getRequestParams()->getInt(
                RequestParams::PARAM_TYPE_ATTRIBUTE,
                CommonParams::PARAMETER_EMP_NUMBER,
                $this->getAuthUser()->getEmpNumber()
            ),
            $this->getRequestParams()->getString(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_DATE
            ),
            $this->getRequestParams()->getString(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_TIME
            ),
            $this->getRequestParams()->getFloat(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_TIMEZONE_OFFSET
            ),
            $this->getRequestParams()->getString(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_TIMEZONE_NAME
            ),
            $this->getRequestParams()->getStringOrNull(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_NOTE
            ),
            $this->getRequestParams()->getFloatOrNull(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_LATITUDE
            ),
            $this->getRequestParams()->getFloatOrNull(
                RequestParams::PARAM_TYPE_BODY,
                self::PARAMETER_LONGITUDE
            )
        ];
    }

    /**
     * @param array $allowedActions
     * @return void
     * @throws ForbiddenException
     */
    protected function userAllowedPunchInActions(array $allowedActions): void
    {
        if (!in_array(
            WorkflowStateMachine::ATTENDANCE_ACTION_PROXY_PUNCH_IN,
            $allowedActions
        )) {
            throw $this->getForbiddenException();
        }
    }

    /**
     * @param string $dateTime
     * @param float $timezoneOffset
     * @return DateTime
     * @throws Exception
     */
    protected function extractPunchDateTime(string $dateTime, float $timezoneOffset): DateTime
    {
        return new DateTime(
            $dateTime,
            $this->getDateTimeHelper()->getTimezoneByTimezoneOffset($timezoneOffset)
        );
    }

    /**
     * @param AttendanceRecord $attendanceRecord
     * @param string $state
     * @param DateTime $punchInUtcTime
     * @param DateTime $punchInUserTime
     * @param float $punchInTimezoneOffset
     * @param string $punchInTimezoneName
     * @param string|null $punchInNote
     */
    protected function setPunchInAttendanceRecord(
        AttendanceRecord $attendanceRecord,
        string $state,
        DateTime $punchInUtcTime,
        DateTime $punchInUserTime,
        float $punchInTimezoneOffset,
        string $punchInTimezoneName,
        ?string $punchInNote
    ): void {
        $attendanceRecord->setState($state);
        $attendanceRecord->setPunchInUtcTime($punchInUtcTime);
        $attendanceRecord->setPunchInUserTime($punchInUserTime);
        $attendanceRecord->setPunchInTimeOffset($punchInTimezoneOffset);
        $attendanceRecord->setPunchInTimezoneName($punchInTimezoneName);
        $attendanceRecord->setPunchInNote($punchInNote);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            ...$this->getCommonValidationRules()
        );
    }

    /**
     * @return array
     */
    protected function getCommonValidationRules(): array
    {
        return [
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    CommonParams::PARAMETER_EMP_NUMBER,
                    new Rule(Rules::IN_ACCESSIBLE_EMP_NUMBERS)
                )
            ),
            new ParamRule(
                self::PARAMETER_DATE,
                new Rule(Rules::API_DATE)
            ),
            new ParamRule(
                self::PARAMETER_TIME,
                new Rule(Rules::TIME, ['H:i'])
            ),
            new ParamRule(
                self::PARAMETER_TIMEZONE_OFFSET,
                new Rule(Rules::TIMEZONE_OFFSET)
            ),
            new ParamRule(
                self::PARAMETER_TIMEZONE_NAME,
                new Rule(Rules::TIMEZONE_NAME)
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_NOTE,
                    new Rule(Rules::STRING_TYPE),
                    new Rule(Rules::LENGTH, [null, self::PARAMETER_RULE_NOTE_MAX_LENGTH])
                ),
                true
            ),
            // BR: GPS coordinates (optional — captured by the mobile punch experience)
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_LATITUDE,
                    new Rule(Rules::FLOAT_VAL),
                    new Rule(Rules::BETWEEN, [-90, 90])
                )
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_LONGITUDE,
                    new Rule(Rules::FLOAT_VAL),
                    new Rule(Rules::BETWEEN, [-180, 180])
                )
            ),
            // BR (022): GPS accuracy in meters, as the browser reported it
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_ACCURACY,
                    new Rule(Rules::FLOAT_VAL),
                    new Rule(Rules::BETWEEN, [0, 1000000])
                )
            ),
            // BR (022): photo taken at punch time, as a data URI
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_PHOTO,
                    new Rule(Rules::STRING_TYPE)
                )
            ),
            // BR (025): PIN da batida
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_PIN,
                    new Rule(Rules::STRING_TYPE),
                    new Rule(Rules::LENGTH, [0, 12])
                )
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_PIN_PROOF,
                    new Rule(Rules::STRING_TYPE),
                    new Rule(Rules::LENGTH, [0, 64])
                )
            ),
            // BR: punch replayed from the offline queue.
            // JSON body carries a real boolean: BOOL_TYPE rejects null, so only
            // NotRequired passes when the flag is absent. BOOL_VAL would accept
            // null as false too, and ONE_OF would reject the request.
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_OFFLINE_SYNC,
                    new Rule(Rules::BOOL_TYPE)
                )
            )
        ];
    }

    /**
     * @OA\Delete(
     *     path="/api/v2/attendance/employees/{empNumber}/records",
     *     tags={"Attendance/Employee Attendance"},
     *     summary="Delete an Employee's Attendance Records",
     *     operationId="delete-an-employees-attendance-records",
     *     @OA\PathParameter(
     *         name="empNumber",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/DeleteRequestBody"),
     *     @OA\Response(response="200", ref="#/components/responses/DeleteResponse"),
     *     @OA\Response(response="403", ref="#/components/responses/ForbiddenResponse")
     * )
     *
     * @inheritDoc
     */
    public function delete(): EndpointResult
    {
        try {
            $attendanceRecordIds = $this->getRequestParams()->getArray(
                RequestParams::PARAM_TYPE_BODY,
                CommonParams::PARAMETER_IDS
            );
            $attendanceRecordOwnedEmpNumber = $this->getRequestParams()->getIntOrNull(
                RequestParams::PARAM_TYPE_ATTRIBUTE,
                CommonParams::PARAMETER_EMP_NUMBER,
                $this->getAuthUser()->getEmpNumber()
            );
            // BR (023): ninguem apaga a batida de outra pessoa; a tentativa fica na trilha.
            if (!PunchOwnershipRules::isOwner($this->getAuthUser()->getEmpNumber(), $attendanceRecordOwnedEmpNumber)) {
                $this->logBlockedAttempt($attendanceRecordIds, 'Tentativa de apagar batida de outra pessoa');
                throw $this->getForbiddenException(PunchOwnershipException::notTheOwner()->getMessage());
            }
            if (!$this->isAuthUserAllowedToPerformDeleteActions($attendanceRecordOwnedEmpNumber)) {
                throw $this->getForbiddenException();
            }
            if (empty($attendanceRecordIds)) {
                throw AttendanceServiceException::deletableAttendanceRecordIdsEmpty();
            }
            $userAllowedAttendanceRecords = $this->getAttendanceService()
                ->getAttendanceDao()
                ->getAttendanceRecordsByEmpNumberAndIds($attendanceRecordOwnedEmpNumber, $attendanceRecordIds);
            $userAllowedAttendanceRecordIds = array_map(
                fn (AttendanceRecord $attendanceRecord) => $attendanceRecord->getId(),
                $userAllowedAttendanceRecords
            );
            if (count($userAllowedAttendanceRecordIds) !== count($attendanceRecordIds)) {
                throw $this->getForbiddenException();
            }
            $this->getAttendanceService()->getAttendanceDao()->deleteAttendanceRecords($attendanceRecordIds);
            return new EndpointResourceResult(ArrayModel::class, $attendanceRecordIds);
        } catch (AttendanceServiceException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
    }

    /**
     * @param int $attendanceRecordOwnedEmpNumber
     * @return bool
     */
    private function isAuthUserAllowedToPerformDeleteActions(int $attendanceRecordOwnedEmpNumber): bool
    {
        $loggedInUserEmpNumber = $this->getAuthUser()->getEmpNumber();
        $rolesToInclude = [];
        //check the configuration as ESS since Admin user is always allowed to delete self records
        if ($attendanceRecordOwnedEmpNumber === $loggedInUserEmpNumber) {
            $rolesToInclude = ['ESS'];
        }
        //If delete own attendance record, get the allowed actions list as an ESS user
        //If delete someone else's attendance record, get the allowed actions list as a Supervisor
        //Admin is always allowed to edit others records
        $allowedWorkflowItems = $this->getUserRoleManager()->getAllowedActions(
            WorkflowStateMachine::FLOW_ATTENDANCE,
            AttendanceRecord::STATE_PUNCHED_IN,
            [],
            $rolesToInclude,
            [Employee::class => $attendanceRecordOwnedEmpNumber]
        );
        //check whether work flow item allowed for the user
        if (!in_array(WorkflowStateMachine::ATTENDANCE_ACTION_DELETE, array_keys($allowedWorkflowItems))) {
            return false;
        }
        return true;
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    CommonParams::PARAMETER_EMP_NUMBER,
                    new Rule(Rules::IN_ACCESSIBLE_EMP_NUMBERS)
                )
            ),
            new ParamRule(
                CommonParams::PARAMETER_IDS,
                new Rule(Rules::ARRAY_TYPE)
            ),
        );
    }

    /**
     * @inheritDoc
     */
    public function getOne(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @OA\Put(
     *     path="/api/v2/attendance/employees/{empNumber}/records",
     *     tags={"Attendance/Employee Attendance"},
     *     summary="Update an Employee's Attendance Record",
     *     operationId="update-an-employees-attendance-record",
     *     @OA\PathParameter(
     *         name="empNumber",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="date", type="string", format="date"),
     *             @OA\Property(property="time", type="string"),
     *             @OA\Property(property="timezoneOffset", type="string"),
     *             @OA\Property(property="timezoneName", type="string"),
     *             @OA\Property(property="note", type="string"),
     *             required={"date", "name", "time", "timezoneOffset", "timezoneName"}
     *         )
     *     ),
     *     @OA\Response(response="200",
     *         description="Success",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 ref="#/components/schemas/Attendance-AttendanceRecordModel"
     *             ),
     *             @OA\Property(property="meta", type="object")
     *         )
     *     )
     * )
     *
     * @inheritDoc
     */
    public function update(): EndpointResult
    {
        $this->currentPunch = 'OUT';
        $this->assertPunchByOwnerOnly();
        try {
            list(
                $empNumber,
                $date,
                $time,
                $timezoneOffset,
                $timezoneName,
                $note,
                $latitude,
                $longitude
            ) = $this->getCommonRequestParams();
            $allowedWorkflowItems = $this->getUserRoleManager()->getAllowedActions(
                WorkflowStateMachine::FLOW_ATTENDANCE,
                AttendanceRecord::STATE_PUNCHED_IN,
                [],
                [],
                [Employee::class => $empNumber]
            );
            $this->userAllowedPunchOutActions(array_keys($allowedWorkflowItems));
            // BR: a punch recorded for someone else has to say why.
            if (!$this->isGeofenceApplicable()) {
                $this->validateProxyPunch($note);
            }
            $lastPunchInRecord = $this->getAttendanceService()
                ->getAttendanceDao()
                ->getLastPunchRecordByEmployeeNumberAndActionableList($empNumber, [AttendanceRecord::STATE_PUNCHED_IN]);
            if (is_null($lastPunchInRecord)) {
                throw AttendanceServiceException::punchOutAlreadyExist();
            }
            $punchOutDateTime = $this->extractPunchDateTime($date . ' ' . $time, $timezoneOffset);
            $punchOutUTCDateTime = (clone $punchOutDateTime)->setTimezone(
                new DateTimeZone(DateTimeHelperService::TIMEZONE_UTC)
            );
            $overlappingPunchOutRecords = $this->getAttendanceService()
                ->getAttendanceDao()
                ->checkForPunchOutOverLappingRecords($punchOutUTCDateTime, $empNumber);
            if (!$overlappingPunchOutRecords) {
                throw AttendanceServiceException::punchOutOverlapFound();
            }
            // BR: same rules as the punch in (fence, photo, fake GPS, pendency).
            $selfPunchPlan = $this->isGeofenceApplicable()
                ? $this->planSelfPunch($latitude, $longitude, $punchOutUTCDateTime)
                : null;
            $this->setPunchOutAttendanceRecord(
                $lastPunchInRecord,
                AttendanceRecord::STATE_PUNCHED_OUT,
                $punchOutUTCDateTime,
                $punchOutDateTime,
                $timezoneOffset,
                $timezoneName,
                $note
            );
            // BR: persist captured GPS coordinates (nullable — non-blocking when geofence is off)
            $lastPunchInRecord->setPunchOutLatitude($latitude !== null ? (string)$latitude : null);
            $lastPunchInRecord->setPunchOutLongitude($longitude !== null ? (string)$longitude : null);
            $attendanceRecord = $this->getAttendanceService()->getAttendanceDao()->savePunchRecord($lastPunchInRecord);
            $this->logProxyPunchIfApplicable($attendanceRecord, $note);
            $this->logOfflineSyncIfApplicable($attendanceRecord);
            $pendency = $this->applySelfPunchPlan($selfPunchPlan, $attendanceRecord, PunchPendencyService::PUNCH_OUT);
            return new EndpointResourceResult(
                AttendanceRecordModel::class,
                $attendanceRecord,
                new ParameterBag(['pendency' => $pendency])
            );
        } catch (AttendanceServiceException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
    }

    /**
     * @param array $allowedActions
     * @return void
     * @throws ForbiddenException
     */
    protected function userAllowedPunchOutActions(array $allowedActions): void
    {
        if (!in_array(
            WorkflowStateMachine::ATTENDANCE_ACTION_PROXY_PUNCH_OUT,
            $allowedActions
        )) {
            throw $this->getForbiddenException();
        }
    }

    /**
     * @param AttendanceRecord $attendanceRecord
     * @param string $state
     * @param DateTime $punchOutUtcTime
     * @param DateTime $punchOutUserTime
     * @param float $punchOutTimezoneOffset
     * @param string $punchOutTimezoneName
     * @param string|null $punchOutNote
     */
    protected function setPunchOutAttendanceRecord(
        AttendanceRecord $attendanceRecord,
        string $state,
        DateTime $punchOutUtcTime,
        DateTime $punchOutUserTime,
        float $punchOutTimezoneOffset,
        string $punchOutTimezoneName,
        ?string $punchOutNote
    ): void {
        $attendanceRecord->setState($state);
        $attendanceRecord->setPunchOutUtcTime($punchOutUtcTime);
        $attendanceRecord->setPunchOutUserTime($punchOutUserTime);
        $attendanceRecord->setPunchOutTimeOffset($punchOutTimezoneOffset);
        $attendanceRecord->setPunchOutTimezoneName($punchOutTimezoneName);
        $attendanceRecord->setPunchOutNote($punchOutNote);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            ...$this->getCommonValidationRules()
        );
    }

    /**
     * BR: Geofence only applies to self punches (Portaria 673/2021).
     * Proxy punches by Admin/Supervisor on behalf of an employee are never blocked.
     *
     * @return bool
     */
    /**
     * BR (023, regra do HRR de 10/12/2026): batida so' o proprio funcionario,
     * pela tela de ponto (/api/v2/attendance/records, MyAttendanceRecordAPI).
     * Esta rota (/employees/{empNumber}/records) era a batida em nome de outro
     * (procuracao) -- e, para a propria pessoa, pulava a conferencia do
     * relogio. Fechada para criar e fechar batida; corrigir e' pedido de
     * correcao (AttendanceRetificationAPI).
     */
    protected function assertPunchByOwnerOnly(): void
    {
        throw $this->getForbiddenException(PunchOwnershipException::notTheOwner()->getMessage());
    }

    /**
     * @param array $recordIds
     */
    protected function logBlockedAttempt(array $recordIds, string $note): void
    {
        $audit = new AttendanceAuditService($this->getEntityManager());
        foreach ($recordIds as $id) {
            $record = $this->getAttendanceService()->getAttendanceDao()->getAttendanceRecordById((int)$id);
            if ($record instanceof AttendanceRecord) {
                $audit->logBr($record, AttendanceAuditLog::ACTION_BLOCKED, null, null, null, $note);
            }
        }
    }

    protected function isGeofenceApplicable(): bool
    {
        return $this->getAuthUser()->getEmpNumber() === $this->getEmpNumber();
    }

    /**
     * BR: whether this request is replaying a punch taken without signal.
     *
     * @return bool
     */
    protected function isOfflineSync(): bool
    {
        return $this->getRequestParams()->getBooleanOrNull(
            RequestParams::PARAM_TYPE_BODY,
            self::PARAMETER_OFFLINE_SYNC
        ) === true;
    }

    /**
     * BR: mark a punch that arrived through the offline queue, so a record
     * carrying a time the server never saw is visible as such in the trail.
     *
     * @param AttendanceRecord $record
     */
    protected function logOfflineSyncIfApplicable(AttendanceRecord $record): void
    {
        if (!$this->isOfflineSync()) {
            return;
        }
        (new AttendanceAuditService($this->getEntityManager()))->logOfflineSync($record);
    }

    /**
     * BR: a punch recorded on somebody else's behalf cannot be geofenced --
     * the coordinates are the operator's, not the worker's. At a company that
     * demands geofence it must carry a reason, which lands in the audit trail.
     *
     * @param string|null $note
     * @throws AttendanceServiceException
     */
    protected function validateProxyPunch(?string $note): void
    {
        ProxyPunchGuard::assertJustified(false, $this->isGeofenceRequiredForTarget(), $note);
    }

    /**
     * BR: whether the employee being punched for belongs to a company that
     * switched geofence on, with the master switch taken into account.
     *
     * @return bool
     */
    protected function isGeofenceRequiredForTarget(): bool
    {
        $employee = $this->getEntityManager()->find(Employee::class, $this->getEmpNumber());
        if (!$employee instanceof Employee) {
            return false;
        }
        $geofenceService = new GeofenceService();
        return $geofenceService->isEnabled() && $geofenceService->isRequiredForEmployee($employee);
    }

    /**
     * BR: record the reason a punch was made for someone else, so the bypass
     * is queryable rather than inferred from changed_by not matching.
     *
     * @param AttendanceRecord $record
     * @param string|null $note
     */
    protected function logProxyPunchIfApplicable(AttendanceRecord $record, ?string $note): void
    {
        if ($this->isGeofenceApplicable() || !$this->isGeofenceRequiredForTarget()) {
            return;
        }
        (new AttendanceAuditService($this->getEntityManager()))
            ->logProxyPunch($record, (string)$note);
    }

    /**
     * BR (022): marks, on each listed record, the punches that have a photo
     * (['IN', 'OUT']), so the record screens can show it.
     *
     * @param array $records rows from getAttendanceRecordList()
     * @return array
     */
    protected function withBrPhotos(array $records): array
    {
        $ids = array_values(array_filter(array_map(static fn ($r) => $r['id'] ?? null, $records)));
        if (empty($ids)) {
            return $records;
        }
        $photos = (new PunchPhotoService())->forRecords(array_map('intval', $ids));
        foreach ($records as &$record) {
            $record['brPhotos'] = array_keys($photos[(int)($record['id'] ?? 0)] ?? []);
        }
        unset($record);
        return $records;
    }

    /**
     * BR (022): everything a self punch must pass before it is saved.
     *
     * Order: photo (refused when required and missing), then the fence
     * (station fences + the person's own), fake-GPS signals and lateness.
     * The outcome is accept, pending or refuse (PunchPendencyRules::outcome);
     * refusals throw here, before anything is written.
     *
     * @param float|null $latitude
     * @param float|null $longitude
     * @param DateTime $punchUtc
     * @return array the plan applySelfPunchPlan() carries out after the save
     * @throws AttendanceServiceException
     */
    protected function planSelfPunch(?float $latitude, ?float $longitude, DateTime $punchUtc): array
    {
        $settings = new PunchRuleSettings();
        $photoData = $this->getRequestParams()->getStringOrNull(
            RequestParams::PARAM_TYPE_BODY,
            self::PARAMETER_PHOTO
        );
        $hasPhoto = $photoData !== null && trim($photoData) !== '';
        PunchPhotoRules::assertPresence($settings->photoMode(), true, $hasPhoto);
        $photo = PunchPhotoRules::shouldStore($settings->photoMode(), true, $hasPhoto)
            ? PunchPhotoRules::decode($photoData, $settings->photoMaxBytes())
            : null;

        $accuracy = $this->getRequestParams()->getFloatOrNull(
            RequestParams::PARAM_TYPE_BODY,
            self::PARAMETER_ACCURACY
        );

        $employee = $this->getEntityManager()->find(Employee::class, $this->getAuthUser()->getEmpNumber());
        $geofence = $employee instanceof Employee
            ? (new GeofenceService())->validateForEmployee($employee, $latitude, $longitude)
            : ['valid' => true, 'reason' => null, 'nearestDistance' => null, 'nearestName' => null, 'required' => false];

        $signals = [];
        if ($settings->fakeGpsCheck() && ($geofence['required'] ?? false)
            && $latitude !== null && $longitude !== null
        ) {
            $signals = GpsSuspicionRules::evaluate(
                $latitude,
                $longitude,
                $accuracy,
                (new PunchPendencyService())->previousFix($this->getAuthUser()->getEmpNumber()),
                $punchUtc
            );
        }

        $nowUtc = new DateTime('now', new DateTimeZone(DateTimeHelperService::TIMEZONE_UTC));
        $delayMinutes = (int)floor(($nowUtc->getTimestamp() - $punchUtc->getTimestamp()) / 60);
        $late = PunchPendencyRules::isLate($this->isOfflineSync(), $delayMinutes, $settings->lateMinutes());

        $outcome = PunchPendencyRules::outcome($settings->outsideMode(), $geofence, $signals, $late);
        if ($outcome['action'] === PunchPendencyRules::ACTION_REFUSE) {
            $this->throwPunchRefusal($outcome['refuse']);
        }

        return [
            'photo' => $photo,
            'outcome' => $outcome,
            'detail' => array_filter([
                'distanciaMetros' => $geofence['nearestDistance'] !== null ? (int)round($geofence['nearestDistance']) : null,
                'cercaMaisProxima' => $geofence['nearestName'] ?? null,
                'sinaisGps' => $signals ?: null,
                'atrasoMinutos' => $late ? $delayMinutes : null,
                'offline' => $this->isOfflineSync() ?: null,
            ], static fn ($v) => $v !== null),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
        ];
    }

    /**
     * BR (022): after the record is saved -- keep the photo and, when the
     * punch went to approval, open the pendency (which holds the record out
     * of the hour calculation until approved).
     *
     * @param array|null $plan from planSelfPunch(); null for proxy punches
     * @param AttendanceRecord $record
     * @param string $punch IN | OUT
     * @return array|null what the punch screen tells the employee
     */
    protected function applySelfPunchPlan(?array $plan, AttendanceRecord $record, string $punch): ?array
    {
        if ($plan === null) {
            return null;
        }
        if ($plan['photo'] !== null) {
            (new PunchPhotoService())->store($record, $punch, $plan['photo']);
        }
        if ($plan['outcome']['action'] !== PunchPendencyRules::ACTION_PENDING) {
            return null;
        }
        $id = (new PunchPendencyService())->open(
            $record,
            $punch,
            $plan['outcome']['reasons'],
            $plan['detail'],
            $plan['latitude'],
            $plan['longitude'],
            $plan['accuracy']
        );
        return [
            'id' => $id,
            'reasons' => $plan['outcome']['reasons'],
            'justifications' => array_values(array_filter(
                PunchPendencyRules::justifications(),
                static fn (string $code) => !PunchPendencyRules::justificationManagerOnly($code)
            )),
        ];
    }

    /**
     * @param string|null $reason GeofenceService reason or 'gps_suspicious'
     * @throws AttendanceServiceException
     */
    protected function throwPunchRefusal(?string $reason): void
    {
        switch ($reason) {
            case 'missing_subunit':
                throw AttendanceServiceException::geofenceMissingSubunit();
            case 'geofence_not_configured':
                throw AttendanceServiceException::geofenceNotConfigured();
            case 'missing_coordinates':
                throw AttendanceServiceException::geofenceCoordinatesMissing();
            case 'gps_suspicious':
                throw PunchRuleException::gpsSuspicious();
            default:
                throw AttendanceServiceException::geofenceOutsideAllowedArea();
        }
    }
}
