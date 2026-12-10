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
use OrangeHRM\Attendance\Service\Escala\Escala;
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
use OrangeHRM\Core\Api\V2\ResourceEndpoint;
use OrangeHRM\Core\Api\V2\Validator\ParamRule;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Api\V2\Validator\Rule;
use OrangeHRM\Core\Api\V2\Validator\Rules;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;

/**
 * BR (021): as escalas de trabalho.
 *
 * GET  /api/v2/attendance/br/escalas       - todas, com quantas pessoas em cada hoje
 * POST /api/v2/attendance/br/escalas       - nova escala
 * GET  /api/v2/attendance/br/escalas/{id}  - uma
 * PUT  /api/v2/attendance/br/escalas/{id}  - altera (nome, tipo, horarios, ativa)
 *
 * Nao se apaga escala: quem esteve nela no passado continua apontando para
 * ela. Escala que nao se usa mais fica inativa.
 */
class EscalaAPI extends Endpoint implements CollectionEndpoint, ResourceEndpoint
{
    use EntityManagerHelperTrait;
    use AuthUserTrait;

    public const CAMPOS_TEXTO = ['nome', 'tipo', 'categoria', 'observacao'];

    private function repo(): EscalaRepositorio
    {
        return new EscalaRepositorio($this->getEntityManager()->getConnection());
    }

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $itens = $this->repo()->listarEscalas();
        return new EndpointCollectionResult(
            ArrayModel::class,
            $itens,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => count($itens),
                'tipos' => Escala::TIPOS,
                'categorias' => Escala::CATEGORIAS,
            ])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection();
    }

    /**
     * @inheritDoc
     */
    public function getOne(): EndpointResult
    {
        $id = $this->getRequestParams()->getInt(RequestParams::PARAM_TYPE_ATTRIBUTE, CommonParams::PARAMETER_ID);
        $escala = $this->repo()->buscarEscala($id);
        if ($escala === null) {
            throw $this->getRecordNotFoundException();
        }
        return new EndpointResourceResult(ArrayModel::class, $escala);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_ID, new Rule(Rules::POSITIVE))
        );
    }

    /**
     * @inheritDoc
     */
    public function create(): EndpointResult
    {
        return $this->salvar(null);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForCreate(): ParamRuleCollection
    {
        return new ParamRuleCollection(...$this->regrasDoCorpo());
    }

    /**
     * @inheritDoc
     */
    public function update(): EndpointResult
    {
        $id = $this->getRequestParams()->getInt(RequestParams::PARAM_TYPE_ATTRIBUTE, CommonParams::PARAMETER_ID);
        if ($this->repo()->buscarEscala($id) === null) {
            throw $this->getRecordNotFoundException();
        }
        return $this->salvar($id);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(CommonParams::PARAMETER_ID, new Rule(Rules::POSITIVE)),
            ...$this->regrasDoCorpo()
        );
    }

    private function salvar(?int $id): EndpointResult
    {
        $p = $this->getRequestParams();
        $dados = [
            'nome' => $p->getString(RequestParams::PARAM_TYPE_BODY, 'nome'),
            'tipo' => $p->getString(RequestParams::PARAM_TYPE_BODY, 'tipo'),
            'categoria' => $p->getString(RequestParams::PARAM_TYPE_BODY, 'categoria', 'OUTRA'),
            'cicloTrabalho' => $p->getInt(RequestParams::PARAM_TYPE_BODY, 'cicloTrabalho', 1),
            'cicloFolga' => $p->getInt(RequestParams::PARAM_TYPE_BODY, 'cicloFolga', 1),
            'trabalhaFeriado' => $p->getBooleanOrNull(RequestParams::PARAM_TYPE_BODY, 'trabalhaFeriado'),
            'ativa' => $p->getBoolean(RequestParams::PARAM_TYPE_BODY, 'ativa', true),
            'observacao' => $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'observacao'),
            'jornadas' => $p->getArray(RequestParams::PARAM_TYPE_BODY, 'jornadas'),
        ];
        foreach ($dados['jornadas'] as $j) {
            if (!is_array($j) || !isset($j['dia']) || !is_array($j['horarios'] ?? null)) {
                throw $this->getBadRequestException('Cada jornada precisa do dia e dos horarios');
            }
        }
        $repo = $this->repo();
        $antes = $id === null ? null : $repo->buscarEscala($id);
        try {
            $id = $repo->salvarEscala($id, $dados);
        } catch (InvalidArgumentException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        $depois = $this->repo()->buscarEscala($id);
        $repo->auditar('ESCALA', $id, $antes === null ? 'ESCALA_CRIADA' : 'ESCALA_ALTERADA', $antes, $depois, $this->getAuthUser()->getUserId());
        return new EndpointResourceResult(ArrayModel::class, $depois);
    }

    /**
     * @return ParamRule[]
     */
    private function regrasDoCorpo(): array
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        return [
            new ParamRule('nome', new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [1, 120])),
            new ParamRule('tipo', new Rule(Rules::IN, [Escala::TIPOS])),
            $opcional(new ParamRule('categoria', new Rule(Rules::IN, [Escala::CATEGORIAS]))),
            $opcional(new ParamRule('cicloTrabalho', new Rule(Rules::BETWEEN, [1, 14]))),
            $opcional(new ParamRule('cicloFolga', new Rule(Rules::BETWEEN, [1, 14]))),
            $opcional(new ParamRule('trabalhaFeriado', new Rule(Rules::BOOL_TYPE))),
            $opcional(new ParamRule('ativa', new Rule(Rules::BOOL_TYPE))),
            $opcional(new ParamRule('observacao', new Rule(Rules::LENGTH, [null, 500]))),
            new ParamRule('jornadas', new Rule(Rules::ARRAY_TYPE)),
        ];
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
