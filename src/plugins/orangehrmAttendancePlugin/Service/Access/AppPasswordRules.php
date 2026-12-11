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

use Doctrine\DBAL\Connection;

/**
 * BR (029, Leandro 11/12/2026): senha do app dos funcionarios (ESS criados
 * pelo link de cadastro): pelo menos 8 caracteres, com pelo menos uma letra
 * e um numero; sem exigir maiuscula nem simbolo. RH e Admin seguem a
 * politica do Orange.
 */
final class AppPasswordRules
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 64;

    /**
     * @return string[] o que falta (vazio = aceita)
     */
    public static function problems(string $password): array
    {
        $p = [];
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $p[] = 'pelo menos ' . self::MIN_LENGTH . ' caracteres';
        }
        if (mb_strlen($password) > self::MAX_LENGTH) {
            $p[] = 'no maximo ' . self::MAX_LENGTH . ' caracteres';
        }
        if (preg_match('/\p{L}/u', $password) !== 1) {
            $p[] = 'pelo menos uma letra';
        }
        if (preg_match('/\d/', $password) !== 1) {
            $p[] = 'pelo menos um numero';
        }
        if (preg_match('/\s/', $password) === 1) {
            $p[] = 'sem espacos';
        }
        return $p;
    }

    public static function isAcceptable(string $password): bool
    {
        return self::problems($password) === [];
    }

    /**
     * Usuario do app: papel ESS e cadastro feito pelo link (trilha 025).
     */
    public static function isAppUser(Connection $conn, string $username): bool
    {
        return (bool)$conn->fetchOne(
            "SELECT 1 FROM ohrm_user u
               JOIN ohrm_user_role r ON r.id = u.user_role_id AND r.name = 'ESS'
               JOIN ohrm_br_access_event ev ON ev.emp_number = u.emp_number AND ev.event = 'CADASTRO_CONCLUIDO'
              WHERE u.user_name = ? AND u.deleted = 0
              LIMIT 1",
            [$username]
        );
    }
}
