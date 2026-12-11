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
use Doctrine\DBAL\Connection;
use OrangeHRM\Admin\Service\UserService;
use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Service\Assessment\AssessmentToken;
use OrangeHRM\Attendance\Service\ClientIp;
use OrangeHRM\Authentication\Dto\UserCredential;
use OrangeHRM\Authentication\Service\PasswordStrengthService;
use OrangeHRM\Authentication\Utility\PasswordStrengthValidation;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\EmpPicture;
use OrangeHRM\Entity\Employee;
use OrangeHRM\Entity\User;
use OrangeHRM\Entity\UserRole;

/**
 * BR (025): link de cadastro, conferencia de identidade, senha, PIN e selfie.
 *
 * O RH so' gera e manda o link; quem cria senha e PIN e' a pessoa. O banco
 * guarda o hash do token, o hash do PIN e a senha no hash do Orange. A trilha
 * (ohrm_br_access_event) nunca leva senha, PIN nem token.
 */
class AccessService
{
    use EntityManagerHelperTrait;

    private ?AccessSettings $settings = null;

    // ------------------------------------------------------------------
    // Link
    // ------------------------------------------------------------------

    /**
     * @return array{token: string, url: string, expiresAt: string, purpose: string}
     */
    public function issueLink(int $empNumber, ?int $byEmpNumber, bool $onboarding = false): array
    {
        $employee = $this->employee($empNumber);
        if ($employee === null || $employee->getEmployeeTerminationRecord() !== null) {
            throw AccessRuleException::terminated();
        }
        $missing = AccessRules::missingForLink($employee->getSsnNumber(), $employee->getBirthday(), $onboarding);
        if ($missing !== null) {
            throw AccessRuleException::incompleteRecord($missing);
        }
        $conn = $this->conn();
        $now = $this->nowUtc();
        // gerar outro invalida o anterior
        $conn->executeStatement(
            'UPDATE ohrm_br_access_link SET revoked_at = ? WHERE emp_number = ? AND used_at IS NULL AND revoked_at IS NULL',
            [$now->format('Y-m-d H:i:s'), $empNumber]
        );
        $purpose = $onboarding
            ? AccessRules::PURPOSE_ONBOARDING
            : ($this->userFor($empNumber) !== null ? AccessRules::PURPOSE_RESET : AccessRules::PURPOSE_SIGNUP);
        $token = AssessmentToken::generate();
        $expires = (clone $now)->modify('+' . $this->settings()->linkDays() . ' days');
        $conn->insert('ohrm_br_access_link', [
            'emp_number' => $empNumber,
            'token_hash' => AssessmentToken::hash($token),
            'purpose' => $purpose,
            'created_by_emp_number' => $byEmpNumber,
            'created_at' => $now->format('Y-m-d H:i:s'),
            'expires_at' => $expires->format('Y-m-d H:i:s'),
        ]);
        $this->event($empNumber, 'LINK_GERADO', $purpose, $byEmpNumber);
        return [
            'token' => $token,
            'url' => $this->settings()->publicUrl() . '/web/index.php/attendance/brAcesso/' . $token,
            'expiresAt' => $this->local($expires),
            'purpose' => $purpose,
        ];
    }

    public function revokeLinks(int $empNumber, ?int $byEmpNumber): int
    {
        $n = $this->conn()->executeStatement(
            'UPDATE ohrm_br_access_link SET revoked_at = ? WHERE emp_number = ? AND used_at IS NULL AND revoked_at IS NULL',
            [$this->nowUtc()->format('Y-m-d H:i:s'), $empNumber]
        );
        if ($n > 0) {
            $this->event($empNumber, 'LINK_REVOGADO', null, $byEmpNumber);
        }
        return $n;
    }

    /**
     * O link ainda serve? Toda falha volta null (a tela diz uma coisa so').
     */
    public function findOpenLink(string $token): ?array
    {
        if (!AssessmentToken::looksValid($token)) {
            return null;
        }
        $row = $this->conn()->fetchAssociative(
            'SELECT * FROM ohrm_br_access_link WHERE token_hash = ? AND used_at IS NULL AND revoked_at IS NULL
                AND expires_at > ?',
            [AssessmentToken::hash($token), $this->nowUtc()->format('Y-m-d H:i:s')]
        );
        return $row ?: null;
    }

    /**
     * O que a pagina publica mostra antes da conferencia: so' o primeiro nome.
     */
    public function publicState(array $link): array
    {
        $employee = $this->employee((int)$link['emp_number']);
        return [
            'firstName' => $employee ? $employee->getFirstName() : '',
            'purpose' => $link['purpose'],
            'asksBirthday' => !($link['purpose'] === AccessRules::PURPOSE_ONBOARDING
                && $employee !== null && $employee->getBirthday() === null),
            'expiresAt' => $this->local(new DateTime($link['expires_at'], new DateTimeZone('UTC'))),
            'passwordRules' => $this->passwordRulesText((int)$link['emp_number']),
        ];
    }

    /**
     * CPF + nascimento. Errar MAX_IDENTITY_FAILURES vezes mata o link.
     */
    public function checkIdentity(array $link, ?string $cpf, ?string $birthday): Employee
    {
        $employee = $this->employee((int)$link['emp_number']);
        $birthdayOk = $employee !== null && (
            AccessRules::sameDate($birthday, $employee->getBirthday())
            // admitido novo sem nascimento na ficha: so' o CPF
            || ($link['purpose'] === AccessRules::PURPOSE_ONBOARDING && $employee->getBirthday() === null)
        );
        if ($employee !== null && AccessRules::sameCpf($cpf, $employee->getSsnNumber()) && $birthdayOk) {
            return $employee;
        }
        $failed = (int)$link['failed_checks'] + 1;
        $this->conn()->executeStatement(
            'UPDATE ohrm_br_access_link SET failed_checks = ?, revoked_at = IF(? >= ?, ?, revoked_at) WHERE id = ?',
            [$failed, $failed, AccessRules::MAX_IDENTITY_FAILURES, $this->nowUtc()->format('Y-m-d H:i:s'), $link['id']]
        );
        $this->event((int)$link['emp_number'], 'CONFERENCIA_ERRADA', 'tentativa ' . $failed, null);
        throw AccessRuleException::identityMismatch();
    }

    /**
     * Conclui: senha, PIN e selfie. Cria o usuario ESS (usuario = CPF) ou
     * troca a senha de quem ja' tem.
     */
    public function complete(
        array $link,
        ?string $cpf,
        ?string $birthday,
        string $password,
        string $passwordAgain,
        string $pin,
        string $pinAgain,
        ?string $selfieDataUrl
    ): array {
        $employee = $this->checkIdentity($link, $cpf, $birthday);
        $empNumber = $employee->getEmpNumber();

        if ($password !== $passwordAgain) {
            throw AccessRuleException::passwordMismatch();
        }
        // BR (029): funcionario (ESS) usa a regra do app; RH/Admin, a do Orange
        $existing = $this->userFor($empNumber);
        if ($existing === null || $existing->getUserRole()->getName() === 'ESS') {
            $problems = AppPasswordRules::problems($password);
            if ($problems) {
                throw AccessRuleException::passwordWeak('use ' . implode(', ', $problems) . '.');
            }
        } else {
            $this->assertStrongPassword($password);
        }
        if ($pin !== $pinAgain) {
            throw AccessRuleException::pinMismatch();
        }
        PinRules::assertAcceptable($pin, $employee->getBirthday());
        $selfie = $this->decodeSelfie($selfieDataUrl);

        $em = $this->getEntityManager();
        $conn = $this->conn();
        $conn->beginTransaction();
        try {
            $user = $this->userFor($empNumber);
            $username = AccessRules::digits($employee->getSsnNumber());
            if ($user === null) {
                $other = $em->getRepository(User::class)->findOneBy(['userName' => $username, 'deleted' => false]);
                if ($other instanceof User) {
                    throw AccessRuleException::usernameTaken();
                }
                $user = new User();
                $user->setUserName($username);
                $user->setEmployee($employee);
                $user->setUserRole($em->getRepository(UserRole::class)->findOneBy(['name' => 'ESS']));
                $user->setStatus(true);
                $user->setDateEntered(new DateTime());
            } else {
                $user->setStatus(true);
                $user->setDateModified(new DateTime());
            }
            $user->getDecorator()->setNonHashedPassword($password);
            (new UserService())->saveSystemUser($user);

            // BR (029): chave derivada para conferir o PIN sem internet (ver OfflinePinRules)
            $salt = OfflinePinRules::newSalt();
            $conn->executeStatement(
                'INSERT INTO ohrm_br_punch_pin
                    (emp_number, pin_hash, failed_count, locked_until, set_at, offline_salt, offline_key, offline_iterations)
                 VALUES (?, ?, 0, NULL, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE pin_hash = VALUES(pin_hash), failed_count = 0, locked_until = NULL,
                    set_at = VALUES(set_at), offline_salt = VALUES(offline_salt), offline_key = VALUES(offline_key),
                    offline_iterations = VALUES(offline_iterations)',
                [
                    $empNumber,
                    password_hash($pin, PASSWORD_BCRYPT, ['cost' => 10]),
                    $this->nowUtc()->format('Y-m-d H:i:s'),
                    $salt,
                    bin2hex(OfflinePinRules::deriveKey($pin, $salt)),
                    OfflinePinRules::ITERATIONS,
                ]
            );

            if ($selfie !== null) {
                $this->savePicture($employee, $selfie);
            }

            // no onboarding o link segue valendo ate' o RH aprovar a ficha
            if ($link['purpose'] !== AccessRules::PURPOSE_ONBOARDING) {
                $conn->executeStatement(
                    'UPDATE ohrm_br_access_link SET used_at = ? WHERE id = ?',
                    [$this->nowUtc()->format('Y-m-d H:i:s'), $link['id']]
                );
            }
            $this->event(
                $empNumber,
                'CADASTRO_CONCLUIDO',
                json_encode([
                    'finalidade' => $link['purpose'],
                    'usuario' => $user->getUserName(),
                    'selfie_sha256' => $selfie ? hash('sha256', $selfie['bytes']) : null,
                ]),
                null
            );
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
        return ['username' => $user->getUserName(), 'firstName' => $employee->getFirstName()];
    }

    // ------------------------------------------------------------------
    // Tela do RH
    // ------------------------------------------------------------------

    /**
     * Ativos com a situacao de acesso. Filtro por posto (subunidade, com as de
     * baixo) e por nome.
     */
    public function listForHr(?int $subunitId, ?string $search, int $limit, int $offset): array
    {
        $conn = $this->conn();
        $where = 'e.termination_id IS NULL AND e.purged_at IS NULL';
        $params = [];
        $types = [];
        if ($subunitId !== null) {
            $where .= ' AND e.work_station IN (?)';
            $params[] = $this->subunitTree($subunitId);
            $types[] = Connection::PARAM_INT_ARRAY;
        }
        if ($search !== null && trim($search) !== '') {
            $where .= " AND CONCAT_WS(' ', e.emp_firstname, e.emp_lastname) LIKE ?";
            $params[] = '%' . trim($search) . '%';
            $types[] = \PDO::PARAM_STR;
        }
        $total = (int)$conn->fetchOne("SELECT COUNT(*) FROM hs_hr_employee e WHERE $where", $params, $types);
        $rows = $conn->fetchAllAssociative(
            "SELECT e.emp_number, e.emp_firstname, e.emp_lastname, e.emp_ssn_num, e.emp_birthday, e.emp_mobile,
                    COALESCE(NULLIF(e.emp_oth_email, ''), NULLIF(e.emp_work_email, '')) AS email,
                    s.name AS unit,
                    (SELECT u.user_name FROM ohrm_user u WHERE u.emp_number = e.emp_number AND u.deleted = 0 LIMIT 1) AS username,
                    p.pin_hash IS NOT NULL AS has_pin, p.locked_until,
                    (SELECT MAX(l.expires_at) FROM ohrm_br_access_link l WHERE l.emp_number = e.emp_number
                        AND l.used_at IS NULL AND l.revoked_at IS NULL) AS open_expires,
                    (SELECT COUNT(*) FROM ohrm_br_access_link l WHERE l.emp_number = e.emp_number
                        AND l.used_at IS NULL AND l.revoked_at IS NULL AND l.expires_at <= UTC_TIMESTAMP()) AS expired_links
               FROM hs_hr_employee e
               LEFT JOIN ohrm_subunit s ON s.id = e.work_station
               LEFT JOIN ohrm_br_punch_pin p ON p.emp_number = e.emp_number
              WHERE $where
              ORDER BY e.emp_firstname, e.emp_lastname
              LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params,
            $types
        );
        $now = $this->nowUtc();
        $items = [];
        foreach ($rows as $r) {
            $birthday = $r['emp_birthday'] ? new DateTime($r['emp_birthday']) : null;
            $locked = $r['locked_until'] ? new DateTime($r['locked_until'], new DateTimeZone('UTC')) : null;
            $open = $r['open_expires'] ? new DateTime($r['open_expires'], new DateTimeZone('UTC')) : null;
            $missing = AccessRules::missingForLink($r['emp_ssn_num'], $birthday);
            $status = AccessRules::status(
                $r['username'] !== null,
                (bool)$r['has_pin'],
                $locked,
                $open,
                (int)$r['expired_links'] > 0,
                $missing,
                $now
            );
            $items[] = [
                'empNumber' => (int)$r['emp_number'],
                'name' => trim($r['emp_firstname'] . ' ' . $r['emp_lastname']),
                'firstName' => $r['emp_firstname'],
                'unit' => $r['unit'],
                'status' => $status,
                'missing' => $missing,
                'username' => $r['username'],
                'linkExpiresAt' => $open && $open > $now ? $this->local($open) : null,
                'lockedUntil' => $locked && $locked > $now ? $this->local($locked) : null,
                'whatsapp' => AccessRules::whatsappNumber($r['emp_mobile']),
                'mobile' => $r['emp_mobile'],
                'email' => $r['email'],
            ];
        }
        return [$items, $total];
    }

    /**
     * Ativos de um posto (com as unidades de baixo) para gerar em lote.
     *
     * @return int[]
     */
    public function activeInUnit(int $subunitId): array
    {
        return array_map('intval', $this->conn()->fetchFirstColumn(
            'SELECT emp_number FROM hs_hr_employee WHERE termination_id IS NULL AND purged_at IS NULL AND work_station IN (?)',
            [$this->subunitTree($subunitId)],
            [Connection::PARAM_INT_ARRAY]
        ));
    }

    public function contactFor(int $empNumber): array
    {
        $r = $this->conn()->fetchAssociative(
            "SELECT emp_firstname, emp_lastname, emp_mobile,
                    COALESCE(NULLIF(emp_oth_email, ''), NULLIF(emp_work_email, '')) AS email
               FROM hs_hr_employee WHERE emp_number = ?",
            [$empNumber]
        ) ?: [];
        return [
            'firstName' => $r['emp_firstname'] ?? '',
            'name' => trim(($r['emp_firstname'] ?? '') . ' ' . ($r['emp_lastname'] ?? '')),
            'whatsapp' => AccessRules::whatsappNumber($r['emp_mobile'] ?? null),
            'mobile' => $r['emp_mobile'] ?? null,
            'email' => $r['email'] ?? null,
        ];
    }

    public function linkDays(): int
    {
        return $this->settings()->linkDays();
    }

    // ------------------------------------------------------------------
    // Trilha
    // ------------------------------------------------------------------

    public function markLinksUsed(int $empNumber): void
    {
        $this->conn()->executeStatement(
            'UPDATE ohrm_br_access_link SET used_at = ? WHERE emp_number = ? AND used_at IS NULL AND revoked_at IS NULL',
            [$this->nowUtc()->format('Y-m-d H:i:s'), $empNumber]
        );
    }

    public function event(int $empNumber, string $event, ?string $detail, ?int $byEmpNumber): void
    {
        $this->conn()->insert('ohrm_br_access_event', [
            'emp_number' => $empNumber,
            'event' => $event,
            'detail' => $detail === null ? null : mb_substr($detail, 0, 500),
            'by_emp_number' => $byEmpNumber,
            'ip_address' => ClientIp::fromServer(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            'created_at' => $this->nowUtc()->format('Y-m-d H:i:s'),
        ]);
    }

    // ------------------------------------------------------------------

    private function assertStrongPassword(string $password): void
    {
        $credential = new UserCredential('', $password);
        $strength = (new PasswordStrengthValidation())->checkPasswordStrength($credential);
        $service = new PasswordStrengthService();
        $messages = $service->checkPasswordPolicies($credential, $strength);
        if (!empty($messages)) {
            throw AccessRuleException::passwordWeak(implode('; ', array_map(static fn ($m) => rtrim((string)$m, '. '), $messages)) . '.');
        }
    }

    private function passwordRulesText(?int $empNumber = null): string
    {
        $user = $empNumber !== null ? $this->userFor($empNumber) : null;
        if ($user !== null && $user->getUserRole()->getName() !== 'ESS') {
            return 'Pelo menos 8 caracteres, com letra maiuscula, letra minuscula, numero e simbolo (ex.: ! @ #).';
        }
        return 'Pelo menos 8 caracteres, com pelo menos uma letra e um numero.';
    }

    /**
     * @return array{bytes: string, type: string}|null
     */
    private function decodeSelfie(?string $dataUrl): ?array
    {
        if ($dataUrl === null || trim($dataUrl) === '') {
            throw AccessRuleException::selfieRequired();
        }
        if (preg_match('#^data:(image/(?:jpeg|png|webp));base64,(.+)$#s', $dataUrl, $m) !== 1) {
            throw AccessRuleException::selfieRequired();
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || strlen($bytes) < 1000 || strlen($bytes) > 1024 * 1024) {
            throw AccessRuleException::selfieRequired();
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw AccessRuleException::selfieRequired();
        }
        return ['bytes' => $bytes, 'type' => $m[1], 'width' => $info[0], 'height' => $info[1]];
    }

    private function savePicture(Employee $employee, array $selfie): void
    {
        $em = $this->getEntityManager();
        $picture = $em->getRepository(EmpPicture::class)->find($employee->getEmpNumber());
        if (!$picture instanceof EmpPicture) {
            $picture = new EmpPicture();
            $picture->setEmployee($employee);
        }
        $picture->setPicture($selfie['bytes']);
        $picture->setFilename('selfie-cadastro.' . explode('/', $selfie['type'])[1]);
        $picture->setFileType($selfie['type']);
        $picture->setSize((string)strlen($selfie['bytes']));
        $picture->setWidth((string)$selfie['width']);
        $picture->setHeight((string)$selfie['height']);
        $em->persist($picture);
        $em->flush();
    }

    public function userFor(int $empNumber): ?User
    {
        $user = $this->getEntityManager()->getRepository(User::class)
            ->findOneBy(['employee' => $empNumber, 'deleted' => false]);
        return $user instanceof User ? $user : null;
    }

    private function employee(int $empNumber): ?Employee
    {
        $e = $this->getEntityManager()->find(Employee::class, $empNumber);
        return $e instanceof Employee && $e->getPurgedAt() === null ? $e : null;
    }

    /**
     * @return int[]
     */
    private function subunitTree(int $subunitId): array
    {
        $node = $this->conn()->fetchAssociative('SELECT lft, rgt FROM ohrm_subunit WHERE id = ?', [$subunitId]);
        if (!$node) {
            return [$subunitId];
        }
        return array_map('intval', $this->conn()->fetchFirstColumn(
            'SELECT id FROM ohrm_subunit WHERE lft >= ? AND rgt <= ?',
            [$node['lft'], $node['rgt']]
        ));
    }

    private function conn(): Connection
    {
        return $this->getEntityManager()->getConnection();
    }

    private function settings(): AccessSettings
    {
        return $this->settings ??= new AccessSettings();
    }

    private function nowUtc(): DateTime
    {
        return new DateTime('now', new DateTimeZone('UTC'));
    }

    private function local(DateTime $utc): string
    {
        return (clone $utc)->setTimezone(new DateTimeZone('America/Bahia'))->format('d/m/Y H:i');
    }
}
