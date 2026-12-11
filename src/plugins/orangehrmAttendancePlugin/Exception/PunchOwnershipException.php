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

namespace OrangeHRM\Attendance\Exception;

/**
 * BR (023): batida e' do funcionario. Quem nao e' o dono nao cria, nao muda e
 * nao apaga; corrigir e' pedido do proprio funcionario que o RH aprova.
 *
 * A API transforma em 403 (dono/papel) ou 400 (horario). Mensagens em
 * portugues: a tela mostra a mensagem do servidor.
 */
class PunchOwnershipException extends AttendanceServiceException
{
    public const FORBIDDEN = 403;
    public const INVALID = 400;

    private int $kind = self::INVALID;

    public static function notTheOwner(): self
    {
        return self::forbidden(
            'So o proprio funcionario mexe na batida dele. Para corrigir, ele pede a correcao e o RH aprova.'
        );
    }

    public static function onlyOwnerRequests(): self
    {
        return self::forbidden('So o proprio funcionario pede correcao da batida dele.');
    }

    public static function notAnApprover(): self
    {
        return self::forbidden('So o RH ou o Admin aprova ou recusa pedido de correcao e pendencia de ponto.');
    }

    public static function ownRequest(): self
    {
        return self::forbidden('Ninguem decide o proprio pedido de correcao.');
    }

    public static function noTimeGiven(): self
    {
        return new self('Informe o horario certo da entrada ou da saida.');
    }

    public static function missingPunchNeedsIn(): self
    {
        return new self('Para incluir uma batida que faltou, informe pelo menos a entrada.');
    }

    public static function inTheFuture(): self
    {
        return new self('O horario pedido ainda nao chegou.');
    }

    public static function outBeforeIn(): self
    {
        return new self('A saida tem que ser depois da entrada.');
    }

    public static function tooOld(int $days): self
    {
        return new self(sprintf('So da para pedir correcao dos ultimos %d dias. Fale com o RH.', $days));
    }

    public static function alreadyPending(): self
    {
        return new self('Ja existe um pedido de correcao esperando o RH para esta batida.');
    }

    public static function alreadyDecided(string $status): self
    {
        return new self(sprintf('Este pedido ja foi decidido (%s).', $status));
    }

    public static function rejectNeedsNote(): self
    {
        return new self('Escreva o motivo: e o que o funcionario vai ler.');
    }

    public static function monthlyLimit(int $max): self
    {
        return new self(sprintf('Voce ja fez %d correcao(oes) de ponto este mes, o limite. Fale com o RH.', $max));
    }

    public static function overlaps(): self
    {
        return new self('O horario pedido cruza com outra batida do mesmo funcionario.');
    }

    public function isForbidden(): bool
    {
        return $this->kind === self::FORBIDDEN;
    }

    private static function forbidden(string $message): self
    {
        $e = new self($message);
        $e->kind = self::FORBIDDEN;
        return $e;
    }
}
