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
use OrangeHRM\Attendance\Service\Escala\BancoDeHoras;
use OrangeHRM\Attendance\Service\Escala\BancoHorasRepositorio;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\CollectionEndpoint;
use OrangeHRM\Core\Api\V2\Endpoint;
use OrangeHRM\Core\Api\V2\EndpointCollectionResult;
use OrangeHRM\Core\Api\V2\EndpointResourceResult;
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
 * BR (030): os movimentos do banco de horas. So' de inserir: nao ha PUT nem
 * DELETE; estorno e' um movimento novo. Nunca toca em batida.
 *
 * GET  /api/v2/attendance/br/banco-horas/movimentos?empNumber=&periodoFim=&tipo=
 * POST /api/v2/attendance/br/banco-horas/movimentos
 *   {tipo: "HE_PAGA", empNumber, minutos (>0), dia (qualquer dia do periodo), observacao}
 *   {tipo: "ESTORNO", estornoDe (id), observacao (o motivo, obrigatorio)}
 */
class BancoHorasMovimentoAPI extends Endpoint implements CollectionEndpoint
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
        $repo = new BancoHorasRepositorio($this->getEntityManager()->getConnection());
        $itens = $repo->listar(
            $this->acessiveis(),
            $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'empNumber'),
            $p->getStringOrNull(RequestParams::PARAM_TYPE_QUERY, 'periodoFim'),
            $p->getStringOrNull(RequestParams::PARAM_TYPE_QUERY, 'tipo')
        );
        return new EndpointCollectionResult(
            ArrayModel::class,
            $itens,
            new ParameterBag([CommonParams::PARAMETER_TOTAL => count($itens), 'tipos' => BancoDeHoras::TIPOS])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        return new ParamRuleCollection(
            $opcional(new ParamRule('empNumber', new Rule(Rules::POSITIVE))),
            $opcional(new ParamRule('periodoFim', new Rule(Rules::API_DATE))),
            $opcional(new ParamRule('tipo', new Rule(Rules::IN, [array_keys(BancoDeHoras::TIPOS)]))),
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        $p = $this->getRequestParams();
        $servico = BancoHorasAPI::servico($this->getEntityManager()->getConnection());
        $userId = $this->getAuthUser()->getUserId();
        $tipo = $p->getString(RequestParams::PARAM_TYPE_BODY, 'tipo');
        $obs = $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'observacao');
        try {
            if ($tipo === BancoDeHoras::HE_PAGA) {
                $emp = $p->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'empNumber');
                if ($emp === null || !in_array($emp, $this->acessiveis(), true)) {
                    throw new InvalidArgumentException('Escolha a pessoa.');
                }
                $id = $servico->lancarHePaga(
                    $emp,
                    (int)$p->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'minutos'),
                    $p->getDateTimeOrNull(RequestParams::PARAM_TYPE_BODY, 'dia') ?? new DateTimeImmutable('today'),
                    $obs,
                    $userId
                );
            } else {
                $id = $servico->estornar(
                    (int)$p->getIntOrNull(RequestParams::PARAM_TYPE_BODY, 'estornoDe'),
                    $obs,
                    $userId,
                    $this->acessiveis()
                );
            }
        } catch (InvalidArgumentException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        $repo = new BancoHorasRepositorio($this->getEntityManager()->getConnection());
        return new EndpointResourceResult(ArrayModel::class, $repo->buscar($id));
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        return new ParamRuleCollection(
            new ParamRule('tipo', new Rule(Rules::IN, [[BancoDeHoras::HE_PAGA, BancoDeHoras::ESTORNO]])),
            $opcional(new ParamRule('empNumber', new Rule(Rules::POSITIVE))),
            // ate' 999 horas
            $opcional(new ParamRule('minutos', new Rule(Rules::INT_TYPE), new Rule(Rules::BETWEEN, [1, 59940]))),
            $opcional(new ParamRule('dia', new Rule(Rules::API_DATE))),
            $opcional(new ParamRule('estornoDe', new Rule(Rules::POSITIVE))),
            $opcional(new ParamRule('observacao', new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [0, 500]))),
        );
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
