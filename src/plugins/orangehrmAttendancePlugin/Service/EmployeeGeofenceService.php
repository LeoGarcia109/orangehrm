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

use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;

/**
 * BR (022): cercas extras por pessoa (ohrm_br_geofence_employee).
 *
 * A cerca do posto continua valendo; isto so' acrescenta lugares onde a
 * pessoa tambem pode bater (quem cobre outro posto). Cada ligar/desligar vai
 * para ohrm_br_geofence_employee_log.
 */
class EmployeeGeofenceService
{
    use EntityManagerHelperTrait;

    public const ORIGIN_HR = 'RH';
    public const ORIGIN_SOLIDES = 'SOLIDES';

    /**
     * @param int|null $empNumber so' as de uma pessoa
     * @param int[]|null $empNumbers recorte de quem o usuario enxerga
     * @return array[]
     */
    public function list(?int $empNumber, ?array $empNumbers = null): array
    {
        $where = ['e.termination_id IS NULL'];
        $params = [];
        if ($empNumber !== null) {
            $where[] = 'ge.emp_number = ?';
            $params[] = $empNumber;
        }
        if ($empNumbers !== null) {
            if (empty($empNumbers)) {
                return [];
            }
            $where[] = 'ge.emp_number IN (' . implode(',', array_map('intval', $empNumbers)) . ')';
        }
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT ge.id, ge.emp_number, ge.location_id, ge.origin, ge.created_at,
                    e.emp_firstname, e.emp_lastname, home.name AS home_unit,
                    gl.name AS location_name, gl.radius, fence_unit.name AS location_unit
               FROM ohrm_br_geofence_employee ge
               JOIN hs_hr_employee e ON e.emp_number = ge.emp_number
               JOIN ohrm_attendance_geofence_location gl ON gl.id = ge.location_id
               LEFT JOIN ohrm_subunit home ON home.id = e.work_station
               LEFT JOIN ohrm_subunit fence_unit ON fence_unit.id = gl.subunit_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY e.emp_firstname, e.emp_lastname, gl.name',
            $params
        );
        return array_map(static fn (array $r) => [
            'id' => (int)$r['id'],
            'empNumber' => (int)$r['emp_number'],
            'employeeName' => trim($r['emp_firstname'] . ' ' . $r['emp_lastname']),
            'homeUnit' => $r['home_unit'],
            'locationId' => (int)$r['location_id'],
            'locationName' => $r['location_name'],
            'locationUnit' => $r['location_unit'],
            'radius' => (int)$r['radius'],
            'origin' => $r['origin'],
            'createdAt' => substr((string)$r['created_at'], 0, 10),
        ], $rows);
    }

    /**
     * @return bool false quando a pessoa ja' tinha essa cerca
     */
    public function add(int $empNumber, int $locationId, string $origin, ?int $byEmpNumber, ?int $byUserId): bool
    {
        $conn = $this->getEntityManager()->getConnection();
        $inserted = $conn->executeStatement(
            'INSERT IGNORE INTO ohrm_br_geofence_employee (emp_number, location_id, origin, created_by_emp_number)
             VALUES (?, ?, ?, ?)',
            [$empNumber, $locationId, $origin, $byEmpNumber]
        );
        if ($inserted > 0) {
            $this->log($empNumber, $locationId, 'ADD', $origin, $byEmpNumber, $byUserId);
        }
        return $inserted > 0;
    }

    /**
     * @return array|null o vinculo removido
     */
    public function remove(int $id, ?int $byEmpNumber, ?int $byUserId): ?array
    {
        $conn = $this->getEntityManager()->getConnection();
        $row = $conn->fetchAssociative('SELECT * FROM ohrm_br_geofence_employee WHERE id = ?', [$id]);
        if (!$row) {
            return null;
        }
        $conn->executeStatement('DELETE FROM ohrm_br_geofence_employee WHERE id = ?', [$id]);
        $this->log((int)$row['emp_number'], (int)$row['location_id'], 'REMOVE', self::ORIGIN_HR, $byEmpNumber, $byUserId);
        return $row;
    }

    public function find(int $id): ?array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT * FROM ohrm_br_geofence_employee WHERE id = ?',
            [$id]
        );
        return $row ?: null;
    }

    /**
     * Todas as cercas cadastradas, com a unidade, para a tela escolher.
     *
     * @return array[]
     */
    public function allLocations(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT gl.id, gl.name, gl.radius, s.name AS unit_name
               FROM ohrm_attendance_geofence_location gl
               LEFT JOIN ohrm_subunit s ON s.id = gl.subunit_id
              WHERE gl.subunit_id IS NOT NULL
              ORDER BY gl.name'
        );
        return array_map(static fn (array $r) => [
            'id' => (int)$r['id'],
            'name' => $r['name'],
            'radius' => (int)$r['radius'],
            'unitName' => $r['unit_name'],
        ], $rows);
    }

    public function locationExists(int $locationId): bool
    {
        return (bool)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM ohrm_attendance_geofence_location WHERE id = ?',
            [$locationId]
        );
    }

    private function log(int $empNumber, int $locationId, string $action, string $origin, ?int $byEmp, ?int $byUser): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO ohrm_br_geofence_employee_log
                (emp_number, location_id, location_name, action, origin, changed_by_emp_number, changed_by_user_id)
             SELECT ?, ?, (SELECT name FROM ohrm_attendance_geofence_location WHERE id = ?), ?, ?, ?, ?',
            [$empNumber, $locationId, $locationId, $action, $origin, $byEmp, $byUser]
        );
    }
}
