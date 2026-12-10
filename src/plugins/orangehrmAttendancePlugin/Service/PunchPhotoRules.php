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

use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Exception\PunchRuleException;

/**
 * BR: foto da batida -- quando e' exigida e o que conta como foto.
 *
 * Modos (attendance.br.photo.mode):
 *   obrigatoria  batida propria sem foto e' recusada (como no app da Solides)
 *   opcional     guarda se vier
 *   desligada    ignora a foto, mesmo que venha
 * Batida por procuracao (gestor batendo por alguem) nunca exige foto: quem
 * esta na frente da camera e' o gestor.
 *
 * A foto chega como data URI (base64), ja' comprimida no aparelho
 * (JPEG ~480 px, ~30-60 KB). Aqui so' se confere que e' imagem de verdade,
 * pelos primeiros bytes, e o tamanho.
 */
class PunchPhotoRules
{
    public const MODE_REQUIRED = 'obrigatoria';
    public const MODE_OPTIONAL = 'opcional';
    public const MODE_OFF = 'desligada';

    private const SIGNATURES = [
        'image/jpeg' => "\xFF\xD8\xFF",
        'image/png' => "\x89PNG\r\n\x1A\n",
    ];

    public static function normalizeMode(?string $mode): string
    {
        return in_array($mode, [self::MODE_OPTIONAL, self::MODE_OFF], true) ? $mode : self::MODE_REQUIRED;
    }

    /**
     * @return string[]
     */
    public static function modes(): array
    {
        return [self::MODE_REQUIRED, self::MODE_OPTIONAL, self::MODE_OFF];
    }

    /**
     * Recusa batida propria sem foto quando a foto e' obrigatoria.
     */
    public static function assertPresence(string $mode, bool $isSelfPunch, bool $hasPhoto): void
    {
        if ($isSelfPunch && !$hasPhoto && self::normalizeMode($mode) === self::MODE_REQUIRED) {
            throw PunchRuleException::photoRequired();
        }
    }

    /**
     * Se a foto deve ser guardada nesta batida.
     */
    public static function shouldStore(string $mode, bool $isSelfPunch, bool $hasPhoto): bool
    {
        return $isSelfPunch && $hasPhoto && self::normalizeMode($mode) !== self::MODE_OFF;
    }

    /**
     * @param string $value data URI ou base64 puro
     * @param int $maxBytes
     * @return array{content: string, mime: string}
     */
    public static function decode(string $value, int $maxBytes): array
    {
        if (str_contains($value, ',')) {
            $value = substr($value, strpos($value, ',') + 1);
        }
        $content = base64_decode($value, true);
        if ($content === false || $content === '') {
            throw PunchRuleException::photoInvalid();
        }
        if (strlen($content) > $maxBytes) {
            throw PunchRuleException::photoTooLarge((int)ceil($maxBytes / 1024));
        }
        $mime = self::detectMime($content);
        if ($mime === null) {
            throw PunchRuleException::photoInvalid();
        }
        return ['content' => $content, 'mime' => $mime];
    }

    public static function detectMime(string $content): ?string
    {
        foreach (self::SIGNATURES as $mime => $magic) {
            if (strncmp($content, $magic, strlen($magic)) === 0) {
                return $mime;
            }
        }
        if (strlen($content) >= 12 && substr($content, 0, 4) === 'RIFF' && substr($content, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        return null;
    }

    public static function extension(string $mime): string
    {
        return ['image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? 'jpg';
    }

    /**
     * A assinatura que prende a foto a uma batida: trocar o arquivo muda o
     * SHA-256; trocar o SHA-256 no banco exige o segredo.
     */
    public static function signature(int $recordId, string $punch, string $sha256, string $secret): string
    {
        if ($secret === '') {
            throw AttendanceServiceException::signatureSecretNotConfigured();
        }
        return hash_hmac('sha256', implode('|', [$recordId, $punch, $sha256]), $secret);
    }

    /**
     * Integridade de uma foto guardada.
     *
     * @return string integra | violada | ausente
     */
    public static function integrity(
        ?string $fileContent,
        int $recordId,
        string $punch,
        string $storedSha256,
        string $storedSignature,
        string $secret
    ): string {
        if ($fileContent === null) {
            return 'ausente';
        }
        $sha = hash('sha256', $fileContent);
        if (!hash_equals($storedSha256, $sha)) {
            return 'violada';
        }
        $expected = self::signature($recordId, $punch, $sha, $secret);
        return hash_equals($expected, $storedSignature) ? 'integra' : 'violada';
    }
}
