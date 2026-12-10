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

namespace OrangeHRM\Attendance\Api;

use DateTimeImmutable;
use OrangeHRM\Attendance\Service\Escala\ApuracaoService;
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;
use OrangeHRM\Attendance\Service\Escala\Inconsistencias;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CollectionEndpoint;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointCollectionResult;
use OrangeHRM\Core\Api\V2\EndpointResult;
use OrangeHRM\Core\Api\V2\Model\ArrayModel;
use OrangeHRM\Core\Api\V2\ParameterBag;
use OrangeHRM\Core\Api\V2\RequestParams;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\Employee;

/**
 * BR (021): as verificacoes de inconsistencia da regra de ponto, por pessoa,
 * num periodo (padrao: o mes do ponto de hoje, 20 a 19).
 *
 * GET /api/v2/attendance/br/inconsistencias?dia=2026-12-10&empNumber=&comBatidas=true
 *   dia        - qualquer dia do periodo desejado
 *   comBatidas - so' quem bateu ponto no Orange no periodo (enquanto a Solides
 *                estiver no ar, os outros apareceriam com falta todo dia)
 */
class InconsistenciaAPI extends Endpoint implements CollectionEndpoint
{
    use EntityManagerHelperTrait;
    use UserRoleManagerTrait;

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $p = $this->getRequestParams();
        $repo = new EscalaRepositorio($this->getEntityManager()->getConnection());
        $servico = new ApuracaoService($repo);
        $dia = $p->getDateTimeOrNull(RequestParams::PARAM_TYPE_QUERY, 'dia') ?? new DateTimeImmutable('today');
        [$ini, $fim] = $servico->periodoDe($dia);

        $acessiveis = array_map('intval', $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class));
        $empNumber = $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'empNumber');
        $itens = $servico->inconsistencias(
            $ini,
            $fim,
            $acessiveis,
            $empNumber,
            $p->getBooleanOrNull(RequestParams::PARAM_TYPE_QUERY, 'comBatidas') !== false
        );

        $resumo = array_fill_keys(array_keys(Inconsistencias::TIPOS), 0);
        foreach ($itens as $i) {
            foreach ($i['contagem'] as $tipo => $n) {
                $resumo[$tipo] += $n;
            }
        }
        return new EndpointCollectionResult(
            ArrayModel::class,
            $itens,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => count($itens),
                'inicio' => $ini->format('Y-m-d'),
                'fim' => $fim->format('Y-m-d'),
                'tipos' => Inconsistencias::TIPOS,
                'resumo' => $resumo,
            ])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        return new ParamRuleCollection(
            $opcional(new ParamRule('dia', new Rule(Rules::API_DATE))),
            $opcional(new ParamRule('empNumber', new Rule(Rules::POSITIVE))),
            new ParamRule('comBatidas', new Rule(Rules::BOOL_VAL)),
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function delete(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
    }
}
