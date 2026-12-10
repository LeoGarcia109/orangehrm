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
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Entity\AttendanceAuditLog;
use OrangeHRM\Entity\AttendanceRecord;

/**
 * BR: guarda e le a foto da batida.
 *
 * Onde: no disco do volume do container, em attendance.br.photo.dir
 * (padrao /var/www/html/data/fotos-ponto/AAAA/MM/). O banco guarda o caminho,
 * o SHA-256 e a assinatura HMAC (PunchPhotoRules::signature).
 *
 * Por que disco e nao banco: ~270 pessoas x ~2,5 batidas x 30 dias x ~40 KB
 * da' ~800 MB por mes. No banco, cada backup antes de migracao (hoje ~400 KB)
 * passaria a carregar gigas, e a foto nao precisa de transacao -- a prova de
 * que e' a foto daquela batida esta' na assinatura, que fica no banco. A
 * pasta "data" ja' e' bloqueada pelo .htaccess da raiz e ganha um .htaccess
 * proprio negando tudo: a foto so' sai pelo controlador, que confere quem pede.
 */
class PunchPhotoService
{
    use EntityManagerHelperTrait;
    use ConfigServiceTrait;

    private const SECRET_KEY = 'attendance.br.signature_secret';

    private PunchRuleSettings $settings;

    public function __construct(?PunchRuleSettings $settings = null)
    {
        $this->settings = $settings ?? new PunchRuleSettings();
    }

    /**
     * @param array{content: string, mime: string} $photo de PunchPhotoRules::decode()
     */
    public function store(AttendanceRecord $record, string $punch, array $photo): void
    {
        $sha = hash('sha256', $photo['content']);
        $signature = PunchPhotoRules::signature($record->getId(), $punch, $sha, $this->secret());
        $relative = sprintf(
            '%s/%d-%s-%s.%s',
            gmdate('Y/m'),
            $record->getId(),
            $punch,
            substr($sha, 0, 12),
            PunchPhotoRules::extension($photo['mime'])
        );
        $base = $this->settings->photoDir();
        $path = $base . '/' . $relative;

        $this->ensureDirectory($base, dirname($path));
        if (@file_put_contents($path, $photo['content'], LOCK_EX) === false) {
            throw PunchRuleException::photoNotStored();
        }
        @chmod($path, 0640);

        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO ohrm_br_punch_photo
                (attendance_record_id, employee_id, punch, file_path, mime_type, file_size, sha256, signature)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), mime_type = VALUES(mime_type),
                file_size = VALUES(file_size), sha256 = VALUES(sha256), signature = VALUES(signature),
                created_at = CURRENT_TIMESTAMP',
            [
                $record->getId(),
                $record->getEmployee()->getEmpNumber(),
                $punch,
                $relative,
                $photo['mime'],
                strlen($photo['content']),
                $sha,
                $signature,
            ]
        );

        (new AttendanceAuditService($this->getEntityManager()))->logBr(
            $record,
            AttendanceAuditLog::ACTION_PHOTO,
            $punch,
            null,
            $sha,
            sprintf('Foto da %s (%d KB)', $punch === 'IN' ? 'entrada' : 'saida', (int)ceil(strlen($photo['content']) / 1024))
        );
    }

    public function find(int $recordId, string $punch): ?array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT * FROM ohrm_br_punch_photo WHERE attendance_record_id = ? AND punch = ?',
            [$recordId, $punch]
        );
        return $row ?: null;
    }

    /**
     * @param int[] $recordIds
     * @return array<int, array<string, array>> recordId => punch => [id, integrity]
     */
    public function forRecords(array $recordIds, bool $checkIntegrity = false): array
    {
        if (empty($recordIds)) {
            return [];
        }
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT * FROM ohrm_br_punch_photo WHERE attendance_record_id IN ('
            . implode(',', array_map('intval', $recordIds)) . ')'
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['attendance_record_id']][$row['punch']] = [
                'id' => (int)$row['id'],
                'integrity' => $checkIntegrity ? $this->integrity($row) : null,
            ];
        }
        return $map;
    }

    /**
     * Conteudo do arquivo, ou null se sumiu do disco.
     */
    public function read(array $row): ?string
    {
        $base = realpath($this->settings->photoDir());
        $path = realpath($this->settings->photoDir() . '/' . $row['file_path']);
        if ($base === false || $path === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $content = @file_get_contents($path);
        return $content === false ? null : $content;
    }

    /**
     * @return string integra | violada | ausente
     */
    public function integrity(array $row): string
    {
        return PunchPhotoRules::integrity(
            $this->read($row),
            (int)$row['attendance_record_id'],
            $row['punch'],
            $row['sha256'],
            $row['signature'],
            $this->secret()
        );
    }

    private function ensureDirectory(string $base, string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw PunchRuleException::photoNotStored();
        }
        // A pasta fica dentro da raiz do Apache: nega acesso direto mesmo se
        // alguem mudar o .htaccess da raiz.
        $guard = $base . '/.htaccess';
        if (!file_exists($guard)) {
            @file_put_contents($guard, "Require all denied\n");
        }
    }

    private function secret(): string
    {
        return (string)$this->getConfigService()->getConfigDao()->getValue(self::SECRET_KEY);
    }
}
