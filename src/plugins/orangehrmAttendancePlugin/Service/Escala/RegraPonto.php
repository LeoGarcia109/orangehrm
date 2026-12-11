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
 * A regra de ponto vigente para todos (na Solides: "Regra de Ponto - 2023").
 * Os valores padrao sao os dela. Tudo em minutos.
 */
final class RegraPonto
{
    /** Campo => valor padrao (o da Solides). */
    public const PADRAO = [
        'nome' => 'Regra de Ponto - 2023',
        'toleranciaMin' => 5,
        'diaFechamento' => 19,
        'noturnaInicio' => '22:00',
        'noturnaFim' => '05:00',
        'noturnaFicta' => true,
        'jornadaMaximaMin' => 720,
        'interjornadaMin' => 660,
        'intervaloMinimoMin' => 60,
        'bhValidadeMeses' => 6,
        'heAtiva' => false,
        'heFase1Pct' => 50,
        'heFase2Pct' => 50,
        'heExcedentePct' => 100,
        'alertaHeDiaMin' => 120,
        'alertaHeSemanaMin' => 600,
        'alertaSaldoNegativoMin' => 120,
        // 030: o alerta de saldo negativo no dia foi descartado pelo RH (11/12/2026)
        'alertaSaldoNegativoAtivo' => false,
        // 030: o dia em que o banco de horas passa a contar no Orange (a vespera
        // da troca da Solides). null = ainda nao definido: as telas contam do
        // inicio do mes do ponto atual e o fechamento nao pode ser registrado.
        'bhInicio' => null,
        // 030: o que acontece com o credito que passou da validade.
        //   MANTER - continua no saldo, marcado como vencido (e' o primeiro a ser
        //            usado: compensacao ou hora extra paga). Padrao.
        //   ZERAR  - sai do saldo no mes seguinte ao da validade (fica listado como perdido).
        'bhVencimento' => 'MANTER',
    ];

    public const VENCIMENTO_MANTER = 'MANTER';
    public const VENCIMENTO_ZERAR = 'ZERAR';

    /** @var array<string, mixed> */
    private array $v;

    /**
     * @param array<string, mixed> $valores so os que mudam do padrao
     */
    public function __construct(array $valores = [])
    {
        $desconhecidos = array_diff(array_keys($valores), array_keys(self::PADRAO));
        if ($desconhecidos !== []) {
            throw new InvalidArgumentException('Campo da regra desconhecido: ' . implode(', ', $desconhecidos));
        }
        $v = array_merge(self::PADRAO, $valores);
        if ($v['diaFechamento'] < 1 || $v['diaFechamento'] > 28) {
            throw new InvalidArgumentException('O fechamento vai do dia 1 ao 28');
        }
        if ($v['toleranciaMin'] < 0 || $v['toleranciaMin'] > 60) {
            throw new InvalidArgumentException('Tolerancia entre 0 e 60 minutos');
        }
        if ($v['bhValidadeMeses'] < 1 || $v['bhValidadeMeses'] > 24) {
            throw new InvalidArgumentException('Validade do banco de horas entre 1 e 24 meses');
        }
        if (!in_array($v['bhVencimento'], [self::VENCIMENTO_MANTER, self::VENCIMENTO_ZERAR], true)) {
            throw new InvalidArgumentException('Credito vencido: MANTER ou ZERAR');
        }
        if ($v['bhInicio'] === '') {
            $v['bhInicio'] = null;
        }
        if ($v['bhInicio'] !== null) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$v['bhInicio']);
            if ($d === false || $d->format('Y-m-d') !== $v['bhInicio']) {
                throw new InvalidArgumentException('Inicio do banco de horas: data invalida');
            }
        }
        Jornada::minutosDoHorario($v['noturnaInicio']);
        Jornada::minutosDoHorario($v['noturnaFim']);
        $this->v = $v;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->v;
    }

    public function get(string $campo)
    {
        return $this->v[$campo];
    }

    public function toleranciaMin(): int
    {
        return (int)$this->v['toleranciaMin'];
    }

    public function diaFechamento(): int
    {
        return (int)$this->v['diaFechamento'];
    }

    public function noturnaInicioMin(): int
    {
        return Jornada::minutosDoHorario($this->v['noturnaInicio']);
    }

    public function noturnaFimMin(): int
    {
        return Jornada::minutosDoHorario($this->v['noturnaFim']);
    }

    public function noturnaFicta(): bool
    {
        return (bool)$this->v['noturnaFicta'];
    }

    public function bhInicio(): ?string
    {
        return $this->v['bhInicio'];
    }

    public function bhVencimento(): string
    {
        return (string)$this->v['bhVencimento'];
    }

    /**
     * O periodo (mes do ponto) que contem o dia. Com fechamento no dia 19:
     * 20/11 a 19/12 - quem bate no dia 20 ja esta no mes seguinte.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} [inicio, fim]
     */
    public function periodoDe(DateTimeInterface $dia): array
    {
        $d = new DateTimeImmutable($dia->format('Y-m-d'));
        $f = $this->diaFechamento();
        $ano = (int)$d->format('Y');
        $mes = (int)$d->format('n');
        if ((int)$d->format('j') > $f) {
            $mes++;
            if ($mes === 13) {
                $mes = 1;
                $ano++;
            }
        }
        $fim = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, $mes, $f));
        // O fechamento vai ate o dia 28, que existe em todo mes: "-1 month" nao escorrega.
        $inicio = $fim->modify('-1 month')->modify('+1 day');
        return [$inicio, $fim];
    }

    /**
     * Competencia do banco de horas: o MES CIVIL (1 a 30/31) do dia. Conferido
     * contra a Solides: o saldo da competencia 10/2026 e' a soma de 01/10 a
     * 31/10, e nao do periodo 20/09-19/10 da folha.
     */
    public function competenciaDe(DateTimeInterface $dia): string
    {
        return $dia->format('Y-m');
    }

    /**
     * Ultimo mes em que o saldo da competencia ainda vale (competencia + validade).
     * Competencia 11/2026 com 6 meses vale ate 05/2027.
     */
    public function validadeDe(string $competencia): string
    {
        $d = new DateTimeImmutable($competencia . '-01');
        return $d->modify('+' . (int)$this->v['bhValidadeMeses'] . ' months')->format('Y-m');
    }

    /**
     * Venceu quando o mes de hoje ja passou do mes de validade.
     */
    public function venceu(string $competencia, DateTimeInterface $hoje): bool
    {
        return $hoje->format('Y-m') > $this->validadeDe($competencia);
    }
}
