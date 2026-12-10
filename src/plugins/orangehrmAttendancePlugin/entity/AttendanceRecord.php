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

namespace OrangeHRM\Entity;

use DateTime;
use Doctrine\ORM\Mapping as ORM;
use OrangeHRM\Entity\Decorator\AttendanceRecordDecorator;
use OrangeHRM\Entity\Decorator\DecoratorTrait;

/**
 * @method AttendanceRecordDecorator getDecorator()
 *
 * @ORM\Table(name="ohrm_attendance_record")
 * @ORM\Entity
 *
 */
class AttendanceRecord
{
    use DecoratorTrait;

    public const STATE_PUNCHED_IN = "PUNCHED IN";
    public const STATE_PUNCHED_OUT = "PUNCHED OUT";
    public const STATE_CREATED = "CREATED";
    public const STATE_INITIAL = "INITIAL";
    public const STATE_NA = "NA";

    /**
     * @var int
     *
     * @ORM\Column(name="id", type="integer", length=20)
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="AUTO")
     *
     */
    private int $id;

    /**
     * @var Employee
     *
     * @ORM\ManyToOne(targetEntity="OrangeHRM\Entity\Employee", inversedBy="attendanceRecords", cascade={"persist", "remove"})
     * @ORM\JoinColumn(name="employee_id", referencedColumnName="emp_number", nullable=false)
     */
    private Employee $employee;

    /**
     * @var DateTime
     *
     * @ORM\Column(name="punch_in_utc_time", type="datetime")
     */
    private DateTime $punchInUtcTime;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_in_note", type="string", length=255, nullable=true)
     */
    private ?string $punchInNote = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_in_time_offset", type="string", length=255, nullable=true)
     */
    private ?string $punchInTimeOffset;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_in_timezone_name", type="string", length=100, nullable=true)
     */
    private ?string $punchInTimezoneName;

    /**
     * @var DateTime
     *
     * @ORM\Column(name="punch_in_user_time", type="datetime")
     */
    private DateTime $punchInUserTime;

    /**
     * @var DateTime|null
     *
     * @ORM\Column(name="punch_out_utc_time", type="datetime", nullable=true)
     */
    private ?DateTime $punchOutUtcTime = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_out_note", type="string", length=255, nullable=true)
     */
    private ?string $punchOutNote = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_out_time_offset", type="string", length=255, nullable=true)
     */
    private ?string $punchOutTimeOffset = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_out_timezone_name", type="string", length=100, nullable=true)
     */
    private ?string $punchOutTimezoneName = null;

    /**
     * @var DateTime|null
     *
     * @ORM\Column(name="punch_out_user_time", type="datetime", nullable=true)
     */
    private ?DateTime $punchOutUserTime = null;

    /**
     * @var string
     *
     * @ORM\Column(name="state", type="string", length=255, nullable=false)
     */
    private string $state;

    /**
     * @var int|null
     *
     * @ORM\Column(name="nsr", type="bigint", nullable=true, options={"unsigned"=true})
     */
    private ?int $nsr = null;

    /**
     * @var bool
     *
     * @ORM\Column(name="is_rectified", type="boolean", nullable=false, options={"default"=0})
     */
    private bool $isRectified = false;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_in_latitude", type="decimal", precision=10, scale=8, nullable=true)
     */
    private ?string $punchInLatitude = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_in_longitude", type="decimal", precision=11, scale=8, nullable=true)
     */
    private ?string $punchInLongitude = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_out_latitude", type="decimal", precision=10, scale=8, nullable=true)
     */
    private ?string $punchOutLatitude = null;

    /**
     * @var string|null
     *
     * @ORM\Column(name="punch_out_longitude", type="decimal", precision=11, scale=8, nullable=true)
     */
    private ?string $punchOutLongitude = null;

    /**
     * BR (migracao 022): NULL = batida normal; PENDING / APPROVED / REJECTED
     * quando alguma batida do registro foi para aprovacao. O calculo de
     * jornada so' conta NULL ou APPROVED (countsForCalculation()).
     *
     * @var string|null
     *
     * @ORM\Column(name="br_pendency_status", type="string", length=10, nullable=true)
     */
    private ?string $brPendencyStatus = null;

    /**
     * @return int
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @param  int  $id
     */
    public function setId(int $id): void
    {
        $this->id = $id;
    }

    /**
     * @return Employee
     */
    public function getEmployee(): Employee
    {
        return $this->employee;
    }

    /**
     * @param  Employee  $employee
     */
    public function setEmployee(Employee $employee): void
    {
        $this->employee = $employee;
    }

    /**
     * @return DateTime|null
     */
    public function getPunchInUtcTime(): ?DateTime
    {
        return $this->punchInUtcTime;
    }

    /**
     * @param  DateTime|null  $punchInUtcTime
     */
    public function setPunchInUtcTime(?DateTime $punchInUtcTime): void
    {
        $this->punchInUtcTime = $punchInUtcTime;
    }

    /**
     * @return string|null
     */
    public function getPunchInNote(): ?string
    {
        return $this->punchInNote;
    }

    /**
     * @param  string|null  $punchInNote
     */
    public function setPunchInNote(?string $punchInNote): void
    {
        $this->punchInNote = $punchInNote;
    }

    /**
     * @return string|null
     */
    public function getPunchInTimeOffset(): ?string
    {
        return $this->punchInTimeOffset;
    }

    /**
     * @param  string|null  $punchInTimeOffset
     */
    public function setPunchInTimeOffset(?string $punchInTimeOffset): void
    {
        $this->punchInTimeOffset = $punchInTimeOffset;
    }

    /**
     * @return DateTime|null
     */
    public function getPunchInUserTime(): ?DateTime
    {
        return $this->punchInUserTime;
    }

    /**
     * @param  DateTime|null  $punchInUserTime
     */
    public function setPunchInUserTime(?DateTime $punchInUserTime): void
    {
        $this->punchInUserTime = $punchInUserTime;
    }

    /**
     * @return DateTime|null
     */
    public function getPunchOutUtcTime(): ?DateTime
    {
        return $this->punchOutUtcTime;
    }

    /**
     * @param  DateTime|null  $punchOutUtcTime
     */
    public function setPunchOutUtcTime(?DateTime $punchOutUtcTime): void
    {
        $this->punchOutUtcTime = $punchOutUtcTime;
    }

    /**
     * @return string|null
     */
    public function getPunchOutNote(): ?string
    {
        return $this->punchOutNote;
    }

    /**
     * @param  string|null  $punchOutNote
     */
    public function setPunchOutNote(?string $punchOutNote): void
    {
        $this->punchOutNote = $punchOutNote;
    }

    /**
     * @return string|null
     */
    public function getPunchOutTimeOffset(): ?string
    {
        return $this->punchOutTimeOffset;
    }

    /**
     * @param  string|null  $punchOutTimeOffset
     */
    public function setPunchOutTimeOffset(?string $punchOutTimeOffset): void
    {
        $this->punchOutTimeOffset = $punchOutTimeOffset;
    }

    /**
     * @return DateTime|null
     */
    public function getPunchOutUserTime(): ?DateTime
    {
        return $this->punchOutUserTime;
    }

    /**
     * @param  DateTime|null  $punchOutUserTime
     */
    public function setPunchOutUserTime(?DateTime $punchOutUserTime): void
    {
        $this->punchOutUserTime = $punchOutUserTime;
    }

    /**
     * @return string
     */
    public function getState(): string
    {
        return $this->state;
    }

    /**
     * @param  string  $state
     */
    public function setState(string $state): void
    {
        $this->state = $state;
    }

    /**
     * @return string|null
     */
    public function getPunchInTimezoneName(): ?string
    {
        return $this->punchInTimezoneName;
    }

    /**
     * @param string|null $punchInTimezoneName
     */
    public function setPunchInTimezoneName(?string $punchInTimezoneName): void
    {
        $this->punchInTimezoneName = $punchInTimezoneName;
    }

    /**
     * @return string|null
     */
    public function getPunchOutTimezoneName(): ?string
    {
        return $this->punchOutTimezoneName;
    }

    /**
     * @param string|null $punchOutTimezoneName
     */
    public function setPunchOutTimezoneName(?string $punchOutTimezoneName): void
    {
        $this->punchOutTimezoneName = $punchOutTimezoneName;
    }

    /**
     * @return int|null
     */
    public function getNsr(): ?int
    {
        return $this->nsr;
    }

    /**
     * @param int|null $nsr
     */
    public function setNsr(?int $nsr): void
    {
        $this->nsr = $nsr;
    }

    /**
     * @return bool
     */
    public function isRectified(): bool
    {
        return $this->isRectified;
    }

    /**
     * @param bool $isRectified
     */
    public function setIsRectified(bool $isRectified): void
    {
        $this->isRectified = $isRectified;
    }

    /**
     * @return string|null
     */
    public function getPunchInLatitude(): ?string
    {
        return $this->punchInLatitude;
    }

    /**
     * @param string|null $punchInLatitude
     */
    public function setPunchInLatitude(?string $punchInLatitude): void
    {
        $this->punchInLatitude = $punchInLatitude;
    }

    /**
     * @return string|null
     */
    public function getPunchInLongitude(): ?string
    {
        return $this->punchInLongitude;
    }

    /**
     * @param string|null $punchInLongitude
     */
    public function setPunchInLongitude(?string $punchInLongitude): void
    {
        $this->punchInLongitude = $punchInLongitude;
    }

    /**
     * @return string|null
     */
    public function getPunchOutLatitude(): ?string
    {
        return $this->punchOutLatitude;
    }

    /**
     * @param string|null $punchOutLatitude
     */
    public function setPunchOutLatitude(?string $punchOutLatitude): void
    {
        $this->punchOutLatitude = $punchOutLatitude;
    }

    /**
     * @return string|null
     */
    public function getPunchOutLongitude(): ?string
    {
        return $this->punchOutLongitude;
    }

    /**
     * @param string|null $punchOutLongitude
     */
    public function setPunchOutLongitude(?string $punchOutLongitude): void
    {
        $this->punchOutLongitude = $punchOutLongitude;
    }

    /**
     * @return string|null
     */
    public function getBrPendencyStatus(): ?string
    {
        return $this->brPendencyStatus;
    }

    /**
     * @param string|null $brPendencyStatus
     */
    public function setBrPendencyStatus(?string $brPendencyStatus): void
    {
        $this->brPendencyStatus = $brPendencyStatus;
    }

    /**
     * BR: se o registro entra no calculo de jornada / banco de horas.
     * Pendente ou recusado fica de fora ate' o gestor ou o RH aprovar.
     *
     * @return bool
     */
    public function countsForCalculation(): bool
    {
        return $this->brPendencyStatus === null || $this->brPendencyStatus === 'APPROVED';
    }
}
