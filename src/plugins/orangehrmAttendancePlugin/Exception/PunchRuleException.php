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
 * BR: recusas da foto, da cerca por pessoa e das pendencias de ponto.
 *
 * Herda de AttendanceServiceException para cair no mesmo tratamento das APIs
 * de ponto (vira 400 com a mensagem). As mensagens ja' saem em portugues: a
 * pagina mobile mostra a mensagem do servidor quando nao a reconhece.
 */
class PunchRuleException extends AttendanceServiceException
{
    public static function photoRequired(): self
    {
        return new self('Foto obrigatoria: tire a foto antes de bater o ponto.');
    }

    public static function photoInvalid(): self
    {
        return new self('A foto enviada nao e uma imagem JPEG, PNG ou WebP valida.');
    }

    public static function photoTooLarge(int $maxKb): self
    {
        return new self(sprintf('A foto passou de %d KB. Tire de novo.', $maxKb));
    }

    public static function photoNotStored(): self
    {
        return new self('Nao foi possivel guardar a foto da batida. Tente de novo ou avise o RH.');
    }

    public static function gpsSuspicious(): self
    {
        return new self(
            'Localizacao suspeita: desligue aplicativos de localizacao falsa e tente de novo.'
        );
    }

    public static function pendencyAlreadyDecided(string $status): self
    {
        return new self(sprintf('Esta pendencia ja foi decidida (%s).', $status));
    }

    public static function pendencyRejectionNeedsNote(): self
    {
        return new self('Para recusar, escreva a observacao: ela e o que o funcionario vai ler.');
    }

    public static function pendencyOwnDecision(): self
    {
        return new self('Ninguem aprova a propria batida: quem decide e o gestor ou o RH.');
    }

    public static function justificationUnknown(string $code): self
    {
        return new self(sprintf('Justificativa desconhecida: %s.', $code));
    }

    public static function justificationManagerOnly(): self
    {
        return new self('"Em servico" so pode ser usada pelo gestor.');
    }

    public static function justificationNeedsNote(): self
    {
        return new self('Esta justificativa exige observacao.');
    }

    public static function justificationNotOwner(): self
    {
        return new self('So o proprio funcionario justifica a batida dele; o gestor justifica ao decidir.');
    }

    public static function settingInvalid(string $key, string $value): self
    {
        return new self(sprintf('Valor invalido para %s: %s.', $key, $value));
    }
}
