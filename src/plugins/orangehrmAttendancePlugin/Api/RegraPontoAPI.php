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
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;
use OrangeHRM\Attendance\Service\Escala\RegraPonto;
use OrangeHRM\Core\Api\CommonParams;
use OrangeHRM\Core\Api\V2\Endpoint;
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
 * BR (021): a regra de ponto vigente (uma so', para todos).
 *
 * GET /api/v2/attendance/br/regra-ponto   - a regra e os periodos (atual e os 6 anteriores)
 * PUT /api/v2/attendance/br/regra-ponto   - altera os parametros
 */
class RegraPontoAPI extends Endpoint implements ResourceEndpoint
{
    use EntityManagerHelperTrait;
    use AuthUserTrait;

    private const NUMEROS = [
        'toleranciaMin' => [0, 60], 'diaFechamento' => [1, 28], 'jornadaMaximaMin' => [60, 1440],
        'interjornadaMin' => [0, 1440], 'intervaloMinimoMin' => [0, 240], 'bhValidadeMeses' => [1, 24],
        'heFase1Pct' => [0, 300], 'heFase2Pct' => [0, 300], 'heExcedentePct' => [0, 300],
        'alertaHeDiaMin' => [0, 1440], 'alertaHeSemanaMin' => [0, 10080], 'alertaSaldoNegativoMin' => [0, 1440],
    ];
    private const BOOLEANOS = ['noturnaFicta', 'heAtiva', 'alertaSaldoNegativoAtivo'];
    private const HORARIOS = ['noturnaInicio', 'noturnaFim'];

    private function repo(): EscalaRepositorio
    {
        return new EscalaRepositorio($this->getEntityManager()->getConnection());
    }

    /**
     * @inheritDoc
     */
    public function getOne(): EndpointResult
    {
        $repo = $this->repo();
        $regra = $repo->regraVigente();
        $linha = $repo->linhaRegra();

        $periodos = [];
        [$ini, $fim] = $regra->periodoDe(new DateTimeImmutable('today'));
        for ($i = 0; $i < 7; $i++) {
            $periodos[] = ['inicio' => $ini->format('Y-m-d'), 'fim' => $fim->format('Y-m-d'), 'atual' => $i === 0];
            [$ini, $fim] = $regra->periodoDe($ini->modify('-1 day'));
        }
        return new EndpointResourceResult(
            ArrayModel::class,
            $regra->toArray() + [
                'vigenteDesde' => $linha['vigente_desde'] ?? null,
                'atualizadoEm' => $linha['atualizado_em'] ?? null,
            ],
            new ParameterBag(['periodos' => $periodos, 'padrao' => RegraPonto::PADRAO])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        $r = new ParamRuleCollection();
        $r->addExcludedParamKey(CommonParams::PARAMETER_ID);
        return $r;
    }

    /**
     * @inheritDoc
     */
    public function update(): EndpointResult
    {
        $p = $this->getRequestParams();
        $repo = $this->repo();
        $antes = $repo->regraVigente()->toArray();
        $valores = $antes;
        $valores['nome'] = $p->getString(RequestParams::PARAM_TYPE_BODY, 'nome', $antes['nome']);
        foreach (array_keys(self::NUMEROS) as $c) {
            $valores[$c] = $p->getInt(RequestParams::PARAM_TYPE_BODY, $c, (int)$antes[$c]);
        }
        foreach (self::BOOLEANOS as $c) {
            $valores[$c] = $p->getBoolean(RequestParams::PARAM_TYPE_BODY, $c, (bool)$antes[$c]);
        }
        foreach (self::HORARIOS as $c) {
            $valores[$c] = $p->getString(RequestParams::PARAM_TYPE_BODY, $c, $antes[$c]);
        }
        // 030: banco de horas
        $valores['bhVencimento'] = $p->getString(RequestParams::PARAM_TYPE_BODY, 'bhVencimento', $antes['bhVencimento']);
        if ($p->has(RequestParams::PARAM_TYPE_BODY, 'bhInicio')) {
            $valores['bhInicio'] = $p->getStringOrNull(RequestParams::PARAM_TYPE_BODY, 'bhInicio');
        }
        try {
            $repo->salvarRegra($valores, $this->getAuthUser()->getUserId());
        } catch (InvalidArgumentException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }
        $linha = $repo->linhaRegra();
        $repo->auditar('REGRA', (int)$linha['id'], 'REGRA_ALTERADA', $antes, $repo->regraVigente()->toArray(), $this->getAuthUser()->getUserId());
        return $this->getOne();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        $opcional = fn (ParamRule $r) => $this->getValidationDecorator()->notRequiredParamRule($r);
        $regras = [$opcional(new ParamRule('nome', new Rule(Rules::STRING_TYPE), new Rule(Rules::LENGTH, [1, 120])))];
        foreach (self::NUMEROS as $c => [$min, $max]) {
            $regras[] = $opcional(new ParamRule($c, new Rule(Rules::INT_TYPE), new Rule(Rules::BETWEEN, [$min, $max])));
        }
        foreach (self::BOOLEANOS as $c) {
            $regras[] = $opcional(new ParamRule($c, new Rule(Rules::BOOL_TYPE)));
        }
        foreach (self::HORARIOS as $c) {
            $regras[] = $opcional(new ParamRule($c, new Rule(Rules::REGEX, ['/^([01]\d|2[0-3]):[0-5]\d$/'])));
        }
        $regras[] = $opcional(new ParamRule('bhVencimento', new Rule(Rules::IN, [[RegraPonto::VENCIMENTO_MANTER, RegraPonto::VENCIMENTO_ZERAR]])));
        $regras[] = $opcional(new ParamRule('bhInicio', new Rule(Rules::API_DATE)));
        $r = new ParamRuleCollection(...$regras);
        $r->addExcludedParamKey(CommonParams::PARAMETER_ID);
        return $r;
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
