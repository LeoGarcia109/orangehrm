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
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;

/**
 * BR (025): o PIN em toda batida. 5 erros seguidos travam por 15 minutos
 * (configuravel); cada erro e cada trava ficam em ohrm_br_access_event.
 */
class PunchPinService
{
    use EntityManagerHelperTrait;

    private AccessSettings $settings;

    public function __construct(?AccessSettings $settings = null)
    {
        $this->settings = $settings ?? new AccessSettings();
    }

    public function required(): bool
    {
        return $this->settings->pinRequired();
    }

    public function hasPin(int $empNumber): bool
    {
        return (bool)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM ohrm_br_punch_pin WHERE emp_number = ?',
            [$empNumber]
        );
    }

    /**
     * Confere o PIN de quem vai bater. Erro conta e pode travar; acerto zera.
     *
     * @param string $source onde foi digitado (CELULAR, COMPUTADOR, QUIOSQUE:<posto>)
     * @throws AccessRuleException
     */
    public function verify(int $empNumber, ?string $pin, string $source): void
    {
        if (!$this->settings->pinRequired()) {
            return;
        }
        $conn = $this->getEntityManager()->getConnection();
        $row = $conn->fetchAssociative(
            'SELECT pin_hash, failed_count, locked_until FROM ohrm_br_punch_pin WHERE emp_number = ?',
            [$empNumber]
        );
        if (!$row) {
            throw AccessRuleException::pinNotSet();
        }
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $lockedUntil = $row['locked_until'] ? new DateTime($row['locked_until'], new DateTimeZone('UTC')) : null;
        if (PinRules::isLocked($lockedUntil, $now)) {
            throw AccessRuleException::pinLocked($this->localTime($lockedUntil));
        }
        if ($pin === null || $pin === '') {
            throw AccessRuleException::pinRequired();
        }
        $events = new AccessService();
        // trava vencida: comeca de novo
        $failedBefore = $lockedUntil !== null ? 0 : (int)$row['failed_count'];
        if (password_verify($pin, $row['pin_hash'])) {
            if ($failedBefore > 0 || $lockedUntil !== null) {
                $conn->executeStatement(
                    'UPDATE ohrm_br_punch_pin SET failed_count = 0, locked_until = NULL WHERE emp_number = ?',
                    [$empNumber]
                );
                $events->event($empNumber, 'PIN_OK_DEPOIS_DE_ERRO', $source, null);
            }
            return;
        }
        [$failed, $until] = PinRules::afterFailure(
            $failedBefore,
            $this->settings->pinMaxFailures(),
            $this->settings->pinLockMinutes(),
            $now
        );
        $conn->executeStatement(
            'UPDATE ohrm_br_punch_pin SET failed_count = ?, locked_until = ? WHERE emp_number = ?',
            [$failed, $until?->format('Y-m-d H:i:s'), $empNumber]
        );
        $events->event($empNumber, 'PIN_ERRADO', $source . ' #' . $failed, null);
        if ($until !== null) {
            $events->event($empNumber, 'PIN_TRAVADO', $source . ' ate ' . $until->format('Y-m-d H:i:s') . ' UTC', null);
            throw AccessRuleException::pinLocked($this->localTime($until));
        }
        throw AccessRuleException::pinWrong(PinRules::attemptsLeft($failed, $this->settings->pinMaxFailures()));
    }

    /**
     * BR (029): o que o celular guarda para conferir o PIN sem internet.
     */
    public function offlineVerifier(int $empNumber): ?array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT offline_salt, offline_key, offline_iterations FROM ohrm_br_punch_pin WHERE emp_number = ?',
            [$empNumber]
        );
        if (!$row || !$row['offline_key']) {
            return null;
        }
        return [
            'empNumber' => $empNumber,
            'salt' => $row['offline_salt'],
            'iterations' => (int)$row['offline_iterations'],
            'verifier' => OfflinePinRules::verifier(hex2bin($row['offline_key'])),
        ];
    }

    /**
     * BR (029): batida feita sem internet -- o celular conferiu o PIN e mandou
     * a prova HMAC. Sem prova valida a batida e' recusada.
     */
    public function verifyOfflineProof(int $empNumber, ?string $proof, string $message): void
    {
        if (!$this->settings->pinRequired()) {
            return;
        }
        $key = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT offline_key FROM ohrm_br_punch_pin WHERE emp_number = ?',
            [$empNumber]
        );
        if (!$key || $proof === null || !OfflinePinRules::verify(hex2bin($key), $message, $proof)) {
            (new AccessService())->event($empNumber, 'PIN_OFFLINE_INVALIDO', $message, null);
            throw AccessRuleException::pinOfflineInvalid();
        }
    }

    private function localTime(DateTime $utc): string
    {
        return (clone $utc)->setTimezone(new DateTimeZone('America/Bahia'))->format('H:i');
    }
}
