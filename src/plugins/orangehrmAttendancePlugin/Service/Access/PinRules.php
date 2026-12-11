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
use DateTimeInterface;
use OrangeHRM\Attendance\Exception\AccessRuleException;

/**
 * BR (025): o PIN de 6 numeros da batida. Sem banco nem framework.
 *
 * Recusa o que se adivinha: sequencia (123456, 654321, 012345), tudo igual
 * (000000), pares ou trios repetidos (121212, 123123, 112233) e o proprio dia
 * e mes de nascimento (DDMMAA, DDMMYY, AAMMDD, MMDDAA).
 */
final class PinRules
{
    public const LENGTH = 6;

    public static function assertAcceptable(string $pin, ?DateTimeInterface $birthday = null): void
    {
        if (preg_match('/^\d{6}$/', $pin) !== 1) {
            throw AccessRuleException::pinFormat();
        }
        if (self::isObvious($pin, $birthday)) {
            throw AccessRuleException::pinObvious();
        }
    }

    public static function isObvious(string $pin, ?DateTimeInterface $birthday = null): bool
    {
        $d = array_map('intval', str_split($pin));
        $steps = [];
        for ($i = 1; $i < 6; $i++) {
            $steps[] = ($d[$i] - $d[$i - 1] + 10) % 10;
        }
        $uniqueSteps = array_unique($steps);
        // tudo igual (passo 0), crescente (1) ou decrescente (9)
        if (count($uniqueSteps) === 1 && in_array($steps[0], [0, 1, 9], true)) {
            return true;
        }
        // 121212 / 123123 / 112233
        if (substr($pin, 0, 2) === substr($pin, 2, 2) && substr($pin, 2, 2) === substr($pin, 4, 2)) {
            return true;
        }
        if (substr($pin, 0, 3) === substr($pin, 3, 3)) {
            return true;
        }
        if ($pin[0] === $pin[1] && $pin[2] === $pin[3] && $pin[4] === $pin[5]) {
            return true;
        }
        if (count(array_unique($d)) <= 2) {
            return true;
        }
        if ($birthday !== null) {
            foreach (['dmy', 'ymd', 'mdy', 'dmY'] as $fmt) {
                $candidate = substr($birthday->format($fmt), 0, 6);
                if ($candidate === $pin) {
                    return true;
                }
            }
            if ($birthday->format('dm') . substr($birthday->format('Y'), 0, 2) === $pin) {
                return true;
            }
        }
        return false;
    }

    /**
     * Depois de um erro: quantos erros seguidos e ate quando trava.
     *
     * @return array{0: int, 1: ?DateTime} [erros, travado ate]
     */
    public static function afterFailure(int $failedBefore, int $maxFailures, int $lockMinutes, DateTime $now): array
    {
        $failed = $failedBefore + 1;
        if ($maxFailures > 0 && $failed >= $maxFailures) {
            return [$failed, (clone $now)->modify('+' . max(1, $lockMinutes) . ' minutes')];
        }
        return [$failed, null];
    }

    public static function isLocked(?DateTimeInterface $lockedUntil, DateTimeInterface $now): bool
    {
        return $lockedUntil !== null && $lockedUntil->getTimestamp() > $now->getTimestamp();
    }

    public static function attemptsLeft(int $failed, int $maxFailures): int
    {
        return max(0, $maxFailures - $failed);
    }
}
