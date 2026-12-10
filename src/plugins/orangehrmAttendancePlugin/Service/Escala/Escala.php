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

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Uma escala de trabalho do HRR. Tres motores:
 *
 * - CICLO: trabalha N dias e folga M, sem olhar o dia da semana (o 12x36 e'
 *   1 por 1). Em que dia a pessoa cai depende da FASE, que e' uma data em que
 *   ela trabalhou (a data de referencia, guardada na pessoa, nao na escala).
 * - SEMANAL: cada dia da semana tem a sua jornada (comercial, horista,
 *   noturna, 5 dias com folgas fixas). Dia sem jornada e' folga.
 * - NAO_REGISTRA: a pessoa nao bate ponto; nada e' esperado.
 *
 * Dia da semana no padrao ISO: 1 = segunda ... 7 = domingo. A jornada do
 * ciclo fica na chave 0.
 */
final class Escala
{
    public const TIPO_CICLO = 'CICLO';
    public const TIPO_SEMANAL = 'SEMANAL';
    public const TIPO_NAO_REGISTRA = 'NAO_REGISTRA';

    public const TIPOS = [self::TIPO_CICLO, self::TIPO_SEMANAL, self::TIPO_NAO_REGISTRA];

    public const CATEGORIAS = [
        '12X36', 'COMERCIAL', 'HORISTA', 'NOTURNA', 'CINCO_DIAS', 'ESTAGIO', 'SONO', 'NAO_REGISTRA', 'OUTRA',
    ];

    public const DIA_CICLO = 0;

    private ?int $id;
    private string $nome;
    private string $tipo;
    private string $categoria;
    private int $cicloTrabalho;
    private int $cicloFolga;
    private bool $trabalhaFeriado;
    /** @var array<int, Jornada> */
    private array $jornadas;

    /**
     * @param array<int, Jornada> $jornadas chave = dia ISO (1..7) ou 0 no ciclo
     */
    public function __construct(
        ?int $id,
        string $nome,
        string $tipo,
        string $categoria,
        array $jornadas,
        int $cicloTrabalho = 1,
        int $cicloFolga = 1,
        ?bool $trabalhaFeriado = null
    ) {
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException("Tipo de escala invalido: {$tipo}");
        }
        if ($tipo === self::TIPO_CICLO && ($cicloTrabalho < 1 || $cicloFolga < 1)) {
            throw new InvalidArgumentException('O ciclo precisa de ao menos 1 dia de trabalho e 1 de folga');
        }
        if ($tipo === self::TIPO_CICLO && !isset($jornadas[self::DIA_CICLO])) {
            throw new InvalidArgumentException('A escala em ciclo precisa da jornada do dia de trabalho');
        }
        foreach (array_keys($jornadas) as $dia) {
            if ($dia < 0 || $dia > 7) {
                throw new InvalidArgumentException("Dia da semana invalido: {$dia}");
            }
        }
        $this->id = $id;
        $this->nome = $nome;
        $this->tipo = $tipo;
        $this->categoria = $categoria;
        $this->jornadas = $tipo === self::TIPO_NAO_REGISTRA ? [] : $jornadas;
        $this->cicloTrabalho = $cicloTrabalho;
        $this->cicloFolga = $cicloFolga;
        // Plantao nao para no feriado; quem trabalha por dia da semana folga.
        $this->trabalhaFeriado = $trabalhaFeriado ?? ($tipo === self::TIPO_CICLO);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNome(): string
    {
        return $this->nome;
    }

    public function getTipo(): string
    {
        return $this->tipo;
    }

    public function getCategoria(): string
    {
        return $this->categoria;
    }

    public function getCicloTrabalho(): int
    {
        return $this->cicloTrabalho;
    }

    public function getCicloFolga(): int
    {
        return $this->cicloFolga;
    }

    public function trabalhaFeriado(): bool
    {
        return $this->trabalhaFeriado;
    }

    public function registraPonto(): bool
    {
        return $this->tipo !== self::TIPO_NAO_REGISTRA;
    }

    /**
     * @return array<int, Jornada>
     */
    public function getJornadas(): array
    {
        return $this->jornadas;
    }

    /**
     * O que a pessoa deve trabalhar no dia. Null = folga (ou nada a registrar).
     *
     * @param DateTimeInterface|null $referencia na escala em ciclo, um dia em que a pessoa trabalha
     * @throws FaseDesconhecidaException ciclo sem data de referencia
     */
    public function jornadaDoDia(DateTimeInterface $dia, ?DateTimeInterface $referencia, bool $feriado = false): ?Jornada
    {
        if ($this->tipo === self::TIPO_NAO_REGISTRA) {
            return null;
        }
        if ($feriado && !$this->trabalhaFeriado) {
            return null;
        }
        if ($this->tipo === self::TIPO_CICLO) {
            if ($referencia === null) {
                throw new FaseDesconhecidaException($this->nome);
            }
            return $this->trabalhaNoCiclo($dia, $referencia) ? $this->jornadas[self::DIA_CICLO] : null;
        }
        return $this->jornadas[(int)$dia->format('N')] ?? null;
    }

    /**
     * No ciclo N x M: conta os dias desde a referencia; a posicao no ciclo
     * (resto da divisao por N+M) menor que N e' dia de trabalho. Funciona
     * para datas antes da referencia tambem.
     */
    public function trabalhaNoCiclo(DateTimeInterface $dia, DateTimeInterface $referencia): bool
    {
        $tamanho = $this->cicloTrabalho + $this->cicloFolga;
        $dias = self::diasEntre($referencia, $dia);
        $posicao = (($dias % $tamanho) + $tamanho) % $tamanho;
        return $posicao < $this->cicloTrabalho;
    }

    /**
     * Dias de calendario entre duas datas (ignora a hora e o horario de verao).
     */
    public static function diasEntre(DateTimeInterface $de, DateTimeInterface $ate): int
    {
        $a = new DateTimeImmutable($de->format('Y-m-d') . ' 00:00:00', new \DateTimeZone('UTC'));
        $b = new DateTimeImmutable($ate->format('Y-m-d') . ' 00:00:00', new \DateTimeZone('UTC'));
        return intdiv($b->getTimestamp() - $a->getTimestamp(), 86400);
    }

    /**
     * Horas por semana, para conferir a escala (44h no comercial; 12x36
     * da 42h em media).
     */
    public function minutosPorSemana(): int
    {
        if ($this->tipo === self::TIPO_NAO_REGISTRA) {
            return 0;
        }
        if ($this->tipo === self::TIPO_CICLO) {
            $tamanho = $this->cicloTrabalho + $this->cicloFolga;
            return (int)round($this->jornadas[self::DIA_CICLO]->previstaMinutos() * $this->cicloTrabalho * 7 / $tamanho);
        }
        $total = 0;
        foreach ($this->jornadas as $j) {
            $total += $j->previstaMinutos();
        }
        return $total;
    }
}
