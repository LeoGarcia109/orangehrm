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

namespace OrangeHRM\Attendance\Service\Escala;

use InvalidArgumentException;

/**
 * A jornada de um dia: os periodos de trabalho, com o intervalo entre eles.
 *
 * Os horarios sao guardados em minutos contados da meia-noite do dia em que a
 * jornada comeca. Uma jornada que atravessa a meia-noite (18:00 as 06:00)
 * continua contando: 18:00 = 1080, 00:00 = 1440, 06:00 = 1800. Assim o
 * plantao noturno pertence inteiro ao dia em que comecou, como na Solides.
 */
final class Jornada
{
    /** @var array<int, array{0:int, 1:int}> */
    private array $periodos;

    /**
     * @param array<int, array{0:int, 1:int}> $periodos minutos ja normalizados (crescentes)
     */
    private function __construct(array $periodos)
    {
        $this->periodos = $periodos;
    }

    /**
     * @param string[] $horarios ['06:00', '12:00', '13:00', '18:00'] - entrada, saida, entrada, saida
     */
    public static function deHorarios(array $horarios): self
    {
        $horarios = array_values(array_filter($horarios, fn ($h) => $h !== null && $h !== ''));
        if (count($horarios) === 0 || count($horarios) % 2 !== 0) {
            throw new InvalidArgumentException('A jornada precisa de pares entrada/saida');
        }
        $minutos = [];
        $anterior = null;
        $base = 0;
        foreach ($horarios as $h) {
            $m = self::minutosDoHorario($h);
            // Cada horario vem depois do anterior; se o relogio "volta", passou a meia-noite.
            if ($anterior !== null && $m + $base <= $anterior) {
                $base += 1440;
            }
            $minutos[] = $m + $base;
            $anterior = $m + $base;
        }
        $periodos = [];
        for ($i = 0; $i < count($minutos); $i += 2) {
            $periodos[] = [$minutos[$i], $minutos[$i + 1]];
        }
        if ($periodos[count($periodos) - 1][1] - $periodos[0][0] > 1440) {
            throw new InvalidArgumentException('A jornada nao pode passar de 24 horas');
        }
        return new self($periodos);
    }

    public static function minutosDoHorario(string $hhmm): int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($hhmm), $m) !== 1
            || (int)$m[1] > 23 || (int)$m[2] > 59
        ) {
            throw new InvalidArgumentException("Horario invalido: {$hhmm}");
        }
        return (int)$m[1] * 60 + (int)$m[2];
    }

    public static function horarioDosMinutos(int $minutos): string
    {
        $minutos = (($minutos % 1440) + 1440) % 1440;
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    /**
     * @return array<int, array{0:int, 1:int}>
     */
    public function periodos(): array
    {
        return $this->periodos;
    }

    /**
     * Horas previstas do dia (o que a pessoa deve), sem o intervalo.
     */
    public function previstaMinutos(): int
    {
        $total = 0;
        foreach ($this->periodos as [$ini, $fim]) {
            $total += $fim - $ini;
        }
        return $total;
    }

    public function entrada(): int
    {
        return $this->periodos[0][0];
    }

    public function saida(): int
    {
        return $this->periodos[count($this->periodos) - 1][1];
    }

    public function atravessaMeiaNoite(): bool
    {
        return $this->saida() > 1440;
    }

    /**
     * @return string[] os horarios no relogio, como foram cadastrados
     */
    public function horarios(): array
    {
        $out = [];
        foreach ($this->periodos as [$ini, $fim]) {
            $out[] = self::horarioDosMinutos($ini);
            $out[] = self::horarioDosMinutos($fim);
        }
        return $out;
    }

    /**
     * "06:00-12:00 / 13:00-18:00"
     */
    public function resumo(): string
    {
        $partes = [];
        foreach ($this->periodos as [$ini, $fim]) {
            $partes[] = self::horarioDosMinutos($ini) . '-' . self::horarioDosMinutos($fim);
        }
        return implode(' / ', $partes);
    }
}
