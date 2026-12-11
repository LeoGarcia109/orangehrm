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
use InvalidArgumentException;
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
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\Employee;

/**
 * BR (030): o fechamento do periodo (dia 19) para o RH e a contabilidade.
 *
 * GET  /api/v2/attendance/br/banco-horas/fechamento?dia=  - por pessoa: negativo a
 *      descontar na folha, hora extra paga e desconto ja' lancados no periodo, vencido
 * POST /api/v2/attendance/br/banco-horas/fechamento {dia} - registra um
 *      DESCONTO_FOLHA para cada negativo (o desconto em si e' na folha, fora do Orange)
 */
class BancoHorasFechamentoAPI extends Endpoint implements CollectionEndpoint
{
    use EntityManagerHelperTrait;
    use UserRoleManagerTrait;
    use AuthUserTrait;

    /**
     * @return int[]
     */
    private function acessiveis(): array
    {
        return array_map('intval', $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class));
    }

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $p = $this->getRequestParams();
        $servico = BancoHorasAPI::servico($this->getEntityManager()->getConnection());
        $dia = $p->getDateTimeOrNull(RequestParams::PARAM_TYPE_QUERY, 'dia') ?? new DateTimeImmutable('today');
        [$ini, $fim] = $servico->periodoDe($dia);
        [$inicioBanco, $definido] = $servico->inicioDoBanco();
        $itens = $servico->fechamento($dia, $this->acessiveis(), $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'empNumber'));
        $hoje = new DateTimeImmutable('today');
        return new EndpointCollectionResult(
            ArrayModel::class,
            $itens,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => count($itens),
                'inicio' => $ini->format('Y-m-d'),
                'fim' => $fim->format('Y-m-d'),
                'inicioBanco' => $inicioBanco,
                'inicioBancoDefinido' => $definido,
                'periodoAcabou' => $fim < $hoje,
                'podeRegistrar' => $definido && $fim < $hoje && $fim->format('Y-m-d') >= $inicioBanco,
                'aDescontarMin' => -array_sum(array_column($itens, 'negativoMin')),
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
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        $p = $this->getRequestParams();
        $servico = BancoHorasAPI::servico($this->getEntityManager()->getConnection());
        $dia = $p->getDateTimeOrNull(RequestParams::PARAM_TYPE_BODY, 'dia');
        try {
            $feitos = $servico->registrarFechamento($dia, $this->acessiveis(), $this->getAuthUser()->getUserId());
        } catch (InvalidArgumentException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        return new EndpointCollectionResult(
            ArrayModel::class,
            $feitos,
            new ParameterBag([CommonParams::PARAMETER_TOTAL => count($feitos)])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(new ParamRule('dia', new Rule(Rules::API_DATE)));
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
