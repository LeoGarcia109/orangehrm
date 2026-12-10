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

use InvalidArgumentException;
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;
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
 * BR (021): a escala de cada pessoa, com historico.
 *
 * GET    /api/v2/attendance/br/escalas-pessoas                 - quem esta em que escala hoje
 *          ?escalaId=  ?nome=  ?semEscala=true  ?empNumber= (devolve tambem o historico)
 * POST   /api/v2/attendance/br/escalas-pessoas                 - troca a escala a partir de um dia
 *          {empNumber, escalaId, inicio, dataReferencia?, observacao?}
 * DELETE /api/v2/attendance/br/escalas-pessoas  {ids: [..]}    - apaga uma vigencia lancada errado
 */
class EscalaPessoaAPI extends Endpoint implements CollectionEndpoint
{
    use EntityManagerHelperTrait;
    use AuthUserTrait;
    use UserRoleManagerTrait;

    private function repo(): EscalaRepositorio
    {
        return new EscalaRepositorio($this->getEntityManager()->getConnection());
    }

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
        $empNumber = $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'empNumber');
        $itens = $this->repo()->listarPessoas(
            $this->acessiveis(),
            $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'escalaId'),
            $p->getStringOrNull(RequestParams::PARAM_TYPE_QUERY, 'nome'),
            $p->getBooleanOrNull(RequestParams::PARAM_TYPE_QUERY, 'semEscala') === true
        );
        $meta = [];
        if ($empNumber !== null) {
            $itens = array_values(array_filter($itens, fn ($i) => $i['empNumber'] === $empNumber));
            $meta['historico'] = $itens === [] ? [] : $this->repo()->historico($empNumber);
        }
        $meta[CommonParams::PARAMETER_TOTAL] = count($itens);
        return new EndpointCollectionResult(ArrayModel::class, $itens, new ParameterBag($meta));
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        return new ParamRuleCollection(
            $opcional(new ParamRule('empNumber', new Rule(Rules::POSITIVE))),
            $opcional(new ParamRule('escalaId', new Rule(Rules::POSITIVE))),
            $opcional(new ParamRule('nome', new Rule(Rules::LENGTH, [null, 100]))),
            new ParamRule('semEscala', new Rule(Rules::BOOL_VAL)),
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        $p = $this->getRequestParams();
        $empNumber = $p->getInt(RequestParams::PARAM_TYPE_BODY, 'empNumber');
        if (!in_array($empNumber, $this->acessiveis(), true)) {
            throw $this->getRecordNotFoundException();
        }
        $escalaId = $p->getInt(RequestParams::PARAM_TYPE_BODY, 'escalaId');
        $inicio = $p->getString(RequestParams::PARAM_TYPE_BODY, 'inicio');
        $ref = $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'dataReferencia');
        try {
            $id = $this->repo()->definirEscala(
                $empNumber,
                $escalaId,
                $inicio,
                $ref,
                $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'observacao'),
                $this->getAuthUser()->getUserId()
            );
        } catch (InvalidArgumentException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        $this->repo()->auditar('PESSOA', $empNumber, 'ESCALA_DEFINIDA', null, [
            'escalaId' => $escalaId, 'inicio' => $inicio, 'dataReferencia' => $ref,
        ], $this->getAuthUser()->getUserId());
        return new EndpointResourceResult(ArrayModel::class, ['id' => $id, 'historico' => $this->repo()->historico($empNumber)]);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        return new ParamRuleCollection(
            new ParamRule('empNumber', new Rule(Rules::POSITIVE)),
            new ParamRule('escalaId', new Rule(Rules::POSITIVE)),
            new ParamRule('inicio', new Rule(Rules::API_DATE)),
            $opcional(new ParamRule('dataReferencia', new Rule(Rules::API_DATE))),
            $opcional(new ParamRule('observacao', new Rule(Rules::LENGTH, [null, 500]))),
        );
    }

    /**
     * @inheritDoc
     */
    public function delete(): EndpointResult
    {
        $ids = $this->getRequestParams()->getArray(RequestParams::PARAM_TYPE_BODY, CommonParams::PARAMETER_IDS);
        $acessiveis = $this->acessiveis();
        $apagadas = [];
        foreach ($ids as $id) {
            $l = $this->getEntityManager()->getConnection()->fetchAssociative(
                'SELECT * FROM ohrm_br_escala_pessoa WHERE id = ?',
                [(int)$id]
            );
            if ($l === false || !in_array((int)$l['emp_number'], $acessiveis, true)) {
                continue;
            }
            $this->repo()->removerVigencia((int)$id);
            $this->repo()->auditar('PESSOA', (int)$l['emp_number'], 'ESCALA_REMOVIDA', $l, null, $this->getAuthUser()->getUserId());
            $apagadas[] = (int)$id;
        }
        return new EndpointResourceResult(ArrayModel::class, $apagadas);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForDelete(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_IDS, new Rule(Rules::INT_ARRAY))
        );
    }
}
