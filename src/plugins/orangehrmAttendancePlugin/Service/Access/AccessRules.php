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

use DateTimeInterface;

/**
 * BR (025): o link de cadastro e a situacao de acesso de cada pessoa.
 * Sem banco nem framework.
 */
final class AccessRules
{
    public const PURPOSE_SIGNUP = 'CADASTRO';
    public const PURPOSE_RESET = 'REDEFINIR';
    public const PURPOSE_ONBOARDING = 'ONBOARDING';

    public const STATUS_NO_LINK = 'SEM_LINK';
    public const STATUS_LINK_SENT = 'LINK_ENVIADO';
    public const STATUS_LINK_EXPIRED = 'LINK_VENCIDO';
    public const STATUS_REGISTERED = 'CADASTRADO';
    public const STATUS_LOCKED = 'TRAVADO';
    public const STATUS_INCOMPLETE = 'FICHA_INCOMPLETA';

    /** Conferencias erradas (CPF/nascimento) antes de o link morrer. */
    public const MAX_IDENTITY_FAILURES = 10;

    public static function digits(?string $value): string
    {
        return preg_replace('/\D+/', '', (string)$value) ?? '';
    }

    public static function sameCpf(?string $typed, ?string $onRecord): bool
    {
        $a = self::digits($typed);
        return strlen($a) === 11 && hash_equals(self::digits($onRecord), $a);
    }

    public static function sameDate(?string $typedYmd, ?DateTimeInterface $onRecord): bool
    {
        return $onRecord !== null && $typedYmd !== null && $onRecord->format('Y-m-d') === trim($typedYmd);
    }

    /**
     * O que falta na ficha para a pessoa conseguir se identificar pelo link.
     */
    public static function missingForLink(?string $cpf, ?DateTimeInterface $birthday, bool $onboarding = false): ?string
    {
        if (strlen(self::digits($cpf)) !== 11) {
            return 'CPF';
        }
        // admitido novo: a data de nascimento ele mesmo preenche no onboarding
        if ($birthday === null && !$onboarding) {
            return 'data de nascimento';
        }
        return null;
    }

    /**
     * Situacao para a tela do RH.
     */
    public static function status(
        bool $hasUser,
        bool $hasPin,
        ?DateTimeInterface $lockedUntil,
        ?DateTimeInterface $openLinkExpiresAt,
        bool $hadExpiredLink,
        ?string $missing,
        DateTimeInterface $now
    ): string {
        if ($hasUser && $hasPin && PinRules::isLocked($lockedUntil, $now)) {
            return self::STATUS_LOCKED;
        }
        if ($openLinkExpiresAt !== null && $openLinkExpiresAt->getTimestamp() > $now->getTimestamp()) {
            return self::STATUS_LINK_SENT;
        }
        if ($hasUser && $hasPin) {
            return self::STATUS_REGISTERED;
        }
        if ($missing !== null) {
            return self::STATUS_INCOMPLETE;
        }
        return $hadExpiredLink ? self::STATUS_LINK_EXPIRED : self::STATUS_NO_LINK;
    }

    /**
     * Celular da ficha para o wa.me: so' numeros com o 55 do Brasil.
     */
    public static function whatsappNumber(?string $mobile): ?string
    {
        $d = self::digits($mobile);
        if (strlen($d) === 10 || strlen($d) === 11) {
            return '55' . $d;
        }
        if ((strlen($d) === 12 || strlen($d) === 13) && str_starts_with($d, '55')) {
            return $d;
        }
        return null;
    }

    public static function message(string $firstName, string $url, int $days, string $purpose): string
    {
        $what = [
            self::PURPOSE_RESET => 'refazer a sua senha e o seu PIN do ponto',
            self::PURPOSE_ONBOARDING => 'fazer a sua admissao no Grupo HRR: preencher a ficha, mandar os documentos e criar o acesso ao app de ponto',
        ][$purpose] ?? 'criar o seu acesso ao app de ponto do Grupo HRR (senha e PIN)';
        return sprintf(
            "Ola, %s! Use este link para %s: %s\nO link vale %d dias%s. Nao passe para ninguem.",
            $firstName,
            $what,
            $url,
            $days,
            $purpose === self::PURPOSE_ONBOARDING ? ' (ate o RH aprovar a sua ficha)' : ' e so pode ser usado uma vez'
        );
    }
}
