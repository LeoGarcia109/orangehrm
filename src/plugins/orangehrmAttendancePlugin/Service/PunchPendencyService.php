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
use OrangeHRM\Attendance\Exception\PunchRuleException;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\AttendanceAuditLog;
use OrangeHRM\Entity\AttendanceRecord;

/**
 * BR: pendencias de ponto (ohrm_br_punch_pendency, migracao 022).
 *
 * Uma pendencia por batida (entrada ou saida). O registro de ponto carrega o
 * resumo em br_pendency_status (PunchPendencyRules::aggregate), que e' o que
 * o calculo de jornada filtra. Toda mudanca vai para a trilha
 * ohrm_attendance_audit_log.
 */
class PunchPendencyService
{
    use EntityManagerHelperTrait;

    public const PUNCH_IN = 'IN';
    public const PUNCH_OUT = 'OUT';
    public const DISPLAY_TIMEZONE = 'America/Bahia';

    /**
     * Abre a pendencia de uma batida e segura o registro.
     *
     * @param string[] $reasons
     * @param array $detail vai como JSON (distancia, cerca, sinais de GPS)
     * @return int id da pendencia
     */
    public function open(
        AttendanceRecord $record,
        string $punch,
        array $reasons,
        array $detail,
        ?float $latitude,
        ?float $longitude,
        ?float $accuracy
    ): int {
        $conn = $this->getEntityManager()->getConnection();
        $conn->executeStatement(
            'INSERT INTO ohrm_br_punch_pendency
                (attendance_record_id, employee_id, punch, reasons, detail, latitude, longitude, accuracy, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $record->getId(),
                $record->getEmployee()->getEmpNumber(),
                $punch,
                implode(',', $reasons),
                json_encode($detail, JSON_UNESCAPED_UNICODE),
                $latitude === null ? null : sprintf('%.8f', $latitude),
                $longitude === null ? null : sprintf('%.8f', $longitude),
                $accuracy === null ? null : round($accuracy, 2),
                PunchPendencyRules::STATUS_PENDING,
            ]
        );
        $id = (int)$conn->lastInsertId();

        $old = $record->getBrPendencyStatus();
        $new = $this->refreshRecordStatus($record);
        $this->audit()->logBr(
            $record,
            AttendanceAuditLog::ACTION_PENDENCY,
            'br_pendency_status',
            $old,
            $new,
            sprintf('Batida de %s para aprovacao: %s', $punch === self::PUNCH_IN ? 'entrada' : 'saida', implode(', ', $reasons))
        );

        return $id;
    }

    /**
     * Recalcula o br_pendency_status do registro a partir das pendencias.
     */
    public function refreshRecordStatus(AttendanceRecord $record): ?string
    {
        $conn = $this->getEntityManager()->getConnection();
        $statuses = $conn->fetchFirstColumn(
            'SELECT status FROM ohrm_br_punch_pendency WHERE attendance_record_id = ?',
            [$record->getId()]
        );
        $status = PunchPendencyRules::aggregate($statuses);
        // SQL direto, como o RecordSignatureService: o registro nao passa
        // pelo savePunchRecord (que reassinaria e auditaria um UPDATE).
        $conn->executeStatement(
            'UPDATE ohrm_attendance_record SET br_pendency_status = ? WHERE id = ?',
            [$status, $record->getId()]
        );
        $record->setBrPendencyStatus($status);
        return $status;
    }

    public function find(int $id): ?array
    {
        $rows = $this->select('p.id = ?', [$id]);
        return $rows[0] ?? null;
    }

    /**
     * @return array[]
     */
    public function listForEmployee(int $empNumber, int $limit = 50): array
    {
        return $this->select('p.employee_id = ?', [$empNumber], $limit);
    }

    /**
     * @param string|null $status PENDING | APPROVED | REJECTED | null (todas)
     * @param int[]|null $empNumbers recorte de quem o usuario enxerga
     * @return array[]
     */
    public function listQueue(?string $status, ?array $empNumbers, int $limit = 300): array
    {
        if ($empNumbers !== null && empty($empNumbers)) {
            return [];
        }
        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        if ($empNumbers !== null) {
            $where[] = 'p.employee_id IN (' . implode(',', array_map('intval', $empNumbers)) . ')';
        }
        return $this->select(empty($where) ? '1 = 1' : implode(' AND ', $where), $params, $limit);
    }

    /**
     * @param int[] $recordIds
     * @return array<int, array<string, array>> recordId => punch => pendencia
     */
    public function forRecords(array $recordIds): array
    {
        if (empty($recordIds)) {
            return [];
        }
        $rows = $this->select(
            'p.attendance_record_id IN (' . implode(',', array_map('intval', $recordIds)) . ')',
            [],
            1000
        );
        $map = [];
        foreach ($rows as $row) {
            $map[$row['recordId']][$row['punch']] = $row;
        }
        return $map;
    }

    /**
     * O funcionario explica a propria batida.
     */
    public function justify(array $pendency, string $code, ?string $note, int $empNumber): void
    {
        PunchPendencyRules::assertEmployeeMayJustify(
            $pendency['status'],
            $pendency['employeeId'] === $empNumber,
            $code,
            $note
        );
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE ohrm_br_punch_pendency
                SET justification = ?, justification_note = ?, justified_by_emp_number = ?, justified_at = ?
              WHERE id = ?',
            [$code, $this->clean($note), $empNumber, $this->nowUtc(), $pendency['id']]
        );
        $record = $this->record($pendency['recordId']);
        if ($record instanceof AttendanceRecord) {
            $this->audit()->logBr(
                $record,
                AttendanceAuditLog::ACTION_PENDENCY_JUSTIFY,
                $pendency['punch'],
                $pendency['justification'],
                $code,
                $this->clean($note)
            );
        }
    }

    /**
     * Gestor ou RH aprova ou recusa.
     */
    public function decide(
        array $pendency,
        string $decision,
        ?string $note,
        ?string $justification,
        ?string $justificationNote,
        ?int $deciderEmpNumber,
        ?int $deciderUserId
    ): void {
        PunchPendencyRules::assertDecidable(
            $pendency['status'],
            $decision,
            $note,
            $pendency['employeeId'],
            $deciderEmpNumber,
            $justification,
            $justificationNote
        );

        $conn = $this->getEntityManager()->getConnection();
        $sets = 'status = ?, decision_note = ?, decided_by_emp_number = ?, decided_by_user_id = ?, decided_at = ?';
        $params = [$decision, $this->clean($note), $deciderEmpNumber, $deciderUserId, $this->nowUtc()];
        if ($justification !== null && $justification !== '') {
            $sets .= ', justification = ?, justification_note = ?, justified_by_emp_number = ?, justified_at = ?';
            array_push(
                $params,
                $justification,
                $this->clean($justificationNote ?? $note),
                $deciderEmpNumber,
                $this->nowUtc()
            );
        }
        $params[] = $pendency['id'];
        // "AND status = PENDING": duas pessoas decidindo ao mesmo tempo, so' a
        // primeira grava.
        $changed = $conn->executeStatement(
            "UPDATE ohrm_br_punch_pendency SET $sets WHERE id = ? AND status = 'PENDING'",
            $params
        );
        if ($changed === 0) {
            throw PunchRuleException::pendencyAlreadyDecided('decidida agora por outra pessoa');
        }

        $record = $this->record($pendency['recordId']);
        if (!$record instanceof AttendanceRecord) {
            return;
        }
        $old = $record->getBrPendencyStatus();
        $new = $this->refreshRecordStatus($record);
        $this->audit()->logBr(
            $record,
            $decision === PunchPendencyRules::STATUS_APPROVED
                ? AttendanceAuditLog::ACTION_PENDENCY_APPROVE
                : AttendanceAuditLog::ACTION_PENDENCY_REJECT,
            'br_pendency_status',
            $old,
            $new,
            sprintf(
                '%s (%s)%s',
                $decision === PunchPendencyRules::STATUS_APPROVED ? 'Aprovada' : 'Recusada',
                $pendency['punch'] === self::PUNCH_IN ? 'entrada' : 'saida',
                trim((string)$note) === '' ? '' : ': ' . trim((string)$note)
            )
        );
    }

    /**
     * A ultima posicao conhecida da pessoa antes desta batida, para o sinal de
     * deslocamento impossivel.
     *
     * @return array|null ['latitude' => float, 'longitude' => float, 'at' => DateTime]
     */
    public function previousFix(int $empNumber): ?array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT punch_in_utc_time, punch_in_latitude, punch_in_longitude,
                    punch_out_utc_time, punch_out_latitude, punch_out_longitude
               FROM ohrm_attendance_record
              WHERE employee_id = ?
              ORDER BY punch_in_utc_time DESC, id DESC
              LIMIT 1',
            [$empNumber]
        );
        if (!$row) {
            return null;
        }
        $utc = new DateTimeZone('UTC');
        if ($row['punch_out_utc_time'] !== null && $row['punch_out_latitude'] !== null) {
            return [
                'latitude' => (float)$row['punch_out_latitude'],
                'longitude' => (float)$row['punch_out_longitude'],
                'at' => new DateTime($row['punch_out_utc_time'], $utc),
            ];
        }
        if ($row['punch_in_utc_time'] !== null && $row['punch_in_latitude'] !== null) {
            return [
                'latitude' => (float)$row['punch_in_latitude'],
                'longitude' => (float)$row['punch_in_longitude'],
                'at' => new DateTime($row['punch_in_utc_time'], $utc),
            ];
        }
        return null;
    }

    /**
     * @return array[]
     */
    private function select(string $where, array $params, int $limit = 50): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT p.*, r.punch_in_user_time, r.punch_out_user_time, r.punch_in_time_offset,
                    r.punch_out_time_offset, r.br_pendency_status AS record_status,
                    e.emp_firstname, e.emp_lastname, e.employee_id AS emp_code,
                    s.name AS subunit_name,
                    d.emp_firstname AS decider_firstname, d.emp_lastname AS decider_lastname
               FROM ohrm_br_punch_pendency p
               JOIN ohrm_attendance_record r ON r.id = p.attendance_record_id
               JOIN hs_hr_employee e ON e.emp_number = p.employee_id
               LEFT JOIN ohrm_subunit s ON s.id = e.work_station
               LEFT JOIN hs_hr_employee d ON d.emp_number = p.decided_by_emp_number
              WHERE $where
              ORDER BY (p.status = 'PENDING') DESC, p.created_at DESC, p.id DESC
              LIMIT " . max(1, (int)$limit),
            $params
        );
        return array_map([$this, 'present'], $rows);
    }

    private function present(array $row): array
    {
        $punchTime = $row['punch'] === self::PUNCH_IN ? $row['punch_in_user_time'] : $row['punch_out_user_time'];
        $detail = $row['detail'] ? json_decode($row['detail'], true) : [];
        return [
            'id' => (int)$row['id'],
            'recordId' => (int)$row['attendance_record_id'],
            'employeeId' => (int)$row['employee_id'],
            'employeeName' => trim($row['emp_firstname'] . ' ' . $row['emp_lastname']),
            'unitName' => $row['subunit_name'],
            'punch' => $row['punch'],
            'punchTime' => $punchTime === null ? null : substr($punchTime, 0, 16),
            'reasons' => $row['reasons'] === '' ? [] : explode(',', $row['reasons']),
            'detail' => is_array($detail) ? $detail : [],
            'latitude' => $row['latitude'] === null ? null : (float)$row['latitude'],
            'longitude' => $row['longitude'] === null ? null : (float)$row['longitude'],
            'accuracy' => $row['accuracy'] === null ? null : (float)$row['accuracy'],
            'justification' => $row['justification'],
            'justificationNote' => $row['justification_note'],
            'status' => $row['status'],
            'recordStatus' => $row['record_status'],
            'decisionNote' => $row['decision_note'],
            'decidedBy' => $row['decider_firstname'] === null
                ? null
                : trim($row['decider_firstname'] . ' ' . $row['decider_lastname']),
            'decidedAt' => $this->local($row['decided_at']),
            'createdAt' => $this->local($row['created_at']),
        ];
    }

    private function record(int $id): ?AttendanceRecord
    {
        return $this->getEntityManager()->find(AttendanceRecord::class, $id);
    }

    private function audit(): AttendanceAuditService
    {
        return new AttendanceAuditService($this->getEntityManager());
    }

    private function clean(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);
        return $text === '' ? null : $text;
    }

    /**
     * Datas da pendencia sao gravadas em UTC; a tela mostra no fuso dos postos.
     */
    private function local(?string $utc): ?string
    {
        if ($utc === null) {
            return null;
        }
        return (new DateTime($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(self::DISPLAY_TIMEZONE))
            ->format('Y-m-d H:i');
    }

    private function nowUtc(): string
    {
        return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
