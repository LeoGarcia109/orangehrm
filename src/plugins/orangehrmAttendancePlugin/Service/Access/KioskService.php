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

namespace OrangeHRM\Attendance\Service\Access;

use DateTime;
use DateTimeZone;
use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Service\AttendanceAuditService;
use OrangeHRM\Attendance\Service\Assessment\AssessmentToken;
use OrangeHRM\Attendance\Service\AttendanceService;
use OrangeHRM\Attendance\Service\GeofenceService;
use OrangeHRM\Attendance\Service\PunchPendencyRules;
use OrangeHRM\Attendance\Service\PunchPendencyService;
use OrangeHRM\Attendance\Service\PunchPhotoRules;
use OrangeHRM\Attendance\Service\PunchPhotoService;
use OrangeHRM\Attendance\Service\PunchRuleSettings;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\AttendanceAuditLog;
use OrangeHRM\Entity\AttendanceRecord;
use OrangeHRM\Entity\Employee;
use OrangeHRM\Entity\Subunit;

/**
 * BR (026): o computador do posto (quiosque).
 *
 * O RH ou o Admin registra o aparelho uma vez; o aparelho guarda um token no
 * navegador e o banco guarda so' o hash. O aparelho conta como dentro da
 * cerca do posto: a batida passa pela regra da cerca com as coordenadas da
 * cerca do posto. Quem bate e' a pessoa, com CPF + PIN + foto; ninguem fica
 * logado. A hora e' a do servidor.
 */
class KioskService
{
    use EntityManagerHelperTrait;

    public const TIMEZONE = 'America/Bahia';
    public const OFFSET = -3.0;

    // ------------------------------------------------------------------
    // Aparelhos
    // ------------------------------------------------------------------

    public function registerDevice(int $subunitId, string $name, ?int $byEmp): array
    {
        $subunit = $this->getEntityManager()->find(Subunit::class, $subunitId);
        if (!$subunit instanceof Subunit) {
            throw new AccessRuleException('Posto nao encontrado.');
        }
        $token = AssessmentToken::generate();
        $conn = $this->getEntityManager()->getConnection();
        $conn->insert('ohrm_br_kiosk_device', [
            'subunit_id' => $subunitId,
            'name' => mb_substr(trim($name) === '' ? 'Computador do posto' : trim($name), 0, 100),
            'token_hash' => AssessmentToken::hash($token),
            'created_by_emp_number' => $byEmp,
            'created_at' => $this->nowUtc()->format('Y-m-d H:i:s'),
        ]);
        $id = (int)$conn->lastInsertId();
        return ['id' => $id, 'token' => $token, 'unit' => $subunit->getName()];
    }

    public function listDevices(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT d.id, d.name, d.subunit_id, s.name AS unit, d.created_at, d.last_seen_at, d.revoked_at,
                    TRIM(CONCAT_WS(" ", e.emp_firstname, e.emp_lastname)) AS created_by
               FROM ohrm_br_kiosk_device d
               LEFT JOIN ohrm_subunit s ON s.id = d.subunit_id
               LEFT JOIN hs_hr_employee e ON e.emp_number = d.created_by_emp_number
              ORDER BY d.revoked_at IS NOT NULL, s.name, d.id'
        );
        return array_map(fn ($r) => [
            'id' => (int)$r['id'],
            'name' => $r['name'],
            'subunitId' => (int)$r['subunit_id'],
            'unit' => $r['unit'],
            'createdBy' => $r['created_by'],
            'createdAt' => $this->local($r['created_at']),
            'lastSeenAt' => $this->local($r['last_seen_at']),
            'revokedAt' => $this->local($r['revoked_at']),
        ], $rows);
    }

    public function revokeDevice(int $id, ?int $byEmp): bool
    {
        return $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE ohrm_br_kiosk_device SET revoked_at = ?, revoked_by_emp_number = ? WHERE id = ? AND revoked_at IS NULL',
            [$this->nowUtc()->format('Y-m-d H:i:s'), $byEmp, $id]
        ) > 0;
    }

    public function findDevice(?string $token): ?array
    {
        if ($token === null || !AssessmentToken::looksValid($token)) {
            return null;
        }
        $conn = $this->getEntityManager()->getConnection();
        $row = $conn->fetchAssociative(
            'SELECT d.*, s.name AS unit FROM ohrm_br_kiosk_device d LEFT JOIN ohrm_subunit s ON s.id = d.subunit_id
              WHERE d.token_hash = ? AND d.revoked_at IS NULL',
            [AssessmentToken::hash($token)]
        );
        if (!$row) {
            return null;
        }
        $conn->executeStatement(
            'UPDATE ohrm_br_kiosk_device SET last_seen_at = ? WHERE id = ?',
            [$this->nowUtc()->format('Y-m-d H:i:s'), $row['id']]
        );
        return $row;
    }

    // ------------------------------------------------------------------
    // Pessoa
    // ------------------------------------------------------------------

    /**
     * CPF + PIN. CPF que nao existe responde igual a PIN errado (sem contar
     * erro em ninguem), para o quiosque nao servir de consulta de CPF.
     */
    public function identify(array $device, ?string $cpf, ?string $pin): Employee
    {
        $digits = AccessRules::digits($cpf);
        $empNumber = strlen($digits) === 11 ? $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT emp_number FROM hs_hr_employee
              WHERE emp_ssn_num = ? AND termination_id IS NULL AND purged_at IS NULL LIMIT 1',
            [$digits]
        ) : false;
        if (!$empNumber) {
            throw new AccessRuleException('CPF ou PIN errado.');
        }
        (new PunchPinService())->verify((int)$empNumber, $pin, 'QUIOSQUE ' . $device['unit'] . ' #' . $device['id']);
        return $this->getEntityManager()->find(Employee::class, (int)$empNumber);
    }

    /**
     * A batida no quiosque: entrada se nao ha' batida aberta, saida se ha'.
     */
    public function punch(array $device, Employee $employee, ?string $photoData): array
    {
        $settings = new PunchRuleSettings();
        $hasPhoto = $photoData !== null && trim($photoData) !== '';
        PunchPhotoRules::assertPresence($settings->photoMode(), true, $hasPhoto);
        $photo = PunchPhotoRules::shouldStore($settings->photoMode(), true, $hasPhoto)
            ? PunchPhotoRules::decode($photoData, $settings->photoMaxBytes())
            : null;

        [$lat, $lng, $fenceName] = $this->deviceFence((int)$device['subunit_id']);
        $geofence = $lat === null
            ? ['valid' => false, 'reason' => 'geofence_not_configured', 'nearestDistance' => null, 'nearestName' => null, 'required' => true]
            : (new GeofenceService())->validateForEmployee($employee, $lat, $lng);
        $outcome = PunchPendencyRules::outcome($settings->outsideMode(), $geofence, [], false);
        if ($outcome['action'] === PunchPendencyRules::ACTION_REFUSE) {
            throw new AccessRuleException('Este computador e de outro posto e a regra recusa batida fora da cerca. Fale com o RH.');
        }

        $dao = (new AttendanceService())->getAttendanceDao();
        $empNumber = $employee->getEmpNumber();
        $zone = new DateTimeZone(self::TIMEZONE);
        $userTime = new DateTime('now', $zone);
        $userTime->setTime((int)$userTime->format('H'), (int)$userTime->format('i'));
        $utc = (clone $userTime)->setTimezone(new DateTimeZone('UTC'));
        $em = $this->getEntityManager();

        $em->getConnection()->beginTransaction();
        try {
            $open = $dao->getLastPunchRecordByEmployeeNumberAndActionableList($empNumber, [AttendanceRecord::STATE_PUNCHED_IN]);
            if ($open instanceof AttendanceRecord) {
                $punch = PunchPendencyService::PUNCH_OUT;
                if (!$dao->checkForPunchOutOverLappingRecords($utc, $empNumber)) {
                    throw AttendanceServiceException::punchOutOverlapFound();
                }
                $record = $open;
                $record->setState(AttendanceRecord::STATE_PUNCHED_OUT);
                $record->setPunchOutUtcTime($utc);
                $record->setPunchOutUserTime($userTime);
                $record->setPunchOutTimeOffset((string)(int)self::OFFSET);
                $record->setPunchOutTimezoneName(self::TIMEZONE);
                $record->setPunchOutLatitude($lat);
                $record->setPunchOutLongitude($lng);
            } else {
                $punch = PunchPendencyService::PUNCH_IN;
                if ($dao->checkForPunchInOverLappingRecordsForUpdate($utc, $empNumber)) {
                    throw AttendanceServiceException::punchInOverlapFound();
                }
                $record = new AttendanceRecord();
                $record->setEmployee($employee);
                $record->setState(AttendanceRecord::STATE_PUNCHED_IN);
                $record->setPunchInUtcTime($utc);
                $record->setPunchInUserTime($userTime);
                $record->setPunchInTimeOffset((string)(int)self::OFFSET);
                $record->setPunchInTimezoneName(self::TIMEZONE);
                $record->setPunchInLatitude($lat);
                $record->setPunchInLongitude($lng);
            }
            $record = $dao->savePunchRecord($record);
            (new AttendanceAuditService($em))->logBr(
                $record,
                AttendanceAuditLog::ACTION_KIOSK,
                null,
                null,
                json_encode(['aparelho' => (int)$device['id'], 'posto' => $device['unit'], 'batida' => $punch]),
                sprintf('Computador do posto %s (%s)', $device['unit'], $device['name'])
            );
            if ($photo !== null) {
                (new PunchPhotoService())->store($record, $punch, $photo);
            }
            $pendency = null;
            if ($outcome['action'] === PunchPendencyRules::ACTION_PENDING) {
                (new PunchPendencyService())->open(
                    $record,
                    $punch,
                    $outcome['reasons'],
                    array_filter([
                        'quiosque' => $device['unit'],
                        'cercaMaisProxima' => $geofence['nearestName'] ?? $fenceName,
                        'distanciaMetros' => isset($geofence['nearestDistance']) ? (int)round($geofence['nearestDistance']) : null,
                    ], static fn ($v) => $v !== null),
                    $lat === null ? null : (float)$lat,
                    $lng === null ? null : (float)$lng,
                    null
                );
                $pendency = $outcome['reasons'];
            }
            $em->getConnection()->commit();
        } catch (\Throwable $e) {
            $em->getConnection()->rollBack();
            throw $e;
        }

        return [
            'firstName' => $employee->getFirstName(),
            'punch' => $punch,
            'time' => $userTime->format('H:i'),
            'date' => $userTime->format('d/m/Y'),
            'pendency' => $pendency,
        ];
    }

    /**
     * Ultimas batidas da pessoa (para escolher qual corrigir no quiosque).
     */
    public function recentRecords(Employee $employee, int $limit = 10): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT id, punch_in_user_time, punch_out_user_time FROM ohrm_attendance_record
              WHERE employee_id = ? ORDER BY punch_in_utc_time DESC LIMIT ' . max(1, $limit),
            [$employee->getEmpNumber()]
        );
        return array_map(static fn ($r) => [
            'id' => (int)$r['id'],
            'punchIn' => $r['punch_in_user_time'] ? substr($r['punch_in_user_time'], 0, 16) : null,
            'punchOut' => $r['punch_out_user_time'] ? substr($r['punch_out_user_time'], 0, 16) : null,
        ], $rows);
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string} lat, lng, nome da cerca do posto
     */
    private function deviceFence(int $subunitId): array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT latitude, longitude, name FROM ohrm_attendance_geofence_location WHERE subunit_id = ? ORDER BY id LIMIT 1',
            [$subunitId]
        );
        return $row ? [(string)$row['latitude'], (string)$row['longitude'], $row['name']] : [null, null, null];
    }

    private function nowUtc(): DateTime
    {
        return new DateTime('now', new DateTimeZone('UTC'));
    }

    private function local(?string $utc): ?string
    {
        if (!$utc) {
            return null;
        }
        return (new DateTime($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(self::TIMEZONE))->format('d/m/Y H:i');
    }
}
