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

use Doctrine\DBAL\Connection;

/**
 * Os movimentos do banco de horas (migracao 030): so' INSERT e SELECT. A
 * tabela tem gatilhos que recusam UPDATE e DELETE; estorno e' um movimento
 * novo com o sinal contrario.
 */
class BancoHorasRepositorio
{
    private Connection $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function db(): Connection
    {
        return $this->db;
    }

    /**
     * Os movimentos que contam ate' um dia (data <= $ate), por pessoa, na ordem de lancamento.
     *
     * @param int[] $empNumbers
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function movimentosAte(array $empNumbers, string $ate): array
    {
        if ($empNumbers === []) {
            return [];
        }
        $linhas = $this->db->fetchAllAssociative(
            'SELECT * FROM ohrm_br_banco_horas_movimento
              WHERE emp_number IN (' . implode(',', array_map('intval', $empNumbers)) . ') AND data <= ?
              ORDER BY id',
            [$ate]
        );
        $out = [];
        foreach ($linhas as $l) {
            $out[(int)$l['emp_number']][] = self::normalizar($l);
        }
        return $out;
    }

    /**
     * Quem tem algum movimento (entra no relatorio mesmo sem batida no Orange).
     *
     * @return array<int, true>
     */
    public function pessoasComMovimento(string $ate): array
    {
        $out = [];
        foreach ($this->db->fetchFirstColumn('SELECT DISTINCT emp_number FROM ohrm_br_banco_horas_movimento WHERE data <= ?', [$ate]) as $e) {
            $out[(int)$e] = true;
        }
        return $out;
    }

    public function buscar(int $id): ?array
    {
        $l = $this->db->fetchAssociative('SELECT * FROM ohrm_br_banco_horas_movimento WHERE id = ?', [$id]);
        return $l === false ? null : self::normalizar($l);
    }

    public function estornado(int $id): bool
    {
        return (bool)$this->db->fetchOne('SELECT 1 FROM ohrm_br_banco_horas_movimento WHERE estorno_de = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $m emp_number, tipo, minutos, competencia, data, periodo_inicio, periodo_fim, estorno_de, observacao, criado_por
     */
    public function inserir(array $m): int
    {
        $this->db->insert('ohrm_br_banco_horas_movimento', $m);
        return (int)$this->db->lastInsertId();
    }

    /**
     * A lista para a tela: com o nome da pessoa e de quem lancou, e se ja foi estornado.
     *
     * @param int[]|null $empNumbers recorte de quem o usuario pode ver (null = todos)
     * @return array<int, array<string, mixed>>
     */
    public function listar(?array $empNumbers, ?int $empNumber, ?string $periodoFim, ?string $tipo = null): array
    {
        $onde = ['1 = 1'];
        $par = [];
        if ($empNumbers !== null) {
            $onde[] = $empNumbers === [] ? '0 = 1' : 'm.emp_number IN (' . implode(',', array_map('intval', $empNumbers)) . ')';
        }
        if ($empNumber !== null) {
            $onde[] = 'm.emp_number = ?';
            $par[] = $empNumber;
        }
        if ($periodoFim !== null) {
            $onde[] = 'm.periodo_fim = ?';
            $par[] = $periodoFim;
        }
        if ($tipo !== null) {
            $onde[] = 'm.tipo = ?';
            $par[] = $tipo;
        }
        $linhas = $this->db->fetchAllAssociative(
            "SELECT m.*, TRIM(CONCAT(e.emp_firstname, ' ', e.emp_lastname)) AS nome,
                    TRIM(CONCAT(ue.emp_firstname, ' ', ue.emp_lastname)) AS criado_por_nome,
                    (SELECT x.id FROM ohrm_br_banco_horas_movimento x WHERE x.estorno_de = m.id) AS estornado_por
               FROM ohrm_br_banco_horas_movimento m
               JOIN hs_hr_employee e ON e.emp_number = m.emp_number
               LEFT JOIN ohrm_user u ON u.id = m.criado_por
               LEFT JOIN hs_hr_employee ue ON ue.emp_number = u.emp_number
              WHERE " . implode(' AND ', $onde) . '
              ORDER BY m.id DESC
              LIMIT 500',
            $par
        );
        return array_map(fn ($l) => self::normalizar($l) + [
            'nome' => $l['nome'],
            'criadoPorNome' => $l['criado_por_nome'],
            'estornadoPor' => $l['estornado_por'] !== null ? (int)$l['estornado_por'] : null,
        ], $linhas);
    }

    /**
     * @param array<string, mixed> $l
     * @return array<string, mixed>
     */
    private static function normalizar(array $l): array
    {
        return [
            'id' => (int)$l['id'],
            'empNumber' => (int)$l['emp_number'],
            'tipo' => $l['tipo'],
            'minutos' => (int)$l['minutos'],
            'competencia' => $l['competencia'],
            'data' => $l['data'],
            'periodoInicio' => $l['periodo_inicio'],
            'periodoFim' => $l['periodo_fim'],
            'estornoDe' => $l['estorno_de'] !== null ? (int)$l['estorno_de'] : null,
            'observacao' => $l['observacao'],
            'criadoPor' => $l['criado_por'] !== null ? (int)$l['criado_por'] : null,
            'criadoEm' => $l['criado_em'],
        ];
    }
}
