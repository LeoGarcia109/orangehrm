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
use OrangeHRM\Attendance\Exception\PunchOwnershipException;
use OrangeHRM\Attendance\Service\AttendanceAuditService;
use OrangeHRM\Attendance\Service\PunchCorrectionNotifier;
use OrangeHRM\Attendance\Service\PunchCorrectionRequestService;
use OrangeHRM\Attendance\Service\PunchOwnershipRules;
use OrangeHRM\Attendance\Service\PunchRuleSettings;
use OrangeHRM\Attendance\Traits\Service\AttendanceServiceTrait;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CrudEndpoint;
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
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\AttendanceAuditLog;
use OrangeHRM\Entity\AttendanceRecord;
use OrangeHRM\Entity\AttendanceRetification;
use OrangeHRM\Entity\Employee;

/**
 * BR (023): pedido de correcao de ponto.
 *
 * Regra do HRR (10/12/2026): so' o proprio funcionario mexe na batida dele.
 * Esquecimento ou erro vira pedido dele (corrigir uma batida que existe, ou
 * incluir uma que faltou inteira); so' o RH ou o Admin decide (nunca gestor),
 * e ninguem decide o proprio pedido. Aprovar aplica exatamente o que o funcionario pediu --
 * o RH nao escolhe horario. Tudo fica na trilha do ponto.
 *
 * Desde a 029 a correcao entra na hora (como na Solides); o RH/Admin contesta.
 *
 * GET    /api/v2/attendance/br/retification          RH/Admin: todos; os demais: os proprios
 *        ?status=CONTESTED                           so' as "em desacordo"
 * POST   /api/v2/attendance/br/retification          o funcionario corrige (vale na hora)
 * PUT    /api/v2/attendance/br/retification/{id}     RH/Admin: {retificationAction: CONTEST, note}
 */
class AttendanceRetificationAPI extends Endpoint implements CrudEndpoint
{
    use EntityManagerHelperTrait;
    use AuthUserTrait;
    use AttendanceServiceTrait;

    public const PARAMETER_RECORD_ID = 'recordId';
    public const PARAMETER_EMP_NUMBER = 'empNumber';
    public const PARAMETER_STATUS = 'status';
    public const PARAMETER_REASON = 'reason';
    public const PARAMETER_PUNCH_IN_DATE = 'punchInDate';
    public const PARAMETER_PUNCH_IN_TIME = 'punchInTime';
    public const PARAMETER_PUNCH_OUT_DATE = 'punchOutDate';
    public const PARAMETER_PUNCH_OUT_TIME = 'punchOutTime';
    public const PARAMETER_TIMEZONE_OFFSET = 'timezoneOffset';
    public const PARAMETER_TIMEZONE_NAME = 'timezoneName';
    public const PARAMETER_ACTION = 'retificationAction';
    public const PARAMETER_NOTE = 'note';

    private const DEFAULT_OFFSET = -3.0;
    private const DEFAULT_TIMEZONE = 'America/Bahia';
    private const SEE_ALL_ROLES = ['Admin', 'RH'];

    public function getAll(): EndpointResult
    {
        $empNumber = $this->getRequestParams()->getIntOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_EMP_NUMBER
        );
        $status = $this->getRequestParams()->getStringOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_STATUS
        );
        // Quem nao e' RH/Admin ve so' os proprios pedidos.
        if (!in_array($this->getAuthUser()->getUserRoleName(), self::SEE_ALL_ROLES, true)) {
            $empNumber = $this->getAuthUser()->getEmpNumber();
        }

        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('r')
            ->from(AttendanceRetification::class, 'r')
            ->orderBy('r.createdAt', 'DESC');
        if ($empNumber !== null) {
            $qb->andWhere('r.employee = :empNumber')->setParameter('empNumber', $empNumber);
        }
        if ($status !== null && strtoupper($status) === 'CONTESTED') {
            $qb->andWhere('r.contestedAt IS NOT NULL');
        } elseif ($status !== null) {
            $qb->andWhere('r.status = :status')->setParameter('status', strtoupper($status));
        }
        $total = (int)(clone $qb)->select('COUNT(r.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $limit = $this->getRequestParams()->getInt(RequestParams::PARAM_TYPE_QUERY, CommonParams::PARAMETER_LIMIT, 50);
        $offset = $this->getRequestParams()->getInt(RequestParams::PARAM_TYPE_QUERY, CommonParams::PARAMETER_OFFSET, 0);
        $qb->setFirstResult($offset)->setMaxResults($limit > 0 ? $limit : 50);

        $rows = array_map(fn (AttendanceRetification $r) => $this->normalize($r), $qb->getQuery()->getResult());
        return new EndpointCollectionResult(
            ArrayModel::class,
            $rows,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => $total,
                'canDecide' => PunchOwnershipRules::isApprover((string)$this->getAuthUser()->getUserRoleName()),
                'empNumber' => $this->getAuthUser()->getEmpNumber(),
            ])
        );
    }

    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_EMP_NUMBER, new Rule(Rules::POSITIVE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_STATUS, new Rule(Rules::IN, [['PENDING', 'APPROVED', 'REJECTED', 'CONTESTED']]))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(CommonParams::PARAMETER_LIMIT, new Rule(Rules::ZERO_OR_POSITIVE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(CommonParams::PARAMETER_OFFSET, new Rule(Rules::ZERO_OR_POSITIVE))
            ),
        );
    }

    /**
     * O funcionario pede: corrigir uma batida dele (recordId) ou incluir uma
     * que faltou (sem recordId).
     */
    public function create(): EndpointResult
    {
        $authEmp = (int)$this->getAuthUser()->getEmpNumber();
        $params = $this->getRequestParams();
        $recordId = $params->getIntOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_RECORD_ID);
        $reason = trim($params->getString(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_REASON));
        $offset = $params->getFloatOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_TIMEZONE_OFFSET)
            ?? self::DEFAULT_OFFSET;
        $tzName = $params->getStringOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_TIMEZONE_NAME)
            ?? self::DEFAULT_TIMEZONE;

        $em = $this->getEntityManager();
        $record = null;
        if ($recordId !== null) {
            $record = $em->find(AttendanceRecord::class, $recordId);
            if (!$record instanceof AttendanceRecord) {
                throw $this->getRecordNotFoundException();
            }
        }

        try {
            $retification = (new PunchCorrectionRequestService())->request(
                $authEmp,
                $record,
                $this->requestedTime(self::PARAMETER_PUNCH_IN_DATE, self::PARAMETER_PUNCH_IN_TIME, $offset),
                $this->requestedTime(self::PARAMETER_PUNCH_OUT_DATE, self::PARAMETER_PUNCH_OUT_TIME, $offset),
                $reason,
                $offset,
                $tzName
            );
        } catch (PunchOwnershipException $e) {
            throw $this->toApiException($e);
        }

        return new EndpointResourceResult(ArrayModel::class, $this->normalize($retification));
    }

    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_RECORD_ID,
                    new Rule(Rules::POSITIVE),
                    new Rule(Rules::ENTITY_ID_EXISTS, [AttendanceRecord::class])
                )
            ),
            new ParamRule(self::PARAMETER_REASON, new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [1, 500])),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_PUNCH_IN_DATE, new Rule(Rules::API_DATE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_PUNCH_IN_TIME, new Rule(Rules::TIME, ['H:i']))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_PUNCH_OUT_DATE, new Rule(Rules::API_DATE))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_PUNCH_OUT_TIME, new Rule(Rules::TIME, ['H:i']))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_TIMEZONE_OFFSET, new Rule(Rules::NUMBER))
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_TIMEZONE_NAME, new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [1, 100]))
            ),
        );
    }

    /**
     * O RH aprova (aplica o que o funcionario pediu) ou recusa (com motivo).
     */
    public function update(): EndpointResult
    {
        // BR (029): a correcao ja' vale; o RH/Admin so' contesta ("em desacordo").
        $id = $this->getRequestParams()->getInt(RequestParams::PARAM_TYPE_ATTRIBUTE, CommonParams::PARAMETER_ID);
        $note = $this->getRequestParams()->getStringOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_NOTE);
        $retification = $this->getEntityManager()->find(AttendanceRetification::class, $id);
        if (!$retification instanceof AttendanceRetification) {
            throw $this->getRecordNotFoundException();
        }
        try {
            (new PunchCorrectionRequestService())->contest(
                $retification,
                (string)$this->getAuthUser()->getUserRoleName(),
                (int)$this->getAuthUser()->getEmpNumber(),
                $note
            );
        } catch (PunchOwnershipException $e) {
            throw $this->toApiException($e);
        }
        return new EndpointResourceResult(ArrayModel::class, $this->normalize($retification));
    }

    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_ID, new Rule(Rules::POSITIVE)),
            new ParamRule(self::PARAMETER_ACTION, new Rule(Rules::IN, [['CONTEST', 'contest']])),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(self::PARAMETER_NOTE, new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [0, 255])),
                true
            ),
        );
    }

    /**
     * O funcionario desiste do proprio pedido, enquanto ninguem decidiu.
     */
    public function delete(): EndpointResult
    {
        $ids = $this->getRequestParams()->getArray(RequestParams::PARAM_TYPE_BODY, CommonParams::PARAMETER_IDS);
        $authEmp = (int)$this->getAuthUser()->getEmpNumber();
        $em = $this->getEntityManager();
        $deleted = [];
        foreach ($ids as $id) {
            $retification = $em->find(AttendanceRetification::class, (int)$id);
            if (!$retification instanceof AttendanceRetification) {
                continue;
            }
            if (!PunchOwnershipRules::isOwner($authEmp, $retification->getEmployee()->getEmpNumber())) {
                throw $this->getForbiddenException(PunchOwnershipException::onlyOwnerRequests()->getMessage());
            }
            if ($retification->getStatus() !== AttendanceRetification::STATUS_PENDING) {
                continue;
            }
            $record = $retification->getOriginalRecord();
            $em->remove($retification);
            $em->flush();
            if ($record !== null && !$this->hasPendingFor($record)) {
                $record->setIsRectified(false);
                $em->persist($record);
                $em->flush();
            }
            $deleted[] = (int)$id;
        }
        return new EndpointResourceResult(ArrayModel::class, $deleted);
    }

    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_IDS, new Rule(Rules::ARRAY_TYPE))
        );
    }

    public function getOne(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }

    private function requestedTime(string $dateKey, string $timeKey, float $offset): ?DateTime
    {
        $date = $this->getRequestParams()->getStringOrNull(RequestParams::PARAM_TYPE_BODY, $dateKey);
        $time = $this->getRequestParams()->getStringOrNull(RequestParams::PARAM_TYPE_BODY, $timeKey);
        if (!$date || !$time) {
            return null;
        }
        return new DateTime("$date $time", $this->zone($offset));
    }

    private function zone(float $offset): DateTimeZone
    {
        $sign = $offset < 0 ? '-' : '+';
        $abs = abs($offset);
        return new DateTimeZone(sprintf('%s%02d:%02d', $sign, (int)floor($abs), (int)round(($abs - floor($abs)) * 60)));
    }

    private function now(float $offset): DateTime
    {
        return new DateTime('now', $this->zone($offset));
    }

    private function toUtc(DateTime $t): DateTime
    {
        return (clone $t)->setTimezone(new DateTimeZone('UTC'));
    }

    private function offsetString(float $offset): string
    {
        return (string)($offset == (int)$offset ? (int)$offset : $offset);
    }

    private function describeTimes(AttendanceRetification $r): string
    {
        return json_encode([
            'entrada' => $r->getRectifiedPunchInUserTime()?->format('Y-m-d H:i'),
            'saida' => $r->getRectifiedPunchOutUserTime()?->format('Y-m-d H:i'),
        ], JSON_UNESCAPED_UNICODE);
    }

    private function toApiException(PunchOwnershipException $e): \Exception
    {
        return $e->isForbidden()
            ? $this->getForbiddenException($e->getMessage())
            : $this->getBadRequestException($e->getMessage());
    }

    private function name(?int $empNumber): ?string
    {
        if (!$empNumber) {
            return null;
        }
        $e = $this->getEntityManager()->find(Employee::class, $empNumber);
        return $e instanceof Employee ? trim($e->getFirstName() . ' ' . $e->getLastName()) : null;
    }

    /**
     * Quando o pedido foi feito/decidido, na hora do posto (o banco guarda UTC).
     */
    private function local(\DateTimeInterface $t): string
    {
        return (new DateTime('@' . $t->getTimestamp()))
            ->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE))
            ->format('Y-m-d H:i');
    }

    private function normalize(AttendanceRetification $r): array
    {
        $rec = $r->getOriginalRecord();
        $emp = $r->getEmployee();
        return [
            'id' => $r->getId(),
            'status' => $r->getStatus(),
            'kind' => $r->getKind(),
            'reason' => $r->getReason(),
            'employee' => [
                'empNumber' => $emp->getEmpNumber(),
                'name' => trim($emp->getFirstName() . ' ' . $emp->getLastName()),
            ],
            'record' => $rec ? [
                'id' => $rec->getId(),
                'punchIn' => $rec->getPunchInUserTime()?->format('Y-m-d H:i'),
                'punchOut' => $rec->getPunchOutUserTime()?->format('Y-m-d H:i'),
                'state' => $rec->getState(),
            ] : null,
            'requested' => [
                'punchIn' => $r->getRectifiedPunchInUserTime()?->format('Y-m-d H:i'),
                'punchOut' => $r->getRectifiedPunchOutUserTime()?->format('Y-m-d H:i'),
            ],
            'previous' => [
                'punchIn' => $r->getPreviousPunchInUserTime()?->format('Y-m-d H:i'),
                'punchOut' => $r->getPreviousPunchOutUserTime()?->format('Y-m-d H:i'),
            ],
            'contest' => $r->getContestedAt() ? [
                'note' => $r->getContestNote(),
                'by' => $this->name($r->getContestedByEmpNumber()),
                'at' => $this->local($r->getContestedAt()),
            ] : null,
            'requestedBy' => $this->name($r->getRequestedByEmpNumber()),
            'decidedBy' => $this->name($r->getApprovedByEmpNumber()),
            'decisionNote' => $r->getDecisionNote(),
            'createdAt' => $this->local($r->getCreatedAt()),
            'decidedAt' => $r->getDecidedAt() ? $this->local($r->getDecidedAt()) : null,
        ];
    }
}
