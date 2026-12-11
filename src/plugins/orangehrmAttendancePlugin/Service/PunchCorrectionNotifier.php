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

use DateTime;
use DateTimeZone;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\Announcement;
use OrangeHRM\Entity\AttendanceRetification;
use OrangeHRM\Entity\Employee;
use Throwable;

/**
 * BR (024): avisos do pedido de correcao de ponto na caixa de entrada do
 * Orange (comunicado individual, migracao 010), com botao para a tela.
 *
 * - Pedido novo: cada usuario ativo de papel RH ou Admin (quem decide),
 *   menos quem pediu.
 * - Pedido decidido: o funcionario.
 *
 * Aviso e' cortesia: se falhar, o pedido e a decisao continuam valendo
 * (nada aqui derruba a requisicao).
 */
class PunchCorrectionNotifier
{
    use EntityManagerHelperTrait;

    public const LINK = '/attendance/brPunchCorrections';
    private const EXPIRES_DAYS = 30;

    /**
     * BR (029): correcao nova entra na hora; RH e Admin recebem UM aviso por
     * dia (resumo), atualizado a cada correcao e de novo "nao lido".
     */
    public function notifyNewRequest(AttendanceRetification $r): int
    {
        try {
            $name = $this->fullName($r->getEmployee());
            $local = new DateTime('now', new DateTimeZone('America/Bahia'));
            $prefix = 'Ponto: correcoes feitas pelos funcionarios em ' . $local->format('d/m');
            $line = sprintf(
                '- %s %s: %s %s (%s)',
                $local->format('H:i'),
                $name,
                $r->getKind() === AttendanceRetification::KIND_ADD ? 'incluiu' : 'corrigiu',
                $this->describe($r),
                mb_substr($r->getReason(), 0, 80)
            );
            $conn = $this->getEntityManager()->getConnection();
            $sent = 0;
            foreach ($this->approverEmpNumbers() as $empNumber) {
                if ($empNumber === $r->getEmployee()->getEmpNumber()) {
                    continue;
                }
                $row = $conn->fetchAssociative(
                    'SELECT id, body FROM ohrm_br_announcement
                      WHERE scope = ? AND employee_id = ? AND br_link = ? AND title LIKE ?
                      ORDER BY id DESC LIMIT 1',
                    [AnnouncementAudience::SCOPE_EMPLOYEE, $empNumber, self::LINK, $prefix . '%']
                );
                if ($row) {
                    $lines = array_values(array_filter(explode("\n", (string)$row['body']), static fn ($l) => str_starts_with($l, '- ')));
                    $lines[] = $line;
                    $count = count($lines);
                    $conn->update('ohrm_br_announcement', [
                        'title' => mb_substr(sprintf('%s (%d)', $prefix, $count), 0, 150),
                        'body' => $this->summaryBody(array_slice($lines, -30), $count),
                    ], ['id' => $row['id']]);
                    // volta a aparecer como nao lido
                    $conn->delete('ohrm_br_announcement_receipt', ['announcement_id' => $row['id'], 'employee_id' => $empNumber]);
                } else {
                    $this->send($empNumber, $prefix . ' (1)', $this->summaryBody([$line], 1));
                }
                $sent++;
            }
            $this->getEntityManager()->flush();
            return $sent;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * BR (029): o RH/Admin contestou -- avisa o funcionario.
     */
    public function notifyContest(AttendanceRetification $r): bool
    {
        try {
            $this->send(
                $r->getEmployee()->getEmpNumber(),
                'Ponto: o RH esta em desacordo com uma correcao sua',
                $this->describe($r) . "\nMotivo: " . $r->getContestNote()
                    . "\n\nA batida continua como voce deixou. Se estiver errada, corrija de novo em Ponto > Pedidos de correcao."
            );
            $this->getEntityManager()->flush();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function summaryBody(array $lines, int $count): string
    {
        return sprintf("%d correcao(oes) de ponto feitas hoje pelos proprios funcionarios (ja valem):\n", $count)
            . implode("\n", $lines)
            . "\n\nSe discordar de alguma, abra Ponto > Pedidos de correcao e marque \"Em desacordo\".";
    }

    public function notifyDecision(AttendanceRetification $r): bool
    {
        try {
            $approved = $r->getStatus() === AttendanceRetification::STATUS_APPROVED;
            $title = $approved
                ? 'Ponto: seu pedido de correcao foi aprovado'
                : 'Ponto: seu pedido de correcao foi recusado';
            $body = $this->describe($r);
            if ($r->getDecisionNote()) {
                $body .= "\n" . ($approved ? 'Observacao do RH: ' : 'Motivo da recusa: ') . $r->getDecisionNote();
            }
            if (!$approved) {
                $body .= "\n\nSe precisar, faca um pedido novo com o horario certo.";
            }
            $this->send($r->getEmployee()->getEmpNumber(), $title, $body);
            $this->getEntityManager()->flush();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Usuarios ativos de papel RH ou Admin, com ficha de funcionario ativa.
     *
     * @return int[]
     */
    public function approverEmpNumbers(): array
    {
        $rows = $this->getEntityManager()->getConnection()->executeQuery(
            'SELECT DISTINCT u.emp_number
               FROM ohrm_user u
               JOIN ohrm_user_role r ON r.id = u.user_role_id
               JOIN hs_hr_employee e ON e.emp_number = u.emp_number
              WHERE u.deleted = 0 AND u.status = 1
                AND e.termination_id IS NULL AND e.purged_at IS NULL
                AND r.name IN (?)',
            [PunchOwnershipRules::APPROVER_ROLES],
            [\Doctrine\DBAL\Connection::PARAM_STR_ARRAY]
        )->fetchFirstColumn();
        return array_map('intval', $rows);
    }

    private function send(int $empNumber, string $title, string $body): void
    {
        $employee = $this->getEntityManager()->find(Employee::class, $empNumber);
        if (!$employee instanceof Employee) {
            return;
        }
        $a = new Announcement();
        $a->setTitle(mb_substr($title, 0, 150));
        $a->setBody($body);
        $a->setScope(AnnouncementAudience::SCOPE_EMPLOYEE);
        $a->setEmployee($employee);
        $a->setExpiresAt((new DateTime())->modify('+' . self::EXPIRES_DAYS . ' days'));
        $a->setBrLink(self::LINK);
        $this->getEntityManager()->persist($a);
    }

    private function describe(AttendanceRetification $r): string
    {
        $fmt = static fn (?\DateTimeInterface $t) => $t ? $t->format('d/m/Y H:i') : null;
        $parts = [];
        if ($r->getRectifiedPunchInUserTime()) {
            $parts[] = 'entrada ' . $fmt($r->getRectifiedPunchInUserTime());
        }
        if ($r->getRectifiedPunchOutUserTime()) {
            $parts[] = 'saida ' . $fmt($r->getRectifiedPunchOutUserTime());
        }
        return sprintf('Correcao %d: %s.', $r->getId(), implode(', ', $parts));
    }

    private function fullName(Employee $e): string
    {
        return trim($e->getFirstName() . ' ' . $e->getLastName());
    }
}
