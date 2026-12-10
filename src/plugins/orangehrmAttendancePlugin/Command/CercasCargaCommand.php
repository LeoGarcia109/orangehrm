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

namespace OrangeHRM\Attendance\Command;

use OrangeHRM\Attendance\Service\EmployeeGeofenceService;
use OrangeHRM\Framework\Console\Command;
use OrangeHRM\ORM\Doctrine;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * BR (022): carga das cercas por pessoa da Solides (07-cercas-colaboradores.csv).
 *
 * Cada linha e' "cerca;colaborador". A cerca casa pelo nome com
 * ohrm_attendance_geofence_location (as 26 levadas em 10/12 tem o nome da
 * Solides). A pessoa casa pelo CPF quando --cpfs traz "nome;cpf" (gerado da
 * planilha 01-colaboradores-ativos.xlsx, fora do repositorio), senao pelo
 * nome completo, sem acento e sem diferenca de caixa.
 *
 * So' grava o que falta: cerca que o posto da pessoa ja' da' nao vira cerca
 * extra, e cerca que a pessoa ja' tem fica como esta. Rodar de novo nao
 * duplica. Sem --aplicar, tudo roda numa transacao desfeita no fim.
 *
 *   php bin/console br:cercas:carga --cercas=/tmp/07-cercas-colaboradores.csv \
 *       [--cpfs=/tmp/nome-cpf.csv] [--aplicar]
 */
class CercasCargaCommand extends Command
{
    public function getCommandName(): string
    {
        return 'br:cercas:carga';
    }

    protected function configure(): void
    {
        $this->setDescription('Cercas por pessoa a partir da Solides (simulacao sem --aplicar).');
        $this->addOption('cercas', null, InputOption::VALUE_REQUIRED, 'CSV cerca;colaborador');
        $this->addOption('cpfs', null, InputOption::VALUE_REQUIRED, 'CSV nome;cpf (opcional)');
        $this->addOption('aplicar', null, InputOption::VALUE_NONE, 'Grava de verdade');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getIO();
        $linhas = self::lerCsv((string)$input->getOption('cercas'));
        if (empty($linhas)) {
            $io->error('Arquivo de cercas ausente ou vazio.');
            return self::FAILURE;
        }
        $cpfPorNome = [];
        if ($input->getOption('cpfs')) {
            foreach (self::lerCsv((string)$input->getOption('cpfs')) as [$nome, $cpf]) {
                $cpfPorNome[self::normalizar($nome)] = preg_replace('/\D/', '', (string)$cpf);
            }
        }

        $aplicar = (bool)$input->getOption('aplicar');
        $con = Doctrine::getEntityManager()->getConnection();
        $con->beginTransaction();
        try {
            $rel = $this->carregar($linhas, $cpfPorNome, $con);
            $aplicar ? $con->commit() : $con->rollBack();
        } catch (Throwable $e) {
            $con->rollBack();
            $io->error('Nada gravado: ' . $e->getMessage());
            return self::FAILURE;
        }

        foreach ($rel['naoCasou'] as $motivo => $itens) {
            if (empty($itens)) {
                continue;
            }
            $io->section(sprintf('%s (%d)', $motivo, count($itens)));
            foreach ($itens as $item) {
                $io->writeln('  ' . $item);
            }
        }
        $io->success(($aplicar ? 'Gravado. ' : 'Simulacao (nada gravado). ') . implode(' · ', array_map(
            static fn ($k, $v) => "$k: $v",
            array_keys($rel['contagem']),
            $rel['contagem']
        )));
        return self::SUCCESS;
    }

    /**
     * @param array[] $linhas [cerca, colaborador]
     * @param array<string, string> $cpfPorNome
     */
    private function carregar(array $linhas, array $cpfPorNome, $con): array
    {
        $contagem = [
            'linhas' => 0, 'novas' => 0, 'ja tinha' => 0, 'coberta pelo posto' => 0,
            'pessoa nao casou' => 0, 'cerca nao casou' => 0, 'desligado no Orange' => 0,
            'casou pelo CPF' => 0, 'casou pelo nome' => 0,
        ];
        $naoCasou = ['Pessoa nao encontrada no Orange' => [], 'Nome com mais de uma ficha' => [],
            'Cerca nao encontrada' => [], 'Desligado no Orange' => []];

        $cercas = [];
        foreach ($con->fetchAllAssociative('SELECT id, name, subunit_id FROM ohrm_attendance_geofence_location') as $c) {
            $cercas[self::normalizar($c['name'])] = $c;
        }
        $porCpf = [];
        $porNome = [];
        foreach ($con->fetchAllAssociative(
            'SELECT emp_number, emp_firstname, emp_middle_name, emp_lastname, emp_ssn_num, work_station, termination_id
               FROM hs_hr_employee'
        ) as $e) {
            $cpf = preg_replace('/\D/', '', (string)$e['emp_ssn_num']);
            if ($cpf !== '') {
                $porCpf[$cpf][] = $e;
            }
            $completo = self::normalizar(implode(' ', [$e['emp_firstname'], $e['emp_middle_name'], $e['emp_lastname']]));
            $porNome[$completo][] = $e;
        }

        $servico = new EmployeeGeofenceService();
        $cercasDaUnidade = [];

        foreach ($linhas as [$nomeCerca, $nomePessoa]) {
            if (self::normalizar($nomeCerca) === 'CERCA') {
                continue; // cabecalho
            }
            $contagem['linhas']++;
            $cerca = $cercas[self::normalizar($nomeCerca)] ?? null;
            if ($cerca === null) {
                $contagem['cerca nao casou']++;
                $naoCasou['Cerca nao encontrada'][] = "$nomeCerca ($nomePessoa)";
                continue;
            }

            $candidatos = [];
            $cpf = $cpfPorNome[self::normalizar($nomePessoa)] ?? null;
            if ($cpf && isset($porCpf[$cpf])) {
                $candidatos = $porCpf[$cpf];
                $contagem['casou pelo CPF']++;
            } elseif (isset($porNome[self::normalizar($nomePessoa)])) {
                $candidatos = $porNome[self::normalizar($nomePessoa)];
                $contagem['casou pelo nome']++;
            }
            $ativos = array_values(array_filter($candidatos, static fn ($e) => $e['termination_id'] === null));
            if (empty($candidatos)) {
                $contagem['pessoa nao casou']++;
                $naoCasou['Pessoa nao encontrada no Orange'][] = "$nomePessoa ($nomeCerca)";
                continue;
            }
            if (empty($ativos)) {
                $contagem['desligado no Orange']++;
                $naoCasou['Desligado no Orange'][] = "$nomePessoa ($nomeCerca)";
                continue;
            }
            if (count($ativos) > 1) {
                $contagem['pessoa nao casou']++;
                $naoCasou['Nome com mais de uma ficha'][] = "$nomePessoa ($nomeCerca)";
                continue;
            }
            $pessoa = $ativos[0];

            $unidade = (int)$pessoa['work_station'];
            if (!isset($cercasDaUnidade[$unidade])) {
                $cercasDaUnidade[$unidade] = $this->cercasDoPosto($con, $unidade);
            }
            if (in_array((int)$cerca['id'], $cercasDaUnidade[$unidade], true)) {
                $contagem['coberta pelo posto']++;
                continue;
            }

            $nova = $servico->add(
                (int)$pessoa['emp_number'],
                (int)$cerca['id'],
                EmployeeGeofenceService::ORIGIN_SOLIDES,
                null,
                null
            );
            $contagem[$nova ? 'novas' : 'ja tinha']++;
        }

        return ['contagem' => $contagem, 'naoCasou' => $naoCasou];
    }

    /**
     * As cercas que o posto da pessoa ja' da': as da unidade mais proxima,
     * subindo a arvore, que tenha alguma (a mesma regra do GeofenceService).
     *
     * @return int[]
     */
    private function cercasDoPosto($con, int $unidade): array
    {
        if ($unidade <= 0) {
            return [];
        }
        $cadeia = $con->fetchFirstColumn(
            'SELECT a.id FROM ohrm_subunit a
               JOIN ohrm_subunit u ON u.id = ?
              WHERE a.lft <= u.lft AND a.rgt >= u.rgt
              ORDER BY a.lft DESC',
            [$unidade]
        );
        foreach ($cadeia as $id) {
            $ids = $con->fetchFirstColumn(
                'SELECT id FROM ohrm_attendance_geofence_location WHERE subunit_id = ?',
                [$id]
            );
            if (!empty($ids)) {
                return array_map('intval', $ids);
            }
        }
        return [];
    }

    /**
     * @return array[] linhas com duas colunas (separador ; ou ,)
     */
    public static function lerCsv(string $arquivo): array
    {
        if ($arquivo === '' || !is_readable($arquivo)) {
            return [];
        }
        $linhas = [];
        foreach (file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
            $linha = preg_replace('/^\xEF\xBB\xBF/', '', $linha);
            $partes = str_getcsv($linha, str_contains($linha, ';') ? ';' : ',');
            if (count($partes) >= 2) {
                $linhas[] = [trim($partes[0]), trim($partes[1])];
            }
        }
        return $linhas;
    }

    /**
     * Nome sem acento, em maiusculas, com um espaco so'.
     */
    public static function normalizar(string $texto): string
    {
        $texto = mb_strtoupper(trim($texto), 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $texto = preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($texto, \Normalizer::FORM_D));
        }
        return preg_replace('/\s+/', ' ', $texto);
    }
}
