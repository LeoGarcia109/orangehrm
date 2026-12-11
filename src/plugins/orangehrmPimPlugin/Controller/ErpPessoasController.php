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

namespace OrangeHRM\Pim\Controller;

use OrangeHRM\Core\Controller\AbstractController;
use OrangeHRM\Core\Controller\PublicControllerInterface;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Framework\Http\Request;
use OrangeHRM\Framework\Http\Response;
use OrangeHRM\ORM\Doctrine;

/**
 * BR (Seu Posto): a leitura das pessoas para a sincronizacao Orange -> ERP.
 *
 * O ERP (rotina do RH, apps/api/src/modules/rh/application/rotina-orange.service.ts)
 * pede GET /br/erp/pessoas com os cabecalhos
 *   X-Erp-Tempo: segundos unix
 *   X-Erp-Assinatura: base64url(HMAC-SHA256(segredo, "GET /br/erp/pessoas " . tempo))
 * e o mesmo segredo do login unico (hs_hr_config br.erp_entrada.segredo).
 * Assinatura com mais de 60 s de diferenca e' recusada.
 *
 * Devolve todas as fichas (inclusive desligadas e expurgadas) e as unidades,
 * com os ids do ERP do vinculo (ohrm_br_erp_vinculo). So' leitura.
 */
class ErpPessoasController extends AbstractController implements PublicControllerInterface
{
    use ConfigServiceTrait;

    public function handle(Request $request): Response
    {
        $response = $this->getResponse();
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set('Cache-Control', 'no-store');
        if (!$this->assinaturaConfere($request)) {
            $response->setStatusCode(401);
            $response->setContent('{"erro":"assinatura"}');
            return $response;
        }
        $con = Doctrine::getEntityManager()->getConnection();
        $vinculos = [];
        foreach ($con->fetchAllAssociative('SELECT tipo, erp_id, orange_id FROM ohrm_br_erp_vinculo') as $v) {
            $vinculos[$v['tipo']][(int)$v['orange_id']][] = $v['erp_id'];
        }
        $unidades = array_map(fn ($u) => [
            'id' => (int)$u['id'],
            'nome' => $u['name'],
            'cnpj' => $u['cnpj'],
            'nivel' => (int)$u['level'],
            'erpIds' => $vinculos['EMPRESA'][(int)$u['id']] ?? [],
        ], $con->fetchAllAssociative('SELECT id, name, cnpj, level FROM ohrm_subunit ORDER BY lft'));
        $pessoas = array_map(fn ($p) => [
            'empNumber' => (int)$p['emp_number'],
            'nome' => trim(preg_replace('/\s+/', ' ', $p['emp_firstname'] . ' ' . $p['emp_middle_name'] . ' ' . $p['emp_lastname'])),
            'cpf' => $p['emp_ssn_num'] !== null && $p['emp_ssn_num'] !== '' ? preg_replace('/\D/', '', $p['emp_ssn_num']) : null,
            'cargo' => $p['cargo'],
            // 030: INTEGRAL ou HORISTA (o ERP ainda nao le; campo a mais nao quebra a leitura)
            'modalidade' => $p['modalidade'],
            'unidadeId' => $p['work_station'] !== null ? (int)$p['work_station'] : null,
            'admissao' => $p['joined_date'],
            'desligamento' => $p['termination_date'] !== null
                ? ['data' => $p['termination_date'], 'motivo' => $p['motivo'], 'nota' => $p['note']]
                : null,
            'expurgada' => $p['purged_at'] !== null,
            'erpIds' => $vinculos['FUNCIONARIO'][(int)$p['emp_number']] ?? [],
        ], $con->fetchAllAssociative(
            'SELECT e.emp_number, e.emp_firstname, e.emp_middle_name, e.emp_lastname, e.emp_ssn_num, e.work_station,
                    e.joined_date, e.purged_at, e.modalidade, j.job_title AS cargo, t.termination_date, t.note, r.name AS motivo
             FROM hs_hr_employee e
             LEFT JOIN ohrm_job_title j ON j.id = e.job_title_code
             LEFT JOIN ohrm_emp_termination t ON t.id = e.termination_id
             LEFT JOIN ohrm_emp_termination_reason r ON r.id = t.reason_id
             ORDER BY e.emp_number'
        ));
        $response->setContent(json_encode(
            ['geradoEm' => gmdate('c'), 'unidades' => $unidades, 'pessoas' => $pessoas],
            JSON_UNESCAPED_UNICODE
        ));
        return $response;
    }

    private function assinaturaConfere(Request $request): bool
    {
        $segredo = (string)$this->getConfigService()->getConfigDao()->getValue('br.erp_entrada.segredo');
        $tempo = (string)$request->headers->get('X-Erp-Tempo', '');
        $assinatura = (string)$request->headers->get('X-Erp-Assinatura', '');
        if (strlen($segredo) < 32 || !ctype_digit($tempo) || abs(time() - (int)$tempo) > 60) {
            return false;
        }
        $esperada = rtrim(strtr(base64_encode(
            hash_hmac('sha256', 'GET /br/erp/pessoas ' . $tempo, $segredo, true)
        ), '+/', '-_'), '=');
        return hash_equals($esperada, $assinatura);
    }
}
