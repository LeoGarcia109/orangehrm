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

use OrangeHRM\Attendance\Exception\PunchRuleException;

/**
 * BR: quando uma batida vira pendencia, e o que se pode fazer com ela.
 *
 * Como na Solides: em vez de recusar, a batida fora da cerca, sem GPS, com
 * suspeita de GPS falso ou que chegou muito atrasada (fila offline) e' gravada
 * e espera o gestor ou o RH. O modo "recusar" mantem o comportamento antigo
 * (a batida nao entra).
 *
 * Tudo aqui e' sem banco, para os testes exercitarem a politica inteira.
 *
 * Integracao com o calculo de jornada / banco de horas: o registro de ponto
 * tem br_pendency_status; so' conta o que countsForCalculation() aceita
 * (NULL ou APPROVED). Em DQL: self::DQL_COUNTS_FOR_CALCULATION.
 */
class PunchPendencyRules
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';

    /** Filtro pronto para o calculo (alias "ar" do AttendanceRecord). */
    public const DQL_COUNTS_FOR_CALCULATION =
        "(ar.brPendencyStatus IS NULL OR ar.brPendencyStatus = 'APPROVED')";
    /** O mesmo filtro em SQL (alias "ar" de ohrm_attendance_record). */
    public const SQL_COUNTS_FOR_CALCULATION =
        "(ar.br_pendency_status IS NULL OR ar.br_pendency_status = 'APPROVED')";

    public const MODE_PENDING = 'pendencia';
    public const MODE_REFUSE = 'recusar';

    public const REASON_OUTSIDE = 'FORA_DA_CERCA';
    public const REASON_NO_GPS = 'SEM_GPS';
    public const REASON_FAKE_GPS = 'GPS_SUSPEITO';
    public const REASON_LATE = 'ATRASO';
    public const REASON_NO_UNIT = 'SEM_POSTO';
    public const REASON_NO_FENCE = 'SEM_CERCA';

    public const JUSTIFICATION_FORGOT = 'ESQUECIMENTO';
    public const JUSTIFICATION_SYSTEM_DOWN = 'SISTEMA_INDISPONIVEL';
    public const JUSTIFICATION_ON_DUTY = 'EM_SERVICO';
    public const JUSTIFICATION_SHIFT_SWAP = 'TROCA_DE_PLANTAO';

    public const ACTION_ACCEPT = 'accept';
    public const ACTION_PENDING = 'pending';
    public const ACTION_REFUSE = 'refuse';

    /**
     * Justificativas da Solides ("Regra de Ponto - 2023"): codigo =>
     * [observacao obrigatoria, so' o gestor usa].
     */
    private const JUSTIFICATIONS = [
        self::JUSTIFICATION_FORGOT => [false, false],
        self::JUSTIFICATION_SYSTEM_DOWN => [false, false],
        self::JUSTIFICATION_ON_DUTY => [true, true],
        self::JUSTIFICATION_SHIFT_SWAP => [true, false],
    ];

    /** Motivo da recusa do GeofenceService => motivo da pendencia. */
    private const GEOFENCE_REASONS = [
        'outside_allowed_area' => self::REASON_OUTSIDE,
        'missing_coordinates' => self::REASON_NO_GPS,
        'missing_subunit' => self::REASON_NO_UNIT,
        'geofence_not_configured' => self::REASON_NO_FENCE,
    ];

    /**
     * @return string[]
     */
    public static function reasons(): array
    {
        return [
            self::REASON_OUTSIDE,
            self::REASON_NO_GPS,
            self::REASON_FAKE_GPS,
            self::REASON_LATE,
            self::REASON_NO_UNIT,
            self::REASON_NO_FENCE,
        ];
    }

    /**
     * @return string[]
     */
    public static function justifications(): array
    {
        return array_keys(self::JUSTIFICATIONS);
    }

    public static function justificationNeedsNote(string $code): bool
    {
        return self::JUSTIFICATIONS[$code][0] ?? false;
    }

    public static function justificationManagerOnly(string $code): bool
    {
        return self::JUSTIFICATIONS[$code][1] ?? false;
    }

    public static function normalizeMode(?string $mode): string
    {
        return $mode === self::MODE_REFUSE ? self::MODE_REFUSE : self::MODE_PENDING;
    }

    public static function reasonForGeofence(?string $geofenceReason): ?string
    {
        if ($geofenceReason === null) {
            return null;
        }
        return self::GEOFENCE_REASONS[$geofenceReason] ?? self::REASON_OUTSIDE;
    }

    /**
     * A decisao da batida.
     *
     * @param string $mode pendencia | recusar
     * @param array $geofence resultado de GeofenceService::decide()
     * @param string[] $gpsSignals sinais de GPS falso (GpsSuspicionRules)
     * @param bool $late batida da fila offline alem do limite de atraso
     * @return array{action: string, reasons: string[], refuse: string|null}
     *     refuse: o motivo do geofence ('outside_allowed_area'...) ou
     *     'gps_suspicious', quando a batida deve ser recusada
     */
    public static function outcome(string $mode, array $geofence, array $gpsSignals, bool $late): array
    {
        $mode = self::normalizeMode($mode);
        $geofenceOk = (bool)($geofence['valid'] ?? true);

        if ($mode === self::MODE_REFUSE) {
            if (!$geofenceOk) {
                return self::refuse($geofence['reason'] ?? 'outside_allowed_area');
            }
            if (!empty($gpsSignals)) {
                return self::refuse('gps_suspicious');
            }
            // O atraso so' existe no modo pendencia: no modo recusar a fila
            // offline continua valendo ate' attendance.br.offline_punch.max_hours.
            return ['action' => self::ACTION_ACCEPT, 'reasons' => [], 'refuse' => null];
        }

        $reasons = [];
        if (!$geofenceOk) {
            $reasons[] = self::reasonForGeofence($geofence['reason'] ?? null);
        }
        if (!empty($gpsSignals)) {
            $reasons[] = self::REASON_FAKE_GPS;
        }
        if ($late) {
            $reasons[] = self::REASON_LATE;
        }

        if (empty($reasons)) {
            return ['action' => self::ACTION_ACCEPT, 'reasons' => [], 'refuse' => null];
        }
        return ['action' => self::ACTION_PENDING, 'reasons' => $reasons, 'refuse' => null];
    }

    /**
     * Batida offline que chegou depois do limite vira pendencia ("ponto em
     * atraso" da Solides).
     *
     * @param bool $offlineSync a batida veio da fila offline
     * @param int $delayMinutes minutos entre a batida e a chegada ao servidor
     * @param int $limitMinutes attendance.br.pendency.late_minutes (0 = nunca)
     */
    public static function isLate(bool $offlineSync, int $delayMinutes, int $limitMinutes): bool
    {
        return $offlineSync && $limitMinutes > 0 && $delayMinutes > $limitMinutes;
    }

    /**
     * Status do registro a partir das pendencias das suas batidas: uma
     * recusada derruba o registro; uma esperando segura o registro.
     *
     * @param string[] $statuses
     */
    public static function aggregate(array $statuses): ?string
    {
        if (empty($statuses)) {
            return null;
        }
        if (in_array(self::STATUS_REJECTED, $statuses, true)) {
            return self::STATUS_REJECTED;
        }
        if (in_array(self::STATUS_PENDING, $statuses, true)) {
            return self::STATUS_PENDING;
        }
        return self::STATUS_APPROVED;
    }

    public static function countsForCalculation(?string $recordStatus): bool
    {
        return $recordStatus === null || $recordStatus === self::STATUS_APPROVED;
    }

    /**
     * O funcionario justifica a propria batida pendente.
     */
    public static function assertEmployeeMayJustify(
        string $status,
        bool $isOwner,
        string $code,
        ?string $note
    ): void {
        if (!$isOwner) {
            throw PunchRuleException::justificationNotOwner();
        }
        if ($status !== self::STATUS_PENDING) {
            throw PunchRuleException::pendencyAlreadyDecided($status);
        }
        self::assertJustification($code, $note, false);
    }

    /**
     * Gestor ou RH decide. A justificativa e' opcional na decisao; se vier,
     * vale a mesma regra (e "Em servico" fica liberada).
     */
    public static function assertDecidable(
        string $status,
        string $decision,
        ?string $note,
        int $ownerEmpNumber,
        ?int $deciderEmpNumber,
        ?string $justification,
        ?string $justificationNote
    ): void {
        if ($status !== self::STATUS_PENDING) {
            throw PunchRuleException::pendencyAlreadyDecided($status);
        }
        if ($deciderEmpNumber !== null && $deciderEmpNumber === $ownerEmpNumber) {
            throw PunchRuleException::pendencyOwnDecision();
        }
        if ($decision === self::STATUS_REJECTED && trim((string)$note) === '') {
            throw PunchRuleException::pendencyRejectionNeedsNote();
        }
        if ($justification !== null && $justification !== '') {
            self::assertJustification($justification, $justificationNote ?? $note, true);
        }
    }

    public static function assertJustification(string $code, ?string $note, bool $byManager): void
    {
        if (!array_key_exists($code, self::JUSTIFICATIONS)) {
            throw PunchRuleException::justificationUnknown($code);
        }
        if (self::justificationManagerOnly($code) && !$byManager) {
            throw PunchRuleException::justificationManagerOnly();
        }
        if (self::justificationNeedsNote($code) && trim((string)$note) === '') {
            throw PunchRuleException::justificationNeedsNote();
        }
    }

    private static function refuse(string $reason): array
    {
        return ['action' => self::ACTION_REFUSE, 'reasons' => [], 'refuse' => $reason];
    }
}
