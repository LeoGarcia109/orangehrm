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

/**
 * Junta o banco (EscalaRepositorio) com o calculo (ApuracaoPeriodo e
 * Inconsistencias): o espelho de uma pessoa e a lista de inconsistencias do RH.
 */
class ApuracaoService
{
    private EscalaRepositorio $repo;
    private RegraPonto $regra;

    public function __construct(EscalaRepositorio $repo)
    {
        $this->repo = $repo;
        $this->regra = $repo->regraVigente();
    }

    public function regra(): RegraPonto
    {
        return $this->regra;
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    public function periodoDe(DateTimeInterface $dia): array
    {
        return $this->regra->periodoDe($dia);
    }

    public function temEscala(int $empNumber): bool
    {
        return $this->repo->vigencias($empNumber) !== [];
    }

    /**
     * O espelho do periodo: dia a dia, totais, banco de horas por competencia.
     *
     * @return array<string, mixed>
     */
    public function apurarPessoa(int $empNumber, DateTimeInterface $inicio, DateTimeInterface $fim, ?array $batidas = null): array
    {
        $batidas ??= $this->repo->batidas([$empNumber], $inicio, $fim)[$empNumber] ?? [];
        $r = (new ApuracaoPeriodo($this->regra))->apurar(
            $inicio,
            $fim,
            $this->repo->vigencias($empNumber),
            $batidas,
            $this->repo->feriados((new DateTimeImmutable($inicio->format('Y-m-d')))->modify('-1 day'), $fim),
            $this->repo->abonos($empNumber, $inicio, $fim)
        );
        $r['inconsistencias'] = (new Inconsistencias($this->regra))->verificar($r['dias']);
        return $r;
    }

    /**
     * As inconsistencias de todos (ou de um recorte) no periodo.
     *
     * @param int[]|null $empNumbers quem o usuario pode ver (null = todos)
     * @param bool $soComBatidas so' quem bateu ponto no Orange no periodo
     * @return array<int, array<string, mixed>> uma linha por pessoa com algo a ver
     */
    public function inconsistencias(
        DateTimeInterface $inicio,
        DateTimeInterface $fim,
        ?array $empNumbers,
        ?int $empNumber = null,
        bool $soComBatidas = true
    ): array {
        $pessoas = $this->repo->listarPessoas($empNumbers);
        if ($empNumber !== null) {
            $pessoas = array_values(array_filter($pessoas, fn ($p) => $p['empNumber'] === $empNumber));
        }
        // so' quem tem escala que registra ponto entra na conferencia
        $pessoas = array_values(array_filter($pessoas, fn ($p) => $p['escalaId'] !== null && $p['tipo'] !== Escala::TIPO_NAO_REGISTRA));
        $batidas = $this->repo->batidas(array_column($pessoas, 'empNumber'), $inicio, $fim);
        if ($soComBatidas) {
            $pessoas = array_values(array_filter($pessoas, fn ($p) => isset($batidas[$p['empNumber']])));
        }

        $out = [];
        foreach ($pessoas as $p) {
            $r = $this->apurarPessoa($p['empNumber'], $inicio, $fim, $batidas[$p['empNumber']] ?? []);
            if ($r['inconsistencias'] === []) {
                continue;
            }
            $contagem = [];
            foreach ($r['inconsistencias'] as $i) {
                $contagem[$i['tipo']] = ($contagem[$i['tipo']] ?? 0) + 1;
            }
            $out[] = [
                'empNumber' => $p['empNumber'],
                'nome' => $p['nome'],
                'unidade' => $p['unidade'],
                'escala' => $p['escala'],
                'saldoMin' => $r['totais']['saldoMin'],
                'contagem' => $contagem,
                'itens' => $r['inconsistencias'],
            ];
        }
        return $out;
    }
}
