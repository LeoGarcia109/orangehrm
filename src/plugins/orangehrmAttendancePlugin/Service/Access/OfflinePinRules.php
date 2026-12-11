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

/**
 * BR (029): PIN na batida sem internet, sem guardar o PIN no celular.
 *
 * Ao criar o PIN o servidor guarda K = PBKDF2-SHA256(PIN, sal, 100.000) e da'
 * ao celular so' o sal e SHA-256(K) (o "verificador"). Sem sinal, o celular
 * deriva K do PIN digitado, confere com o verificador e manda junto da batida
 * a prova HMAC-SHA256(K, "emp|data hora|fuso|IN ou OUT") -- nem o PIN nem K ficam no
 * aparelho. Na sincronizacao o servidor refaz o HMAC com o K que guardou.
 */
final class OfflinePinRules
{
    public const ITERATIONS = 100000;

    public static function newSalt(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function deriveKey(string $pin, string $salt, int $iterations = self::ITERATIONS): string
    {
        return hash_pbkdf2('sha256', $pin, $salt, $iterations, 32, true);
    }

    public static function verifier(string $keyBytes): string
    {
        return hash('sha256', $keyBytes);
    }

    public static function message(int $empNumber, string $date, string $time, string $offset, string $punch = 'IN'): string
    {
        return sprintf('%d|%s %s|%s|%s', $empNumber, $date, substr($time, 0, 5), $offset, $punch);
    }

    public static function proof(string $keyBytes, string $message): string
    {
        return hash_hmac('sha256', $message, $keyBytes);
    }

    public static function verify(string $keyBytes, string $message, string $proof): bool
    {
        return preg_match('/^[0-9a-f]{64}$/', $proof) === 1 && hash_equals(self::proof($keyBytes, $message), $proof);
    }
}
