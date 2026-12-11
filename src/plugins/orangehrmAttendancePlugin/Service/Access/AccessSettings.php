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

use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;

/**
 * BR (025): chaves do acesso ao app e do PIN (hs_hr_config).
 */
class AccessSettings
{
    use ConfigServiceTrait;

    public const KEY_PIN_REQUIRED = 'attendance.br.pin.required';
    public const KEY_PIN_MAX_FAILURES = 'attendance.br.pin.max_failures';
    public const KEY_PIN_LOCK_MINUTES = 'attendance.br.pin.lock_minutes';
    public const KEY_LINK_DAYS = 'attendance.br.access.link_days';
    public const KEY_AUTO_SEND = 'attendance.br.access.auto_send';
    public const KEY_PUBLIC_URL = 'attendance.br.access.public_url';

    public function pinRequired(): bool
    {
        return $this->get(self::KEY_PIN_REQUIRED) !== 'false';
    }

    public function pinMaxFailures(): int
    {
        return max(1, (int)($this->get(self::KEY_PIN_MAX_FAILURES) ?? 5));
    }

    public function pinLockMinutes(): int
    {
        return max(1, (int)($this->get(self::KEY_PIN_LOCK_MINUTES) ?? 15));
    }

    public function linkDays(): int
    {
        return max(1, (int)($this->get(self::KEY_LINK_DAYS) ?? 7));
    }

    /**
     * Envio automatico do link (SMTP / WhatsApp da empresa): ponto de
     * extensao. Hoje so' 'desligado' existe; o RH copia ou abre o wa.me.
     */
    public function autoSend(): string
    {
        return $this->get(self::KEY_AUTO_SEND) ?? 'desligado';
    }

    /**
     * Endereco publico do Orange para montar o link (o RH copia e manda).
     */
    public function publicUrl(): string
    {
        return rtrim($this->get(self::KEY_PUBLIC_URL) ?? 'https://rh.seuposto.app', '/');
    }

    private function get(string $key): ?string
    {
        return $this->getConfigService()->getConfigDao()->getValue($key);
    }
}
