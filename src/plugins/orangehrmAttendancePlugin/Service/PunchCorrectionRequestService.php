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

namespace OrangeHRM\Attendance\Service;

use DateTime;
use DateTimeZone;
use OrangeHRM\Attendance\Exception\PunchOwnershipException;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\AttendanceAuditLog;
use OrangeHRM\Entity\AttendanceRecord;
use OrangeHRM\Entity\AttendanceRetification;
use OrangeHRM\Entity\Employee;

/**
 * BR (023/029): o funcionario corrige o proprio ponto.
 *
 * Desde a 029 (Leandro, 11/12/2026) a correcao ENTRA NA HORA, como na
 * Solides: a batida fica marcada como incluida/alterada pelo funcionario,
 * com a justificativa. O RH/Admin ve tudo no historico e pode CONTESTAR
 * (marca "em desacordo" com motivo e avisa o funcionario); quem contesta nao
 * muda nem apaga a batida -- o funcionario corrige de novo.
 *
 * Usado pela API do app e pelo computador do posto.
 */
class PunchCorrectionRequestService
{
    use EntityManagerHelperTrait;

    /**
     * @throws PunchOwnershipException
     */
    public function request(
        int $requesterEmp,
        ?AttendanceRecord $record,
        ?DateTime $in,
        ?DateTime $out,
        string $reason,
        float $offset,
        string $tzName,
        ?string $sourceNote = null
    ): AttendanceRetification {
        $owner = $record ? $record->getEmployee()->getEmpNumber() : $requesterEmp;
        PunchOwnershipRules::assertMayRequest($requesterEmp, $owner);
        $settings = new PunchRuleSettings();
        $now = new DateTime('now', self::zone($offset));
        PunchOwnershipRules::assertRequestedTimes($in, $out, $now, $record !== null, $settings->correctionMaxDays());
        PunchOwnershipRules::assertMonthlyLimit($this->countThisMonth($owner, $now), $settings->correctionMaxPerMonth());

        $em = $this->getEntityManager();
        $reason = mb_substr(trim($reason), 0, 500);
        $r = new AttendanceRetification();
        $r->setEmployee($em->find(Employee::class, $owner));
        $r->setReason($reason);
        $r->setRequestedByEmpNumber($requesterEmp);
        $r->setKind($record ? AttendanceRetification::KIND_FIX : AttendanceRetification::KIND_ADD);
        if ($record) {
            $r->setOriginalRecord($record);
            $r->setPreviousPunchInUserTime($record->getPunchInUserTime() ? clone $record->getPunchInUserTime() : null);
            $r->setPreviousPunchOutUserTime($record->getPunchOutUserTime() ? clone $record->getPunchOutUserTime() : null);
        }
        $off = (string)($offset == (int)$offset ? (int)$offset : $offset);
        if ($in !== null) {
            $r->setRectifiedPunchInUserTime($in);
            $r->setRectifiedPunchInUtcTime((clone $in)->setTimezone(new DateTimeZone('UTC')));
            $r->setRectifiedPunchInTimeOffset($off);
            $r->setRectifiedPunchInTimezoneName($tzName);
        }
        if ($out !== null) {
            $r->setRectifiedPunchOutUserTime($out);
            $r->setRectifiedPunchOutUtcTime((clone $out)->setTimezone(new DateTimeZone('UTC')));
            $r->setRectifiedPunchOutTimeOffset($off);
            $r->setRectifiedPunchOutTimezoneName($tzName);
        }

        $conn = $em->getConnection();
        $conn->beginTransaction();
        try {
            $em->persist($r);
            $em->flush();
            $saved = $this->apply($r, $reason);
            $r->approve($requesterEmp);
            $em->persist($r);
            $em->flush();
            (new AttendanceAuditService($em))->logBr(
                $saved,
                AttendanceAuditLog::ACTION_RECTIFY,
                null,
                json_encode([
                    'entrada' => $r->getPreviousPunchInUserTime()?->format('Y-m-d H:i'),
                    'saida' => $r->getPreviousPunchOutUserTime()?->format('Y-m-d H:i'),
                ]),
                json_encode([
                    'entrada' => $in?->format('Y-m-d H:i'),
                    'saida' => $out?->format('Y-m-d H:i'),
                ]),
                sprintf(
                    'Correcao %d feita pelo funcionario%s: %s',
                    $r->getId(),
                    $sourceNote ? ' (' . $sourceNote . ')' : '',
                    $reason
                )
            );
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
        (new PunchCorrectionNotifier())->notifyNewRequest($r);
        return $r;
    }

    /**
     * RH/Admin contesta: "em desacordo" com motivo. Nao muda a batida.
     *
     * @throws PunchOwnershipException
     */
    public function contest(AttendanceRetification $r, string $roleName, int $byEmp, ?string $note): void
    {
        PunchOwnershipRules::assertMayDecide($roleName, $byEmp, $r->getEmployee()->getEmpNumber());
        PunchOwnershipRules::assertRejectNote($note);
        if ($r->getContestedAt() !== null) {
            throw PunchOwnershipException::alreadyDecided('em desacordo');
        }
        $r->contest($byEmp, mb_substr(trim((string)$note), 0, 255));
        $em = $this->getEntityManager();
        $em->persist($r);
        $em->flush();
        if ($r->getOriginalRecord() !== null) {
            (new AttendanceAuditService($em))->logBr(
                $r->getOriginalRecord(),
                AttendanceAuditLog::ACTION_RECTIFY_CONTEST,
                null,
                null,
                null,
                sprintf('Correcao %d contestada (em desacordo): %s', $r->getId(), $r->getContestNote())
            );
        }
        (new PunchCorrectionNotifier())->notifyContest($r);
    }

    /**
     * Correcoes da pessoa no mes do pedido (mes civil).
     */
    public function countThisMonth(int $empNumber, DateTime $now): int
    {
        $from = (clone $now)->modify('first day of this month')->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'));
        return (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM ohrm_attendance_retification WHERE employee_id = ? AND created_at >= ?',
            [$empNumber, $from->format('Y-m-d H:i:s')]
        );
    }

    /**
     * Aplica: corrigir troca so' os horarios pedidos; incluir cria a batida.
     * Pelo savePunchRecord (NSR, trilha UPDATE/CREATE, assinatura).
     */
    private function apply(AttendanceRetification $r, string $reason): AttendanceRecord
    {
        $dao = (new AttendanceService())->getAttendanceDao();
        $record = $r->getOriginalRecord();
        $empNumber = $r->getEmployee()->getEmpNumber();
        $isNew = $record === null;
        $mark = static fn (string $what, ?string $old) => mb_substr(
            sprintf('%s pelo funcionario (correcao %d): %s', $what, $r->getId(), $reason)
                . ($old !== null && $old !== '' ? ' | antes: ' . $old : ''),
            0,
            255
        );
        if ($isNew) {
            $record = new AttendanceRecord();
            $record->setEmployee($r->getEmployee());
        }

        $in = $r->getRectifiedPunchInUtcTime() ?? $record->getPunchInUtcTime();
        $out = $r->getRectifiedPunchOutUtcTime() ?? $record->getPunchOutUtcTime();
        if ($in === null) {
            throw PunchOwnershipException::missingPunchNeedsIn();
        }
        if ($out !== null && $out <= $in) {
            throw PunchOwnershipException::outBeforeIn();
        }
        if ($this->overlaps($empNumber, $in, $out, $isNew ? null : $record->getId())) {
            throw PunchOwnershipException::overlaps();
        }

        if ($r->getRectifiedPunchInUtcTime() !== null) {
            $record->setPunchInUtcTime($r->getRectifiedPunchInUtcTime());
            $record->setPunchInUserTime($r->getRectifiedPunchInUserTime());
            $record->setPunchInTimeOffset($r->getRectifiedPunchInTimeOffset());
            $record->setPunchInTimezoneName($r->getRectifiedPunchInTimezoneName());
            $record->setPunchInNote($mark($isNew ? 'Incluida' : 'Alterada', $isNew ? null : $record->getPunchInNote()));
        }
        if ($r->getRectifiedPunchOutUtcTime() !== null) {
            $record->setPunchOutUtcTime($r->getRectifiedPunchOutUtcTime());
            $record->setPunchOutUserTime($r->getRectifiedPunchOutUserTime());
            $record->setPunchOutTimeOffset($r->getRectifiedPunchOutTimeOffset());
            $record->setPunchOutTimezoneName($r->getRectifiedPunchOutTimezoneName());
            $record->setPunchOutNote($mark($isNew ? 'Incluida' : 'Alterada', $isNew ? null : $record->getPunchOutNote()));
        }
        $record->setState(
            $record->getPunchOutUtcTime() !== null ? AttendanceRecord::STATE_PUNCHED_OUT : AttendanceRecord::STATE_PUNCHED_IN
        );
        $record->setIsRectified(true);
        $record = $dao->savePunchRecord($record);
        if ($isNew) {
            $r->setOriginalRecord($record);
        }
        return $record;
    }

    private function overlaps(int $empNumber, DateTime $in, ?DateTime $out, ?int $exceptId): bool
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(AttendanceRecord::class, 'a')
            ->andWhere('a.employee = :emp')
            ->andWhere('(a.punchOutUtcTime IS NULL OR a.punchOutUtcTime > :in)')
            ->setParameter('emp', $empNumber)
            ->setParameter('in', $in);
        if ($out !== null) {
            $qb->andWhere('a.punchInUtcTime < :out')->setParameter('out', $out);
        }
        if ($exceptId !== null) {
            $qb->andWhere('a.id <> :except')->setParameter('except', $exceptId);
        }
        return (int)$qb->getQuery()->getSingleScalarResult() > 0;
    }

    public static function zone(float $offset): DateTimeZone
    {
        $sign = $offset < 0 ? '-' : '+';
        $abs = abs($offset);
        return new DateTimeZone(sprintf('%s%02d:%02d', $sign, (int)floor($abs), (int)round(($abs - floor($abs)) * 60)));
    }
}
