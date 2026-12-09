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

namespace OrangeHRM\Pim\Command;

use DateTime;
use OrangeHRM\Admin\Service\CompanyStructureService;
use OrangeHRM\Core\Service\IDGeneratorService;
use OrangeHRM\Core\Traits\EventDispatcherTrait;
use OrangeHRM\Entity\Employee;
use OrangeHRM\Entity\JobTitle;
use OrangeHRM\Entity\Subunit;
use OrangeHRM\Framework\Console\Command;
use OrangeHRM\ORM\Doctrine;
use OrangeHRM\Pim\Event\EmployeeEvents;
use OrangeHRM\Pim\Event\EmployeeSavedEvent;
use OrangeHRM\Pim\Service\EmployeeService;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * BR (Seu Posto): carga inicial do ERP. Le o JSON exportado do ERP
 * (empresas e funcionarios ativos) e grava unidades, cargos e fichas pelas
 * regras do Orange, guardando o vinculo em ohrm_br_erp_vinculo (migracao 020).
 *
 * Sem --aplicar, tudo roda numa transacao desfeita no fim: a simulacao passa
 * pelas mesmas consultas da aplicacao real. Rodar de novo nao duplica: casa
 * pelo vinculo, depois pelo CPF, depois pelo nome completo.
 *
 *   php bin/console br:erp:carga --arquivo=/tmp/carga-erp.json [--aplicar]
 */
class ErpCargaCommand extends Command
{
    use EventDispatcherTrait;

    public function getCommandName(): string
    {
        return 'br:erp:carga';
    }

    protected function configure(): void
    {
        $this->setDescription('Carga inicial do ERP: unidades, cargos e fichas (simulacao sem --aplicar).');
        $this->addOption('arquivo', null, InputOption::VALUE_REQUIRED, 'JSON exportado do ERP');
        $this->addOption('aplicar', null, InputOption::VALUE_NONE, 'Grava de verdade');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getIO();
        $dados = json_decode((string)@file_get_contents((string)$input->getOption('arquivo')), true);
        if (!is_array($dados) || !isset($dados['empresas'], $dados['funcionarios'])) {
            $io->error('Arquivo ausente ou sem empresas/funcionarios.');
            return self::FAILURE;
        }
        $aplicar = (bool)$input->getOption('aplicar');
        $em = Doctrine::getEntityManager();
        $con = $em->getConnection();
        $con->beginTransaction();
        try {
            $rel = $this->carregar($dados, $em, $con);
            if ($aplicar) {
                $con->commit();
            } else {
                $con->rollBack();
            }
        } catch (Throwable $e) {
            $con->rollBack();
            $io->error('Nada gravado: ' . $e->getMessage());
            return self::FAILURE;
        }
        foreach ($rel['linhas'] as $linha) {
            $io->writeln($linha);
        }
        $io->success(($aplicar ? 'Gravado. ' : 'Simulacao (nada gravado). ') . implode(' · ', array_map(
            fn ($k, $v) => "$k: $v",
            array_keys($rel['contagem']),
            $rel['contagem']
        )));
        return self::SUCCESS;
    }

    private function carregar(array $dados, $em, $con): array
    {
        $contagem = ['unidades novas' => 0, 'unidades ligadas' => 0, 'cargos novos' => 0,
            'fichas novas' => 0, 'fichas ligadas' => 0, 'ids extras' => 0];
        $linhas = [];
        $estrutura = new CompanyStructureService();
        // addSubunit limpa as unidades do EntityManager (CompanyStructureDao):
        // guarda-se o id e busca-se de novo depois.
        $raizId = $em->getRepository(Subunit::class)->findOneBy(['level' => 0])->getId();

        // ── Empresas → unidades ──
        $unidadeIdPorEmpresa = [];
        foreach ($dados['empresas'] as $empresa) {
            $raiz = $em->getRepository(Subunit::class)->find($raizId);
            $cnpj = $empresa['cnpj'] ? preg_replace('/\D/', '', $empresa['cnpj']) : null;
            if ($empresa['tipo'] === 'MATRIZ') {
                $unidade = $raiz;
            } else {
                $unidade = $this->porVinculo($con, 'EMPRESA', $empresa['id'], Subunit::class, $em)
                    ?? $this->unidadePorNome($em, $empresa['nome']);
            }
            if ($unidade instanceof Subunit) {
                if ($empresa['tipo'] !== 'MATRIZ') {
                    $unidade->setName($empresa['nome']);
                }
                if ($cnpj) {
                    $unidade->setCnpj($cnpj);
                }
                $em->persist($unidade);
                $em->flush();
                $contagem['unidades ligadas']++;
            } else {
                $unidade = new Subunit();
                $unidade->setName($empresa['nome']);
                $unidade->setCnpj($cnpj);
                $estrutura->addSubunit($raiz, $unidade);
                $contagem['unidades novas']++;
            }
            $this->vincular($con, 'EMPRESA', $empresa['id'], $unidade->getId());
            $unidadeIdPorEmpresa[$empresa['id']] = $unidade->getId();
        }
        $unidadePorEmpresa = [];
        foreach ($unidadeIdPorEmpresa as $empresaId => $unidadeId) {
            $unidadePorEmpresa[$empresaId] = $em->getRepository(Subunit::class)->find($unidadeId);
        }

        // ── Cargos ──
        $cargos = [];
        foreach ($em->getRepository(JobTitle::class)->findBy(['isDeleted' => false]) as $cargo) {
            $cargos[mb_strtoupper(trim($cargo->getJobTitleName()))] = $cargo;
        }
        foreach ($dados['funcionarios'] as $f) {
            $nome = $f['cargo'] ? mb_strtoupper(trim($f['cargo'])) : null;
            if ($nome && !isset($cargos[$nome])) {
                $cargo = new JobTitle();
                $cargo->setJobTitleName($nome);
                $cargo->setIsDeleted(false);
                $em->persist($cargo);
                $em->flush();
                $cargos[$nome] = $cargo;
                $contagem['cargos novos']++;
            }
        }

        // ── Funcionarios → fichas ── (mesmo CPF em duas empresas: uma ficha, o cadastro mais novo)
        $porPessoa = [];
        foreach ($dados['funcionarios'] as $f) {
            $chave = $f['cpf'] ? 'cpf:' . $f['cpf'] : 'id:' . $f['id'];
            $porPessoa[$chave][] = $f;
        }
        $servico = new EmployeeService();
        $proximoId = (int)$con->fetchOne(
            "SELECT COALESCE(MAX(CAST(employee_id AS UNSIGNED)), 0) FROM hs_hr_employee WHERE employee_id REGEXP '^[0-9]+$'"
        );
        foreach ($porPessoa as $registros) {
            usort($registros, fn ($a, $b) => strcmp($a['criadoEm'], $b['criadoEm']));
            $f = end($registros);
            $ficha = null;
            foreach ($registros as $r) {
                $ficha ??= $this->porVinculo($con, 'FUNCIONARIO', $r['id'], Employee::class, $em);
            }
            if (!$ficha && $f['cpf']) {
                $ficha = $em->getRepository(Employee::class)->findOneBy(['ssnNumber' => $f['cpf'], 'purgedAt' => null]);
            }
            $ficha ??= $this->fichaPorNome($con, $em, $f['nome']);
            $nova = !$ficha instanceof Employee;
            if ($nova) {
                $ficha = new Employee();
                $ficha->setEmployeeId(str_pad((string)(++$proximoId), 4, '0', STR_PAD_LEFT));
            }
            $partes = preg_split('/\s+/', trim($f['nome']));
            $ficha->setFirstName(array_shift($partes));
            $ficha->setMiddleName('');
            $ficha->setLastName($partes ? implode(' ', $partes) : '.');
            $ficha->setSsnNumber($f['cpf']);
            $ficha->setJoinedDate($f['admitidoEm'] ? new DateTime($f['admitidoEm']) : null);
            $ficha->setJobTitle($f['cargo'] ? $cargos[mb_strtoupper(trim($f['cargo']))] : null);
            $ficha->setSubDivision($unidadePorEmpresa[$f['empresaId']] ?? null);
            // Como o LDAPSyncService: grava pelo DAO e dispara so' o EMPLOYEE_SAVED.
            // O saveNewEmployee/EMPLOYEE_ADDED passam pelo UserRoleManager, que
            // exige alguem logado, e no console nao ha'.
            $servico->getEmployeeDao()->saveEmployee($ficha);
            $this->getEventDispatcher()->dispatch(new EmployeeSavedEvent($ficha), EmployeeEvents::EMPLOYEE_SAVED);
            if ($nova) {
                (new IDGeneratorService())->incrementId(Employee::class);
                $contagem['fichas novas']++;
            } else {
                $contagem['fichas ligadas']++;
                $linhas[] = '  ligada a ficha existente: ' . $f['nome'];
            }
            foreach ($registros as $r) {
                $this->vincular($con, 'FUNCIONARIO', $r['id'], $ficha->getEmpNumber());
            }
            if (count($registros) > 1) {
                $contagem['ids extras'] += count($registros) - 1;
                $linhas[] = '  mesma pessoa em ' . count($registros) . ' cadastros do ERP: ' . $f['nome'];
            }
        }
        return ['contagem' => $contagem, 'linhas' => $linhas];
    }

    private function porVinculo($con, string $tipo, string $erpId, string $classe, $em)
    {
        $id = $con->fetchOne('SELECT orange_id FROM ohrm_br_erp_vinculo WHERE tipo = ? AND erp_id = ?', [$tipo, $erpId]);
        return $id === false ? null : $em->getRepository($classe)->find((int)$id);
    }

    private function vincular($con, string $tipo, string $erpId, int $orangeId): void
    {
        $con->executeStatement(
            'INSERT INTO ohrm_br_erp_vinculo (tipo, erp_id, orange_id) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE orange_id = VALUES(orange_id)',
            [$tipo, $erpId, $orangeId]
        );
    }

    private function semAcento(string $s): string
    {
        $s = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $s)));
        return strtr($s, ['Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I',
            'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C']);
    }

    /** "Acacia do Sul" (cadastro de teste) e' o "POSTO ACACIA DO SUL" do ERP. */
    private function unidadePorNome($em, string $nome): ?Subunit
    {
        $alvo = preg_replace('/^POSTO /', '', $this->semAcento($nome));
        foreach ($em->getRepository(Subunit::class)->findAll() as $u) {
            if ($u->getLevel() > 0 && preg_replace('/^POSTO /', '', $this->semAcento($u->getName())) === $alvo) {
                return $u;
            }
        }
        return null;
    }

    private function fichaPorNome($con, $em, string $nome): ?Employee
    {
        $alvo = $this->semAcento($nome);
        $linhas = $con->fetchAllAssociative(
            'SELECT emp_number, emp_firstname, emp_middle_name, emp_lastname FROM hs_hr_employee WHERE purged_at IS NULL'
        );
        foreach ($linhas as $l) {
            $completo = $this->semAcento(trim($l['emp_firstname'] . ' ' . $l['emp_middle_name'] . ' ' . $l['emp_lastname']));
            if ($completo === $alvo) {
                return $em->getRepository(Employee::class)->find((int)$l['emp_number']);
            }
        }
        return null;
    }
}
