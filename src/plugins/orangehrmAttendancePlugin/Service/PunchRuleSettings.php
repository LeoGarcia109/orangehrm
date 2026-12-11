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
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;

/**
 * BR: as chaves que ligam e desligam foto, pendencia e GPS suspeito.
 *
 * Ficam em hs_hr_config (migracao 022). Valor ausente ou estranho cai no
 * padrao aprovado em 2026-12-10: foto obrigatoria, pendencia fora da cerca,
 * GPS suspeito verificado.
 */
class PunchRuleSettings
{
    use ConfigServiceTrait;

    public const KEY_PHOTO_MODE = 'attendance.br.photo.mode';
    public const KEY_PHOTO_DIR = 'attendance.br.photo.dir';
    public const KEY_PHOTO_MAX_KB = 'attendance.br.photo.max_kb';
    public const KEY_OUTSIDE_MODE = 'attendance.br.geofence.outside_mode';
    public const KEY_FAKE_GPS_CHECK = 'attendance.br.gps_suspeito.verificar';
    public const KEY_LATE_MINUTES = 'attendance.br.pendency.late_minutes';
    // BR (023): ate quantos dias para tras o funcionario pede correcao (0 = sem limite)
    public const KEY_CORRECTION_MAX_DAYS = 'attendance.br.correction.max_days';
    // BR (029): quantas correcoes a pessoa pode fazer por mes (0 = sem limite)
    public const KEY_CORRECTION_MAX_PER_MONTH = 'attendance.br.correction.max_per_month';

    public const DEFAULT_PHOTO_DIR = '/var/www/html/data/fotos-ponto';
    public const DEFAULT_PHOTO_MAX_KB = 400;
    public const DEFAULT_LATE_MINUTES = 60;
    public const DEFAULT_CORRECTION_MAX_DAYS = 60;
    public const MAX_CORRECTION_MAX_DAYS = 3650;

    private ?array $cache = null;

    public function photoMode(): string
    {
        return PunchPhotoRules::normalizeMode($this->get(self::KEY_PHOTO_MODE));
    }

    public function photoDir(): string
    {
        $dir = trim((string)$this->get(self::KEY_PHOTO_DIR));
        return rtrim($dir === '' ? self::DEFAULT_PHOTO_DIR : $dir, '/');
    }

    public function photoMaxBytes(): int
    {
        $kb = (int)($this->get(self::KEY_PHOTO_MAX_KB) ?? self::DEFAULT_PHOTO_MAX_KB);
        return ($kb > 0 ? $kb : self::DEFAULT_PHOTO_MAX_KB) * 1024;
    }

    public function outsideMode(): string
    {
        return PunchPendencyRules::normalizeMode($this->get(self::KEY_OUTSIDE_MODE));
    }

    public function fakeGpsCheck(): bool
    {
        return $this->get(self::KEY_FAKE_GPS_CHECK) !== 'false';
    }

    public function lateMinutes(): int
    {
        $value = $this->get(self::KEY_LATE_MINUTES);
        return $value === null ? self::DEFAULT_LATE_MINUTES : max(0, (int)$value);
    }

    public function correctionMaxPerMonth(): int
    {
        return max(0, (int)($this->get(self::KEY_CORRECTION_MAX_PER_MONTH) ?? 0));
    }

    public function correctionMaxDays(): int
    {
        $value = $this->get(self::KEY_CORRECTION_MAX_DAYS);
        return $value === null ? self::DEFAULT_CORRECTION_MAX_DAYS : max(0, (int)$value);
    }

    /**
     * O que a tela de regras mostra e a pagina de ponto precisa saber.
     */
    public function toArray(): array
    {
        return [
            'photoMode' => $this->photoMode(),
            'outsideMode' => $this->outsideMode(),
            'fakeGpsCheck' => $this->fakeGpsCheck(),
            'lateMinutes' => $this->lateMinutes(),
            'correctionMaxDays' => $this->correctionMaxDays(),
            'correctionMaxPerMonth' => $this->correctionMaxPerMonth(),
            'photoMaxKb' => (int)($this->photoMaxBytes() / 1024),
        ];
    }

    /**
     * Grava so' o que veio, validando cada valor.
     *
     * @param array $values photoMode, outsideMode, fakeGpsCheck, lateMinutes, correctionMaxDays
     * @return array{0: array, 1: array} [antes, depois] para a auditoria
     */
    public function update(array $values): array
    {
        $before = $this->toArray();
        $dao = $this->getConfigService()->getConfigDao();

        if (array_key_exists('photoMode', $values)) {
            $mode = (string)$values['photoMode'];
            if (!in_array($mode, PunchPhotoRules::modes(), true)) {
                throw PunchRuleException::settingInvalid(self::KEY_PHOTO_MODE, $mode);
            }
            $dao->setValue(self::KEY_PHOTO_MODE, $mode);
        }
        if (array_key_exists('outsideMode', $values)) {
            $mode = (string)$values['outsideMode'];
            if (!in_array($mode, [PunchPendencyRules::MODE_PENDING, PunchPendencyRules::MODE_REFUSE], true)) {
                throw PunchRuleException::settingInvalid(self::KEY_OUTSIDE_MODE, $mode);
            }
            $dao->setValue(self::KEY_OUTSIDE_MODE, $mode);
        }
        if (array_key_exists('fakeGpsCheck', $values)) {
            $dao->setValue(self::KEY_FAKE_GPS_CHECK, $values['fakeGpsCheck'] ? 'true' : 'false');
        }
        if (array_key_exists('lateMinutes', $values)) {
            $minutes = (int)$values['lateMinutes'];
            if ($minutes < 0 || $minutes > 1440) {
                throw PunchRuleException::settingInvalid(self::KEY_LATE_MINUTES, (string)$values['lateMinutes']);
            }
            $dao->setValue(self::KEY_LATE_MINUTES, (string)$minutes);
        }

        if (array_key_exists('correctionMaxDays', $values)) {
            $days = (int)$values['correctionMaxDays'];
            if ($days < 0 || $days > self::MAX_CORRECTION_MAX_DAYS) {
                throw PunchRuleException::settingInvalid(
                    self::KEY_CORRECTION_MAX_DAYS,
                    (string)$values['correctionMaxDays']
                );
            }
            $dao->setValue(self::KEY_CORRECTION_MAX_DAYS, (string)$days);
        }

        if (array_key_exists('correctionMaxPerMonth', $values)) {
            $n = (int)$values['correctionMaxPerMonth'];
            if ($n < 0 || $n > 100) {
                throw PunchRuleException::settingInvalid(self::KEY_CORRECTION_MAX_PER_MONTH, (string)$n);
            }
            $dao->setValue(self::KEY_CORRECTION_MAX_PER_MONTH, (string)$n);
        }

        $this->cache = null;
        return [$before, $this->toArray()];
    }

    private function get(string $key): ?string
    {
        if ($this->cache === null) {
            $this->cache = [];
        }
        if (!array_key_exists($key, $this->cache)) {
            $this->cache[$key] = $this->getConfigService()->getConfigDao()->getValue($key);
        }
        return $this->cache[$key];
    }
}
