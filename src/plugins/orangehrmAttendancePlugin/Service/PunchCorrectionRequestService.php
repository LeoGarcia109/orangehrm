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
 * BR (023/026): o funcionario pede a correcao do proprio ponto. Usado pela
 * API do app (AttendanceRetificationAPI) e pelo computador do posto (quiosque,
 * depois de conferir CPF + PIN).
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
        PunchOwnershipRules::assertRequestedTimes(
            $in,
            $out,
            new DateTime('now', self::zone($offset)),
            $record !== null,
            (new PunchRuleSettings())->correctionMaxDays()
        );
        if ($record !== null && $this->hasPendingFor($record)) {
            throw PunchOwnershipException::alreadyPending();
        }

        $em = $this->getEntityManager();
        $r = new AttendanceRetification();
        $r->setEmployee($em->find(Employee::class, $owner));
        $r->setReason(mb_substr(trim($reason), 0, 500));
        $r->setRequestedByEmpNumber($requesterEmp);
        $r->setKind($record ? AttendanceRetification::KIND_FIX : AttendanceRetification::KIND_ADD);
        if ($record) {
            $r->setOriginalRecord($record);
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
        $em->persist($r);
        if ($record) {
            $record->setIsRectified(true);
            $em->persist($record);
        }
        $em->flush();

        if ($record) {
            (new AttendanceAuditService($em))->logBr(
                $record,
                AttendanceAuditLog::ACTION_RECTIFY,
                null,
                null,
                json_encode([
                    'entrada' => $in?->format('Y-m-d H:i'),
                    'saida' => $out?->format('Y-m-d H:i'),
                ]),
                sprintf('Pedido de correcao %d do funcionario%s: %s', $r->getId(), $sourceNote ? ' (' . $sourceNote . ')' : '', $reason)
            );
        }
        (new PunchCorrectionNotifier())->notifyNewRequest($r);
        return $r;
    }

    public function hasPendingFor(AttendanceRecord $record): bool
    {
        return (int)$this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(AttendanceRetification::class, 'r')
            ->andWhere('r.originalRecord = :rec')
            ->andWhere('r.status = :pending')
            ->setParameter('rec', $record->getId())
            ->setParameter('pending', AttendanceRetification::STATUS_PENDING)
            ->getQuery()->getSingleScalarResult() > 0;
    }

    public static function zone(float $offset): DateTimeZone
    {
        $sign = $offset < 0 ? '-' : '+';
        $abs = abs($offset);
        return new DateTimeZone(sprintf('%s%02d:%02d', $sign, (int)floor($abs), (int)round(($abs - floor($abs)) * 60)));
    }
}
