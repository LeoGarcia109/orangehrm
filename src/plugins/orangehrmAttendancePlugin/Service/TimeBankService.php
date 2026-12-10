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
use Doctrine\ORM\EntityManagerInterface;
use OrangeHRM\Attendance\Service\Escala\ApuracaoDia;
use OrangeHRM\Attendance\Service\Escala\ApuracaoService;
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;
use OrangeHRM\Entity\AttendanceRecord;

/**
 * Manages the Brazilian "banco de horas" (time bank) per CLT art. 59.
 * Tracks positive/negative balance per employee per period, and provides
 * period closure and compensation workflows.
 */
class TimeBankService
{
    private EntityManagerInterface $em;
    private BrazilianWorkTimeCalculator $calculator;

    public function __construct(EntityManagerInterface $em, ?BrazilianWorkTimeCalculator $calculator = null)
    {
        $this->em = $em;
        $this->calculator = $calculator ?? new BrazilianWorkTimeCalculator();
    }

    /**
     * Calculate and persist the time bank balance for an employee in a period.
     *
     * BR (migracao 021): quem tem escala cadastrada e' apurado pela escala e
     * pela regra de ponto (previsto de cada dia, tolerancia, noturna ficta,
     * faltas no banco) - o mesmo calculo da Solides. Quem ainda nao tem escala
     * cai no calculo antigo (dias uteis x 8h).
     *
     * @param int $employeeNumber
     * @param DateTime $periodStart
     * @param DateTime $periodEnd
     * @param int|null $businessDays Number of expected work days in the period (so' no calculo antigo)
     * @return array The computed time bank entry
     */
    public function calculatePeriod(
        int $employeeNumber,
        DateTime $periodStart,
        DateTime $periodEnd,
        ?int $businessDays = null
    ): array {
        $apuracao = new ApuracaoService(new EscalaRepositorio($this->em->getConnection()));
        if ($apuracao->temEscala($employeeNumber)) {
            return $this->calculatePeriodBySchedule($apuracao, $employeeNumber, $periodStart, $periodEnd);
        }
        $businessDays ??= self::weekdaysBetween($periodStart, $periodEnd);

        $records = $this->fetchRecordsForPeriod($employeeNumber, $periodStart, $periodEnd);
        $dayResults = $this->groupAndCalculateByDay($records);

        $totalWorked = 0;
        $totalOvertime = 0;
        $totalNight = 0;

        foreach ($dayResults as $dayResult) {
            $totalWorked += $dayResult['totalWorkedSeconds'];
            $totalOvertime += $dayResult['overtimeFirst2hSeconds'] + $dayResult['overtimeBeyond2hSeconds'];
            $totalNight += (int)round($dayResult['nightHoursReduced'] * 3600);
        }

        $expectedSeconds = $this->calculator->getExpectedSecondsForDays($businessDays);
        $balance = $this->calculator->calculateTimeBankBalance($totalWorked, $expectedSeconds);

        $this->persistTimeBankEntry(
            $employeeNumber,
            $periodStart,
            $periodEnd,
            $expectedSeconds,
            $totalWorked,
            $balance,
            $totalOvertime,
            $totalNight
        );

        return [
            'employeeNumber' => $employeeNumber,
            'periodStart' => $periodStart->format('Y-m-d'),
            'periodEnd' => $periodEnd->format('Y-m-d'),
            'businessDays' => $businessDays,
            'expectedSeconds' => $expectedSeconds,
            'expectedFormatted' => BrazilianWorkTimeCalculator::formatDuration($expectedSeconds),
            'workedSeconds' => $totalWorked,
            'workedFormatted' => BrazilianWorkTimeCalculator::formatDuration($totalWorked),
            'balanceSeconds' => $balance,
            'balanceFormatted' => BrazilianWorkTimeCalculator::formatDuration($balance),
            'overtimeSeconds' => $totalOvertime,
            'overtimeFormatted' => BrazilianWorkTimeCalculator::formatDuration($totalOvertime),
            'nightBonusSeconds' => $totalNight,
            'nightBonusFormatted' => BrazilianWorkTimeCalculator::formatDuration($totalNight),
            'dailyBreakdown' => $dayResults,
        ];
    }

    /**
     * Apuracao pela escala: devolve os campos de sempre (o relatorio de
     * jornada le esses) e mais o dia a dia da escala e o banco por competencia.
     */
    private function calculatePeriodBySchedule(
        ApuracaoService $apuracao,
        int $employeeNumber,
        DateTime $periodStart,
        DateTime $periodEnd
    ): array {
        $r = $apuracao->apurarPessoa($employeeNumber, $periodStart, $periodEnd);
        $t = $r['totais'];
        $f = fn (int $min) => BrazilianWorkTimeCalculator::formatDuration($min * 60);

        $daily = [];
        foreach ($r['dias'] as $d) {
            $extra = $d['extraMin'] * 60;
            $daily[] = $d + [
                'date' => $d['data'],
                'totalWorkedSeconds' => $d['trabalhadasMin'] * 60,
                'totalWorkedFormatted' => $f($d['trabalhadasMin']),
                'previstaFormatted' => $f($d['previstaMin']),
                'saldoFormatted' => $f($d['saldoMin']),
                'fictaFormatted' => $f($d['fictaMin']),
                'nightSeconds' => $d['noturnasMin'] * 60,
                'nightHoursReduced' => round($d['noturnasMin'] * 8 / 7 / 60, 4),
                'nightBonusPercent' => BrazilianWorkTimeCalculator::NIGHT_BONUS_URBAN_PERCENT,
                // Na regra do HRR nao ha hora extra paga (vai tudo para o banco);
                // o "extra" do dia aparece aqui para conferencia.
                'overtimeFirst2hSeconds' => min($extra, 7200),
                'overtimeFirst2hFormatted' => BrazilianWorkTimeCalculator::formatDuration(min($extra, 7200)),
                'overtimeFirst2hPercent' => (float)$apuracao->regra()->get('heFase1Pct'),
                'overtimeBeyond2hSeconds' => max(0, $extra - 7200),
                'overtimeBeyond2hFormatted' => BrazilianWorkTimeCalculator::formatDuration(max(0, $extra - 7200)),
                'overtimeBeyond2hPercent' => (float)$apuracao->regra()->get('heExcedentePct'),
                'intrajourneyCompliant' => !$d['semIntervalo'],
                'intrajourneyIntervalSeconds' => $d['intervaloMin'] * 60,
                'intrajourneyDeficitSeconds' => max(0, $d['intervaloExigidoMin'] - $d['intervaloMin']) * 60,
                'isSundayOrHoliday' => $d['diaSemana'] === 7 || $d['feriado'] !== null,
            ];
        }

        $this->persistTimeBankEntry(
            $employeeNumber,
            $periodStart,
            $periodEnd,
            $t['previstaMin'] * 60,
            ($t['trabalhadasMin'] + $t['abonoMin']) * 60,
            $t['saldoMin'] * 60,
            $t['extraMin'] * 60,
            $t['fictaMin'] * 60
        );

        return [
            'employeeNumber' => $employeeNumber,
            'periodStart' => $periodStart->format('Y-m-d'),
            'periodEnd' => $periodEnd->format('Y-m-d'),
            'bySchedule' => true,
            'businessDays' => count(array_filter($r['dias'], fn ($d) => $d['previstaMin'] > 0)),
            'expectedSeconds' => $t['previstaMin'] * 60,
            'expectedFormatted' => $f($t['previstaMin']),
            'workedSeconds' => $t['trabalhadasMin'] * 60,
            'workedFormatted' => $f($t['trabalhadasMin']),
            'abonoFormatted' => $f($t['abonoMin']),
            'balanceSeconds' => $t['saldoMin'] * 60,
            'balanceFormatted' => $f($t['saldoMin']),
            'overtimeSeconds' => $t['extraMin'] * 60,
            'overtimeFormatted' => $f($t['extraMin']),
            'nightBonusSeconds' => $t['fictaMin'] * 60,
            'nightBonusFormatted' => $f($t['fictaMin']),
            'absences' => $t['faltas'],
            'dailyBreakdown' => $daily,
            'competencias' => array_map(fn ($c) => $c + ['saldoFormatted' => $f($c['saldoMin'])], $r['competencias']),
            'inconsistencias' => $r['inconsistencias'],
            'situacoes' => [
                ApuracaoDia::TRABALHO => 'Trabalho',
                ApuracaoDia::FOLGA => 'Folga',
                ApuracaoDia::FALTA => 'Falta',
                ApuracaoDia::ABONADO => 'Abonado',
                ApuracaoDia::FOLGA_TRABALHADA => 'Trabalhou na folga',
                ApuracaoDia::NAO_REGISTRA => 'Nao registra ponto',
                ApuracaoDia::SEM_ESCALA => 'Sem escala',
                ApuracaoDia::A_APURAR => 'A apurar',
            ],
        ];
    }

    public static function weekdaysBetween(DateTime $from, DateTime $to): int
    {
        $count = 0;
        for ($d = clone $from; $d <= $to; $d->modify('+1 day')) {
            $dow = (int)$d->format('w');
            if ($dow >= 1 && $dow <= 5) {
                $count++;
            }
        }
        return max(1, $count);
    }

    /**
     * Get the current accumulated balance for an employee (sum of all OPEN periods).
     */
    public function getCurrentBalance(int $employeeNumber): array
    {
        $conn = $this->em->getConnection();
        $result = $conn->executeQuery(
            'SELECT COALESCE(SUM(balance_seconds), 0) AS total_balance,
                    COALESCE(SUM(overtime_seconds), 0) AS total_overtime,
                    COUNT(*) AS open_periods
             FROM ohrm_br_time_bank
             WHERE employee_id = ? AND status = ?',
            [$employeeNumber, 'OPEN']
        );
        $row = $result->fetchAssociative();

        return [
            'balanceSeconds' => (int)$row['total_balance'],
            'balanceFormatted' => BrazilianWorkTimeCalculator::formatDuration((int)$row['total_balance']),
            'overtimeSeconds' => (int)$row['total_overtime'],
            'overtimeFormatted' => BrazilianWorkTimeCalculator::formatDuration((int)$row['total_overtime']),
            'openPeriods' => (int)$row['open_periods'],
        ];
    }

    /**
     * Close a time bank period (marks it as CLOSED, no further changes).
     */
    public function closePeriod(int $employeeNumber, DateTime $periodStart, DateTime $periodEnd): bool
    {
        $conn = $this->em->getConnection();
        $affected = $conn->executeStatement(
            'UPDATE ohrm_br_time_bank SET status = ?, closed_at = NOW()
             WHERE employee_id = ? AND period_start = ? AND period_end = ? AND status = ?',
            ['CLOSED', $employeeNumber, $periodStart->format('Y-m-d'), $periodEnd->format('Y-m-d'), 'OPEN']
        );
        return $affected > 0;
    }

    /**
     * @return AttendanceRecord[]
     */
    private function fetchRecordsForPeriod(int $employeeNumber, DateTime $start, DateTime $end): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('ar')
            ->from(AttendanceRecord::class, 'ar')
            ->join('ar.employee', 'e')
            ->where('e.empNumber = :empNumber')
            ->andWhere('ar.punchInUserTime >= :start')
            ->andWhere('ar.punchInUserTime <= :end')
            ->andWhere('ar.punchOutUserTime IS NOT NULL')
            // BR (022): batida pendente ou recusada nao entra no banco de horas
            ->andWhere(PunchPendencyRules::DQL_COUNTS_FOR_CALCULATION)
            ->setParameter('empNumber', $employeeNumber)
            ->setParameter('start', $start)
            ->setParameter('end', (clone $end)->setTime(23, 59, 59))
            ->orderBy('ar.punchInUserTime', 'ASC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Group records by day and calculate each day's breakdown.
     */
    private function groupAndCalculateByDay(array $records): array
    {
        $byDay = [];
        foreach ($records as $record) {
            $dayKey = $record->getPunchInUserTime()->format('Y-m-d');
            $byDay[$dayKey][] = [
                'in' => $record->getPunchInUserTime(),
                'out' => $record->getPunchOutUserTime(),
            ];
        }

        $results = [];
        foreach ($byDay as $day => $pairs) {
            $date = new DateTime($day);
            $isSunday = ((int)$date->format('w') === 0);
            $dayResult = $this->calculator->calculateDay($pairs, $isSunday);
            $dayResult['date'] = $day;
            $results[] = $dayResult;
        }

        return $results;
    }

    private function persistTimeBankEntry(
        int $employeeNumber,
        DateTime $periodStart,
        DateTime $periodEnd,
        int $expectedSeconds,
        int $workedSeconds,
        int $balanceSeconds,
        int $overtimeSeconds,
        int $nightBonusSeconds
    ): void {
        $conn = $this->em->getConnection();
        $conn->executeStatement(
            'INSERT INTO ohrm_br_time_bank
                (employee_id, period_start, period_end, expected_seconds, worked_seconds,
                 balance_seconds, overtime_seconds, night_bonus_seconds, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                expected_seconds = VALUES(expected_seconds),
                worked_seconds = VALUES(worked_seconds),
                balance_seconds = VALUES(balance_seconds),
                overtime_seconds = VALUES(overtime_seconds),
                night_bonus_seconds = VALUES(night_bonus_seconds),
                updated_at = NOW()',
            [
                $employeeNumber,
                $periodStart->format('Y-m-d'),
                $periodEnd->format('Y-m-d'),
                $expectedSeconds,
                $workedSeconds,
                $balanceSeconds,
                $overtimeSeconds,
                $nightBonusSeconds,
                'OPEN',
            ]
        );
    }
}
