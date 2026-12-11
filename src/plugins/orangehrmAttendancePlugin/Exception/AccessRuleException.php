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
 * BR (025): acesso ao app e PIN. Mensagens em portugues: a tela mostra a do
 * servidor. Nenhuma mensagem diz qual dos dados conferidos esta errado.
 */
class AccessRuleException extends AttendanceServiceException
{
    public const PIN_WRONG = 'PIN_WRONG';
    public const PIN_LOCKED = 'PIN_LOCKED';
    public const PIN_MISSING = 'PIN_MISSING';

    private ?string $kind = null;

    public static function pinFormat(): self
    {
        return new self('O PIN tem que ter 6 numeros.');
    }

    public static function pinObvious(): self
    {
        return new self('Esse PIN e facil de adivinhar (sequencia, repeticao ou data de nascimento). Escolha outro.');
    }

    public static function pinMismatch(): self
    {
        return new self('Os dois PINs digitados nao sao iguais.');
    }

    public static function pinRequired(): self
    {
        return self::kind('Digite o seu PIN de 6 numeros para bater o ponto.', self::PIN_MISSING);
    }

    public static function pinNotSet(): self
    {
        return self::kind('Voce ainda nao tem PIN. Peca ao RH o link de cadastro.', self::PIN_MISSING);
    }

    public static function pinWrong(int $left): self
    {
        return self::kind(
            $left > 0
                ? sprintf('PIN errado. Mais %d tentativa(s) antes de travar.', $left)
                : 'PIN errado.',
            self::PIN_WRONG
        );
    }

    public static function pinLocked(string $until): self
    {
        return self::kind(sprintf('Batida travada por PIN errado. Tente de novo depois das %s.', $until), self::PIN_LOCKED);
    }

    public static function pinOfflineInvalid(): self
    {
        return self::kind('A batida feita sem internet veio sem a conferencia do PIN. Bata de novo.', self::PIN_WRONG);
    }

    public static function identityMismatch(): self
    {
        return new self('CPF ou data de nascimento nao conferem com a sua ficha.');
    }

    public static function passwordMismatch(): self
    {
        return new self('As duas senhas digitadas nao sao iguais.');
    }

    public static function passwordWeak(string $detail): self
    {
        return new self('Senha fraca: ' . $detail);
    }

    public static function selfieRequired(): self
    {
        return new self('Tire a selfie para terminar o cadastro.');
    }

    public static function incompleteRecord(string $what): self
    {
        return new self('A ficha nao tem ' . $what . '. Complete a ficha antes de gerar o link.');
    }

    public static function terminated(): self
    {
        return new self('Funcionario desligado nao recebe link.');
    }

    public static function usernameTaken(): self
    {
        return new self('Ja existe outro usuario com este CPF. Fale com o RH.');
    }

    public function getKind(): ?string
    {
        return $this->kind;
    }

    private static function kind(string $message, string $kind): self
    {
        $e = new self($message);
        $e->kind = $kind;
        return $e;
    }
}
