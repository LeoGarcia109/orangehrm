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

use DateTimeInterface;
use OrangeHRM\Attendance\Exception\PunchOwnershipException;

/**
 * BR (023, regra do HRR de 10/12/2026): so' o proprio funcionario cria, muda
 * ou apaga batida dele -- nem RH, nem Admin, nem gestor -- para a empresa nao
 * ser acusada de fraude de ponto. Batida esquecida ou errada vira pedido de
 * correcao do funcionario; so' o RH ou o Admin decide (nunca gestor nem
 * Supervisor), e ninguem decide o proprio pedido. Aprovar aplica o que o funcionario pediu, sem
 * mudar nada.
 *
 * Sem banco nem framework: a API chama, o teste exercita.
 */
final class PunchOwnershipRules
{
    public const APPROVER_ROLES = ['RH', 'Admin'];

    /**
     * Quem decide pedido de correcao e pendencia fora da cerca: RH e Admin.
     * O "so' os 3 do RH" do Ruan (resposta 22) tirava chefe de pista, gestor e
     * Supervisor -- nao o Admin (Leandro, 10/12/2026).
     */

    public static function isOwner(int $authEmpNumber, int $ownerEmpNumber): bool
    {
        return $authEmpNumber > 0 && $authEmpNumber === $ownerEmpNumber;
    }

    /**
     * Criar, mudar ou apagar uma batida.
     */
    public static function assertMayWrite(int $authEmpNumber, int $ownerEmpNumber): void
    {
        if (!self::isOwner($authEmpNumber, $ownerEmpNumber)) {
            throw PunchOwnershipException::notTheOwner();
        }
    }

    public static function assertMayRequest(int $authEmpNumber, int $ownerEmpNumber): void
    {
        if (!self::isOwner($authEmpNumber, $ownerEmpNumber)) {
            throw PunchOwnershipException::onlyOwnerRequests();
        }
    }

    public static function isApprover(string $roleName): bool
    {
        return in_array($roleName, self::APPROVER_ROLES, true);
    }

    public static function assertMayDecide(string $roleName, int $authEmpNumber, int $requesterEmpNumber): void
    {
        if (!self::isApprover($roleName)) {
            throw PunchOwnershipException::notAnApprover();
        }
        if ($authEmpNumber === $requesterEmpNumber) {
            throw PunchOwnershipException::ownRequest();
        }
    }

    /**
     * Horarios pedidos. Sem batida (a que faltou inteira), a entrada e' obrigatoria.
     * $maxDaysBack vem de PunchRuleSettings::correctionMaxDays(); 0 = sem limite.
     */
    public static function assertRequestedTimes(
        ?DateTimeInterface $in,
        ?DateTimeInterface $out,
        DateTimeInterface $now,
        bool $hasRecord,
        int $maxDaysBack = 60
    ): void {
        if ($in === null && $out === null) {
            throw PunchOwnershipException::noTimeGiven();
        }
        if (!$hasRecord && $in === null) {
            throw PunchOwnershipException::missingPunchNeedsIn();
        }
        foreach ([$in, $out] as $t) {
            if ($t === null) {
                continue;
            }
            if ($t->getTimestamp() > $now->getTimestamp()) {
                throw PunchOwnershipException::inTheFuture();
            }
            // 0 = sem limite (attendance.br.correction.max_days, tela Regras da batida)
            if ($maxDaysBack > 0 && $now->getTimestamp() - $t->getTimestamp() > $maxDaysBack * 86400) {
                throw PunchOwnershipException::tooOld($maxDaysBack);
            }
        }
        if ($in !== null && $out !== null && $out->getTimestamp() <= $in->getTimestamp()) {
            throw PunchOwnershipException::outBeforeIn();
        }
    }

    /**
     * BR (029): limite de correcoes por mes (0 = sem limite), configuravel.
     */
    public static function assertMonthlyLimit(int $alreadyThisMonth, int $maxPerMonth): void
    {
        if ($maxPerMonth > 0 && $alreadyThisMonth >= $maxPerMonth) {
            throw PunchOwnershipException::monthlyLimit($maxPerMonth);
        }
    }

    public static function assertRejectNote(?string $note): void
    {
        if ($note === null || trim($note) === '') {
            throw PunchOwnershipException::rejectNeedsNote();
        }
    }
}
