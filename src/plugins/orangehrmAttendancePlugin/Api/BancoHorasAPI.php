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
use OrangeHRM\Attendance\Service\Escala\BancoDeHoras;
use OrangeHRM\Attendance\Service\Escala\BancoHorasRepositorio;
use OrangeHRM\Attendance\Service\Escala\BancoHorasService;
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;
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
 * BR (030): o saldo do banco de horas de cada pessoa no periodo (20 a 19).
 *
 * GET /api/v2/attendance/br/banco-horas?dia=2026-12-10&empNumber=&comBatidas=true
 *   dia        - qualquer dia do periodo (padrao: hoje)
 *   comBatidas - so' quem bateu ponto no Orange desde o inicio do banco (ou tem movimento)
 *
 * O apurado vai ate' a vespera (ou o fim do periodo, se ja' acabou).
 */
class BancoHorasAPI extends Endpoint implements CollectionEndpoint
{
    use EntityManagerHelperTrait;
    use UserRoleManagerTrait;

    public static function servico(\Doctrine\DBAL\Connection $db): BancoHorasService
    {
        return new BancoHorasService(new EscalaRepositorio($db), new BancoHorasRepositorio($db));
    }

    /**
     * @return int[]
     */
    public function acessiveis(): array
    {
        return array_map('intval', $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class));
    }

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $p = $this->getRequestParams();
        $servico = self::servico($this->getEntityManager()->getConnection());
        $dia = $p->getDateTimeOrNull(RequestParams::PARAM_TYPE_QUERY, 'dia') ?? new DateTimeImmutable('today');
        [$ini, $fim] = $servico->periodoDe($dia);
        [$inicioBanco, $definido] = $servico->inicioDoBanco();
        $itens = $servico->saldos(
            $dia,
            $this->acessiveis(),
            $p->getIntOrNull(RequestParams::PARAM_TYPE_QUERY, 'empNumber'),
            $p->getBooleanOrNull(RequestParams::PARAM_TYPE_QUERY, 'comBatidas') !== false
        );
        $vespera = (new DateTimeImmutable('today'))->modify('-1 day');
        return new EndpointCollectionResult(
            ArrayModel::class,
            $itens,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => count($itens),
                'inicio' => $ini->format('Y-m-d'),
                'fim' => $fim->format('Y-m-d'),
                'ate' => ($fim < $vespera ? $fim : $vespera)->format('Y-m-d'),
                'inicioBanco' => $inicioBanco,
                'inicioBancoDefinido' => $definido,
                'vencimento' => $servico->regra()->bhVencimento(),
                'validadeMeses' => (int)$servico->regra()->get('bhValidadeMeses'),
                'tipos' => BancoDeHoras::TIPOS,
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
            $opcional(new ParamRule('comBatidas', new Rule(Rules::BOOL_VAL))),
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
