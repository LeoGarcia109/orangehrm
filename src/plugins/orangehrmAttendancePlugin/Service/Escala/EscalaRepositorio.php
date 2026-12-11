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
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use OrangeHRM\Attendance\Service\PunchPendencyRules;

/**
 * Leitura e gravacao das tabelas da migracao 021 (ohrm_br_escala*,
 * ohrm_br_regra_ponto) e do que a apuracao precisa do resto do Orange:
 * batidas, feriados e atestados aprovados. SQL direto, como o TimeBankService.
 */
class EscalaRepositorio
{
    /** Motivos de falta que, aprovados, abonam o dia (os outros descontam, como "falta justificada nao abonada"). */
    /**
     * Regra do RH (Ruan, 11/12/2026, migracao 030): abono aprovado e' abono, nao
     * aprovado e' falta. Toda justificativa APROVADA na caixa de faltas abona o
     * dia, qualquer que seja o motivo; pendente ou recusada vira falta.
     */
    public const MOTIVOS_QUE_ABONAM = ['ATESTADO_MEDICO', 'DECLARACAO_COMPARECIMENTO', 'FALTA_JUSTIFICADA', 'OUTRO'];

    private Connection $db;
    /** @var array<int, Escala> */
    private array $cache = [];

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    // ------------------------------------------------------------------ escalas

    /**
     * @return array<int, array<string, mixed>> uma linha por escala, com as jornadas e quantas pessoas estao nela hoje
     */
    public function listarEscalas(?DateTimeInterface $hoje = null): array
    {
        $hoje = ($hoje ?? new DateTimeImmutable('today'))->format('Y-m-d');
        $linhas = $this->db->fetchAllAssociative('SELECT * FROM ohrm_br_escala ORDER BY ativa DESC, nome');
        $pessoas = [];
        foreach ($this->vigentesEm($hoje) as $v) {
            $pessoas[$v['escala_id']] = ($pessoas[$v['escala_id']] ?? 0) + 1;
        }
        $out = [];
        foreach ($linhas as $l) {
            $out[] = $this->apresentar($l, $pessoas[(int)$l['id']] ?? 0);
        }
        return $out;
    }

    public function buscarEscala(int $id): ?array
    {
        $l = $this->db->fetchAssociative('SELECT * FROM ohrm_br_escala WHERE id = ?', [$id]);
        if ($l === false) {
            return null;
        }
        $n = 0;
        foreach ($this->vigentesEm((new DateTimeImmutable('today'))->format('Y-m-d')) as $v) {
            if ((int)$v['escala_id'] === $id) {
                $n++;
            }
        }
        return $this->apresentar($l, $n);
    }

    public function escala(int $id): Escala
    {
        if (!isset($this->cache[$id])) {
            $l = $this->db->fetchAssociative('SELECT * FROM ohrm_br_escala WHERE id = ?', [$id]);
            if ($l === false) {
                throw new InvalidArgumentException("Escala {$id} nao existe");
            }
            $this->cache[$id] = $this->montar($l, $this->jornadasDe($id));
        }
        return $this->cache[$id];
    }

    /**
     * Cria (id null) ou altera uma escala. Os dados passam pelo dominio antes
     * de gravar: escala que nao fecha (ciclo sem jornada, horario sem par) nao entra.
     *
     * @param array{nome:string, tipo:string, categoria:string, cicloTrabalho?:int, cicloFolga?:int,
     *   trabalhaFeriado?:?bool, ativa?:bool, observacao?:?string, jornadas: array<int, array{dia:int, horarios:string[]}>} $dados
     */
    public function salvarEscala(?int $id, array $dados): int
    {
        $jornadas = [];
        foreach ($dados['jornadas'] ?? [] as $j) {
            $dia = (int)$j['dia'];
            if (isset($jornadas[$dia])) {
                throw new InvalidArgumentException('Dia repetido na escala');
            }
            $jornadas[$dia] = Jornada::deHorarios($j['horarios']);
        }
        if ($dados['tipo'] === Escala::TIPO_SEMANAL && $jornadas === []) {
            throw new InvalidArgumentException('A escala semanal precisa de ao menos um dia de trabalho');
        }
        if ($dados['tipo'] === Escala::TIPO_SEMANAL && isset($jornadas[Escala::DIA_CICLO])) {
            throw new InvalidArgumentException('Na escala semanal cada jornada e de um dia da semana');
        }
        if ($dados['tipo'] === Escala::TIPO_CICLO) {
            $jornadas = array_intersect_key($jornadas, [Escala::DIA_CICLO => true]);
        }
        if (!in_array($dados['categoria'], Escala::CATEGORIAS, true)) {
            throw new InvalidArgumentException('Categoria invalida');
        }
        new Escala(
            $id,
            $dados['nome'],
            $dados['tipo'],
            $dados['categoria'],
            $jornadas,
            (int)($dados['cicloTrabalho'] ?? 1),
            (int)($dados['cicloFolga'] ?? 1),
            $dados['trabalhaFeriado'] ?? null
        );

        $campos = [
            'nome' => trim($dados['nome']),
            'tipo' => $dados['tipo'],
            'categoria' => $dados['categoria'],
            'ciclo_trabalho' => (int)($dados['cicloTrabalho'] ?? 1),
            'ciclo_folga' => (int)($dados['cicloFolga'] ?? 1),
            'trabalha_feriado' => isset($dados['trabalhaFeriado']) ? (int)$dados['trabalhaFeriado'] : null,
            'ativa' => (int)($dados['ativa'] ?? true),
            'observacao' => $dados['observacao'] ?? null,
        ];
        $outra = $this->db->fetchOne('SELECT id FROM ohrm_br_escala WHERE nome = ? AND id <> ?', [$campos['nome'], $id ?? 0]);
        if ($outra !== false) {
            throw new InvalidArgumentException('Ja existe uma escala com esse nome');
        }

        $this->db->beginTransaction();
        try {
            if ($id === null) {
                $this->db->insert('ohrm_br_escala', $campos);
                $id = (int)$this->db->lastInsertId();
            } else {
                $this->db->update('ohrm_br_escala', $campos, ['id' => $id]);
                $this->db->delete('ohrm_br_escala_jornada', ['escala_id' => $id]);
            }
            foreach ($jornadas as $dia => $j) {
                $h = $j->horarios();
                $this->db->insert('ohrm_br_escala_jornada', [
                    'escala_id' => $id,
                    'dia_semana' => $dia,
                    'entrada1' => $h[0],
                    'saida1' => $h[1],
                    'entrada2' => $h[2] ?? null,
                    'saida2' => $h[3] ?? null,
                ]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        unset($this->cache[$id]);
        return $id;
    }

    // ------------------------------------------------------------------ pessoas

    /**
     * A escala de cada pessoa ativa no dia (a vigencia mais recente que comecou ate' o dia).
     *
     * @return array<int, array<string, mixed>> chave = emp_number
     */
    public function vigentesEm(string $dia): array
    {
        $linhas = $this->db->fetchAllAssociative(
            'SELECT p.* FROM ohrm_br_escala_pessoa p
              WHERE p.inicio <= ?
                AND NOT EXISTS (
                  SELECT 1 FROM ohrm_br_escala_pessoa q
                   WHERE q.emp_number = p.emp_number AND q.inicio <= ? AND q.inicio > p.inicio)',
            [$dia, $dia]
        );
        $out = [];
        foreach ($linhas as $l) {
            $out[(int)$l['emp_number']] = $l;
        }
        return $out;
    }

    /**
     * Pessoas ativas (sem desligamento) com a escala de hoje.
     *
     * @param int[]|null $empNumbers recorte de quem o usuario pode ver (null = todos)
     * @return array<int, array<string, mixed>>
     */
    public function listarPessoas(?array $empNumbers, ?int $escalaId = null, ?string $nome = null, bool $semEscala = false): array
    {
        $hoje = (new DateTimeImmutable('today'))->format('Y-m-d');
        $vig = $this->vigentesEm($hoje);
        $futuras = [];
        foreach ($this->db->fetchAllAssociative('SELECT emp_number, MIN(inicio) inicio FROM ohrm_br_escala_pessoa WHERE inicio > ? GROUP BY emp_number', [$hoje]) as $f) {
            $futuras[(int)$f['emp_number']] = $f['inicio'];
        }
        $nomesEscala = [];
        foreach ($this->db->fetchAllAssociative('SELECT id, nome, tipo FROM ohrm_br_escala') as $e) {
            $nomesEscala[(int)$e['id']] = $e;
        }
        $linhas = $this->db->fetchAllAssociative(
            "SELECT e.emp_number, TRIM(CONCAT(e.emp_firstname, ' ', e.emp_lastname)) AS nome, s.name AS unidade
               FROM hs_hr_employee e
               LEFT JOIN ohrm_subunit s ON s.id = e.work_station
              WHERE e.termination_id IS NULL AND e.purged_at IS NULL
              ORDER BY nome"
        );
        $permitidos = $empNumbers === null ? null : array_flip(array_map('intval', $empNumbers));
        $out = [];
        foreach ($linhas as $l) {
            $emp = (int)$l['emp_number'];
            if ($permitidos !== null && !isset($permitidos[$emp])) {
                continue;
            }
            $v = $vig[$emp] ?? null;
            if ($semEscala && $v !== null) {
                continue;
            }
            if ($escalaId !== null && ($v === null || (int)$v['escala_id'] !== $escalaId)) {
                continue;
            }
            if ($nome !== null && $nome !== '' && mb_stripos($l['nome'], $nome) === false) {
                continue;
            }
            $esc = $v ? $nomesEscala[(int)$v['escala_id']] : null;
            $out[] = [
                'empNumber' => $emp,
                'nome' => $l['nome'],
                'unidade' => $l['unidade'],
                'vigenciaId' => $v ? (int)$v['id'] : null,
                'escalaId' => $v ? (int)$v['escala_id'] : null,
                'escala' => $esc['nome'] ?? null,
                'tipo' => $esc['tipo'] ?? null,
                'inicio' => $v['inicio'] ?? null,
                'dataReferencia' => $v['data_referencia'] ?? null,
                'proximoPlantao' => $v && $esc['tipo'] === Escala::TIPO_CICLO && $v['data_referencia']
                    ? $this->proximoPlantao((int)$v['escala_id'], $v['data_referencia'], $hoje)
                    : null,
                'origem' => $v['origem'] ?? null,
                'trocaAgendada' => $futuras[$emp] ?? null,
            ];
        }
        return $out;
    }

    private function proximoPlantao(int $escalaId, string $referencia, string $hoje): ?string
    {
        $e = $this->escala($escalaId);
        $ref = new DateTimeImmutable($referencia);
        $d = new DateTimeImmutable($hoje);
        for ($i = 0; $i < 14; $i++) {
            if ($e->trabalhaNoCiclo($d, $ref)) {
                return $d->format('Y-m-d');
            }
            $d = $d->modify('+1 day');
        }
        return null;
    }

    /**
     * @return array<int, array<string, mixed>> o historico de escalas da pessoa, mais recente primeiro
     */
    public function historico(int $empNumber): array
    {
        return array_map(fn ($l) => [
            'id' => (int)$l['id'],
            'escalaId' => (int)$l['escala_id'],
            'escala' => $l['nome'],
            'inicio' => $l['inicio'],
            'dataReferencia' => $l['data_referencia'],
            'origem' => $l['origem'],
            'observacao' => $l['observacao'],
            'criadoEm' => $l['criado_em'],
        ], $this->db->fetchAllAssociative(
            'SELECT p.*, e.nome FROM ohrm_br_escala_pessoa p JOIN ohrm_br_escala e ON e.id = p.escala_id
              WHERE p.emp_number = ? ORDER BY p.inicio DESC',
            [$empNumber]
        ));
    }

    /**
     * Poe a pessoa numa escala a partir de um dia. O que veio antes continua
     * valendo para os dias anteriores. No mesmo dia de inicio, substitui.
     */
    public function definirEscala(
        int $empNumber,
        int $escalaId,
        string $inicio,
        ?string $dataReferencia,
        ?string $observacao,
        ?int $userId,
        string $origem = 'TELA'
    ): int {
        $escala = $this->escala($escalaId);
        if ($escala->getTipo() === Escala::TIPO_CICLO && ($dataReferencia === null || $dataReferencia === '')) {
            throw new InvalidArgumentException('No 12x36 informe um dia em que a pessoa trabalha (a fase)');
        }
        if ($escala->getTipo() !== Escala::TIPO_CICLO) {
            $dataReferencia = null;
        }
        if ($this->db->fetchOne('SELECT 1 FROM hs_hr_employee WHERE emp_number = ?', [$empNumber]) === false) {
            throw new InvalidArgumentException('Funcionario nao encontrado');
        }
        $existente = $this->db->fetchOne(
            'SELECT id FROM ohrm_br_escala_pessoa WHERE emp_number = ? AND inicio = ?',
            [$empNumber, $inicio]
        );
        $campos = [
            'escala_id' => $escalaId,
            'data_referencia' => $dataReferencia,
            'origem' => $origem,
            'observacao' => $observacao,
            'criado_por' => $userId,
        ];
        if ($existente !== false) {
            $this->db->update('ohrm_br_escala_pessoa', $campos, ['id' => $existente]);
            return (int)$existente;
        }
        $this->db->insert('ohrm_br_escala_pessoa', $campos + ['emp_number' => $empNumber, 'inicio' => $inicio]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null a vigencia apagada
     */
    public function removerVigencia(int $id): ?array
    {
        $l = $this->db->fetchAssociative('SELECT * FROM ohrm_br_escala_pessoa WHERE id = ?', [$id]);
        if ($l === false) {
            return null;
        }
        $this->db->delete('ohrm_br_escala_pessoa', ['id' => $id]);
        return $l;
    }

    /**
     * @return array<int, array{inicio:string, escala:Escala, referencia:?string}>
     */
    public function vigencias(int $empNumber): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT escala_id, inicio, data_referencia FROM ohrm_br_escala_pessoa WHERE emp_number = ? ORDER BY inicio',
            [$empNumber]
        ) as $l) {
            $out[] = ['inicio' => $l['inicio'], 'escala' => $this->escala((int)$l['escala_id']), 'referencia' => $l['data_referencia']];
        }
        return $out;
    }

    // ------------------------------------------------------------------ regra

    public function regraVigente(): RegraPonto
    {
        $l = $this->linhaRegra();
        return $l === null ? new RegraPonto() : new RegraPonto(self::regraDaLinha($l));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function linhaRegra(): ?array
    {
        $l = $this->db->fetchAssociative('SELECT * FROM ohrm_br_regra_ponto WHERE ativa = 1 ORDER BY vigente_desde DESC, id DESC LIMIT 1');
        return $l === false ? null : $l;
    }

    /**
     * @param array<string, mixed> $valores no formato de RegraPonto::PADRAO
     */
    public function salvarRegra(array $valores, ?int $userId): void
    {
        $regra = new RegraPonto($valores); // valida
        $v = $regra->toArray();
        $campos = [
            'nome' => $v['nome'],
            'tolerancia_min' => $v['toleranciaMin'],
            'dia_fechamento' => $v['diaFechamento'],
            'noturna_inicio' => $v['noturnaInicio'],
            'noturna_fim' => $v['noturnaFim'],
            'noturna_ficta' => (int)$v['noturnaFicta'],
            'jornada_maxima_min' => $v['jornadaMaximaMin'],
            'interjornada_min' => $v['interjornadaMin'],
            'intervalo_minimo_min' => $v['intervaloMinimoMin'],
            'bh_validade_meses' => $v['bhValidadeMeses'],
            'he_ativa' => (int)$v['heAtiva'],
            'he_fase1_pct' => $v['heFase1Pct'],
            'he_fase2_pct' => $v['heFase2Pct'],
            'he_excedente_pct' => $v['heExcedentePct'],
            'alerta_he_dia_min' => $v['alertaHeDiaMin'],
            'alerta_he_semana_min' => $v['alertaHeSemanaMin'],
            'alerta_saldo_negativo_min' => $v['alertaSaldoNegativoMin'],
            'alerta_saldo_negativo_ativo' => (int)$v['alertaSaldoNegativoAtivo'],
            'bh_inicio' => $v['bhInicio'],
            'bh_vencimento' => $v['bhVencimento'],
            'atualizado_por' => $userId,
        ];
        $l = $this->linhaRegra();
        if ($l === null) {
            $this->db->insert('ohrm_br_regra_ponto', $campos + ['ativa' => 1, 'vigente_desde' => date('Y-m-d')]);
        } else {
            $this->db->update('ohrm_br_regra_ponto', $campos, ['id' => $l['id']]);
        }
    }

    /**
     * @param array<string, mixed> $l linha de ohrm_br_regra_ponto
     * @return array<string, mixed> no formato de RegraPonto::PADRAO
     */
    public static function regraDaLinha(array $l): array
    {
        return [
            'nome' => $l['nome'],
            'toleranciaMin' => (int)$l['tolerancia_min'],
            'diaFechamento' => (int)$l['dia_fechamento'],
            'noturnaInicio' => substr($l['noturna_inicio'], 0, 5),
            'noturnaFim' => substr($l['noturna_fim'], 0, 5),
            'noturnaFicta' => (bool)$l['noturna_ficta'],
            'jornadaMaximaMin' => (int)$l['jornada_maxima_min'],
            'interjornadaMin' => (int)$l['interjornada_min'],
            'intervaloMinimoMin' => (int)$l['intervalo_minimo_min'],
            'bhValidadeMeses' => (int)$l['bh_validade_meses'],
            'heAtiva' => (bool)$l['he_ativa'],
            'heFase1Pct' => (int)$l['he_fase1_pct'],
            'heFase2Pct' => (int)$l['he_fase2_pct'],
            'heExcedentePct' => (int)$l['he_excedente_pct'],
            'alertaHeDiaMin' => (int)$l['alerta_he_dia_min'],
            'alertaHeSemanaMin' => (int)$l['alerta_he_semana_min'],
            'alertaSaldoNegativoMin' => (int)$l['alerta_saldo_negativo_min'],
            // 030 (antes dela as colunas nao existem: fica o padrao)
            'alertaSaldoNegativoAtivo' => (bool)($l['alerta_saldo_negativo_ativo'] ?? false),
            'bhInicio' => $l['bh_inicio'] ?? null,
            'bhVencimento' => $l['bh_vencimento'] ?? RegraPonto::VENCIMENTO_MANTER,
        ];
    }

    // ------------------------------------------------------------------ apuracao

    /**
     * @return array<string, string> 'Y-m-d' => nome do feriado
     */
    public function feriados(DateTimeInterface $inicio, DateTimeInterface $fim): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT description, date, recurring FROM ohrm_holiday') as $h) {
            if ($h['date'] === null) {
                continue;
            }
            if ((int)$h['recurring'] === 1) {
                for ($ano = (int)$inicio->format('Y'); $ano <= (int)$fim->format('Y'); $ano++) {
                    $d = $ano . substr($h['date'], 4);
                    if ($d >= $inicio->format('Y-m-d') && $d <= $fim->format('Y-m-d')) {
                        $out[$d] = (string)$h['description'];
                    }
                }
            } elseif ($h['date'] >= $inicio->format('Y-m-d') && $h['date'] <= $fim->format('Y-m-d')) {
                $out[$h['date']] = (string)$h['description'];
            }
        }
        return $out;
    }

    /**
     * Dias que nao se cobram: justificativa aprovada pelo RH (qualquer motivo, 030), e
     * ferias/folga lancadas no modulo de Folgas do Orange (agendadas ou gozadas).
     *
     * @return array<string, true>
     */
    public function abonos(int $empNumber, DateTimeInterface $inicio, DateTimeInterface $fim): array
    {
        $out = [];
        $motivos = implode(', ', array_fill(0, count(self::MOTIVOS_QUE_ABONAM), '?'));
        $linhas = $this->db->fetchAllAssociative(
            "SELECT from_date, to_date FROM ohrm_br_absence_justification
              WHERE employee_id = ? AND status = 'APPROVED' AND reason_type IN ($motivos)
                AND to_date >= ? AND from_date <= ?",
            array_merge([$empNumber], self::MOTIVOS_QUE_ABONAM, [$inicio->format('Y-m-d'), $fim->format('Y-m-d')])
        );
        foreach ($linhas as $l) {
            for ($d = new DateTimeImmutable($l['from_date']); $d->format('Y-m-d') <= $l['to_date']; $d = $d->modify('+1 day')) {
                $out[$d->format('Y-m-d')] = true;
            }
        }
        // ohrm_leave.status: 2 = agendada (SCHEDULED), 3 = gozada (TAKEN)
        foreach ($this->db->fetchFirstColumn(
            'SELECT date FROM ohrm_leave WHERE emp_number = ? AND status IN (2, 3) AND date BETWEEN ? AND ?',
            [$empNumber, $inicio->format('Y-m-d'), $fim->format('Y-m-d')]
        ) as $d) {
            $out[$d] = true;
        }
        return $out;
    }

    /**
     * Batidas na hora local da pessoa, de um dia antes a um dia depois do periodo
     * (o plantao noturno atravessa a borda). So' as que contam para o calculo:
     * batida pendente (fora da cerca, sem foto...) ou recusada pelo gestor fica
     * de fora ate' ser aprovada (migracao 022).
     *
     * @param int[] $empNumbers
     * @return array<int, array<int, array{in:DateTimeImmutable, out:?DateTimeImmutable}>> por emp_number
     */
    public function batidas(array $empNumbers, DateTimeInterface $inicio, DateTimeInterface $fim): array
    {
        if ($empNumbers === []) {
            return [];
        }
        $de = (new DateTimeImmutable($inicio->format('Y-m-d')))->modify('-1 day')->format('Y-m-d 00:00:00');
        $ate = (new DateTimeImmutable($fim->format('Y-m-d')))->modify('+1 day')->format('Y-m-d 12:00:00');
        $linhas = $this->db->fetchAllAssociative(
            'SELECT ar.employee_id, ar.punch_in_user_time, ar.punch_out_user_time FROM ohrm_attendance_record ar
              WHERE ar.employee_id IN (' . implode(',', array_map('intval', $empNumbers)) . ')
                AND ar.punch_in_user_time >= ? AND ar.punch_in_user_time <= ?
                AND ' . PunchPendencyRules::SQL_COUNTS_FOR_CALCULATION . '
              ORDER BY ar.punch_in_user_time',
            [$de, $ate]
        );
        $out = [];
        foreach ($linhas as $l) {
            $out[(int)$l['employee_id']][] = [
                'in' => new DateTimeImmutable($l['punch_in_user_time']),
                'out' => $l['punch_out_user_time'] ? new DateTimeImmutable($l['punch_out_user_time']) : null,
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------------ auditoria

    /**
     * @param string $alvo PESSOA | ESCALA | REGRA
     */
    public function auditar(string $alvo, int $alvoId, string $acao, ?array $antes, ?array $depois, ?int $userId): void
    {
        $this->db->insert('ohrm_br_escala_auditoria', [
            'alvo' => $alvo,
            'alvo_id' => $alvoId,
            'acao' => $acao,
            'antes' => $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE),
            'depois' => $depois === null ? null : json_encode($depois, JSON_UNESCAPED_UNICODE),
            'user_id' => $userId,
        ]);
    }

    // ------------------------------------------------------------------ interno

    /**
     * @return array<int, array<string, mixed>>
     */
    private function jornadasDe(int $escalaId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT * FROM ohrm_br_escala_jornada WHERE escala_id = ? ORDER BY dia_semana',
            [$escalaId]
        );
    }

    private function montar(array $l, array $jornadas): Escala
    {
        $js = [];
        foreach ($jornadas as $j) {
            $js[(int)$j['dia_semana']] = Jornada::deHorarios(array_map(
                fn ($h) => $h === null ? null : substr($h, 0, 5),
                [$j['entrada1'], $j['saida1'], $j['entrada2'], $j['saida2']]
            ));
        }
        return new Escala(
            (int)$l['id'],
            $l['nome'],
            $l['tipo'],
            $l['categoria'],
            $js,
            (int)$l['ciclo_trabalho'],
            (int)$l['ciclo_folga'],
            $l['trabalha_feriado'] === null ? null : (bool)$l['trabalha_feriado']
        );
    }

    private function apresentar(array $l, int $pessoas): array
    {
        $escala = $this->escala((int)$l['id']);
        $jornadas = [];
        foreach ($escala->getJornadas() as $dia => $j) {
            $jornadas[] = [
                'dia' => $dia,
                'horarios' => $j->horarios(),
                'resumo' => $j->resumo(),
                'previstaMin' => $j->previstaMinutos(),
            ];
        }
        return [
            'id' => (int)$l['id'],
            'nome' => $l['nome'],
            'tipo' => $l['tipo'],
            'categoria' => $l['categoria'],
            'cicloTrabalho' => (int)$l['ciclo_trabalho'],
            'cicloFolga' => (int)$l['ciclo_folga'],
            'trabalhaFeriado' => $escala->trabalhaFeriado(),
            'ativa' => (bool)$l['ativa'],
            'observacao' => $l['observacao'],
            'jornadas' => $jornadas,
            'minutosPorSemana' => $escala->minutosPorSemana(),
            'pessoas' => $pessoas,
        ];
    }
}
