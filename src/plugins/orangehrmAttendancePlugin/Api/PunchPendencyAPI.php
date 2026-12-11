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

use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Service\BrAccessScope;
use OrangeHRM\Attendance\Service\PunchOwnershipRules;
use OrangeHRM\Attendance\Exception\PunchOwnershipException;
use OrangeHRM\Attendance\Service\PunchPendencyRules;
use OrangeHRM\Attendance\Service\PunchPendencyService;
use OrangeHRM\Attendance\Service\PunchPhotoService;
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
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\Employee;

/**
 * BR (022): batidas que foram para aprovacao.
 *
 * GET /api/v2/attendance/br/punch-pendencies           - as do proprio funcionario
 * GET /api/v2/attendance/br/punch-pendencies?queue=1   - a fila do gestor / RH
 * PUT /api/v2/attendance/br/punch-pendencies           - justificar (o dono),
 *                                                        aprovar ou recusar (gestor / RH)
 *
 * A permissao do Orange e' por API e verbo; a fila e' recortada aqui pelo
 * que o papel enxerga: Admin e RH, todos; Supervisor, a equipe; ESS, ninguem.
 * Decidir: so' Admin e RH (023); o Supervisor ve a fila da equipe mas nao decide.
 */
class PunchPendencyAPI extends Endpoint implements CollectionEndpoint, ResourceEndpoint
{
    use AuthUserTrait;
    use EntityManagerHelperTrait;
    use UserRoleManagerTrait;

    public const PARAMETER_ID = 'id';
    public const PARAMETER_QUEUE = 'queue';
    public const PARAMETER_STATUS = 'status';
    public const PARAMETER_ACTION = 'action';
    public const PARAMETER_JUSTIFICATION = 'justification';
    public const PARAMETER_JUSTIFICATION_NOTE = 'justificationNote';
    public const PARAMETER_NOTE = 'note';

    public const ACTION_JUSTIFY = 'justify';
    public const ACTION_APPROVE = 'approve';
    public const ACTION_REJECT = 'reject';

    public const PARAM_RULE_NOTE_MAX_LENGTH = 2000;

    /**
     * @inheritDoc
     */
    public function getAll(): EndpointResult
    {
        $service = new PunchPendencyService();
        $queue = $this->getRequestParams()->getBooleanOrNull(
            RequestParams::PARAM_TYPE_QUERY,
            self::PARAMETER_QUEUE
        ) === true;

        if ($queue) {
            $status = $this->getRequestParams()->getStringOrNull(
                RequestParams::PARAM_TYPE_QUERY,
                self::PARAMETER_STATUS
            );
            $items = $service->listQueue(
                $status,
                array_map('intval', $this->getAccessibleEmpNumbers())
            );
            $items = BrAccessScope::restrictToEmployees($items, $this->getAccessibleEmpNumbers());
        } else {
            $empNumber = $this->getAuthUser()->getEmpNumber();
            $items = $empNumber === null ? [] : $service->listForEmployee($empNumber);
        }

        $items = $this->withPhotos($items, $queue);
        $me = $this->getAuthUser()->getEmpNumber();
        // BR (023): so' RH e Admin decidem; o gestor (Supervisor) so' acompanha.
        $isApprover = PunchOwnershipRules::isApprover((string)$this->getAuthUser()->getUserRoleName());
        foreach ($items as &$item) {
            $item['canDecide'] = $queue
                && $isApprover
                && $item['status'] === PunchPendencyRules::STATUS_PENDING
                && $item['employeeId'] !== $me;
        }
        unset($item);

        return new EndpointCollectionResult(
            ArrayModel::class,
            $items,
            new ParameterBag([
                CommonParams::PARAMETER_TOTAL => count($items),
                'pending' => count(array_filter(
                    $items,
                    static fn (array $i) => $i['status'] === PunchPendencyRules::STATUS_PENDING
                )),
                'reasons' => PunchPendencyRules::reasons(),
                'justifications' => array_map(
                    static fn (string $code) => [
                        'code' => $code,
                        'needsNote' => PunchPendencyRules::justificationNeedsNote($code),
                        'managerOnly' => PunchPendencyRules::justificationManagerOnly($code),
                    ],
                    PunchPendencyRules::justifications()
                ),
            ])
        );
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetAll(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            // Query string: BOOL_VAL sem notRequiredParamRule (ver
            // BrOptionalFlagValidationTest).
            new ParamRule(self::PARAMETER_QUEUE, new Rule(Rules::BOOL_VAL)),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_STATUS,
                    new Rule(Rules::IN, [[
                        PunchPendencyRules::STATUS_PENDING,
                        PunchPendencyRules::STATUS_APPROVED,
                        PunchPendencyRules::STATUS_REJECTED,
                    ]])
                )
            ),
        );
    }

    /**
     * @inheritDoc
     */
    public function update(): EndpointResult
    {
        $service = new PunchPendencyService();
        $id = $this->getRequestParams()->getInt(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_ID);
        $pendency = $service->find($id);
        $me = $this->getAuthUser()->getEmpNumber();

        // Nao encontrada e nao e' sua respondem igual: o id nao serve para
        // sondar batida dos outros.
        if ($pendency === null
            || ($pendency['employeeId'] !== $me
                && !BrAccessScope::canSee($pendency['employeeId'], $this->getAccessibleEmpNumbers()))
        ) {
            throw $this->getRecordNotFoundException();
        }

        $action = $this->getRequestParams()->getString(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_ACTION);
        $justification = $this->getRequestParams()->getStringOrNull(
            RequestParams::PARAM_TYPE_BODY,
            self::PARAMETER_JUSTIFICATION
        );
        $justificationNote = $this->getRequestParams()->getStringOrNull(
            RequestParams::PARAM_TYPE_BODY,
            self::PARAMETER_JUSTIFICATION_NOTE
        );
        $note = $this->getRequestParams()->getStringOrNull(RequestParams::PARAM_TYPE_BODY, self::PARAMETER_NOTE);

        try {
            if ($action === self::ACTION_JUSTIFY) {
                if ($me === null || $justification === null) {
                    throw $this->getBadRequestException('Escolha a justificativa.');
                }
                $service->justify($pendency, $justification, $justificationNote ?? $note, $me);
            } else {
                if (!PunchOwnershipRules::isApprover((string)$this->getAuthUser()->getUserRoleName())) {
                    throw $this->getForbiddenException(PunchOwnershipException::notAnApprover()->getMessage());
                }
                $service->decide(
                    $pendency,
                    $action === self::ACTION_APPROVE
                        ? PunchPendencyRules::STATUS_APPROVED
                        : PunchPendencyRules::STATUS_REJECTED,
                    $note,
                    $justification,
                    $justificationNote,
                    $me,
                    $this->getAuthUser()->getUserId()
                );
            }
        } catch (AttendanceServiceException $e) {
            throw $this->getBadRequestException($e->getMessage());
        }

        $fresh = $this->withPhotos([$service->find($id)], true)[0];
        return new EndpointResourceResult(ArrayModel::class, $fresh);
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForUpdate(): ParamRuleCollection
    {
        return new ParamRuleCollection(
            new ParamRule(self::PARAMETER_ID, new Rule(Rules::POSITIVE)),
            new ParamRule(
                self::PARAMETER_ACTION,
                new Rule(Rules::IN, [[self::ACTION_JUSTIFY, self::ACTION_APPROVE, self::ACTION_REJECT]])
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_JUSTIFICATION,
                    new Rule(Rules::IN, [PunchPendencyRules::justifications()])
                )
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_JUSTIFICATION_NOTE,
                    new Rule(Rules::STRING_TYPE),
                    new Rule(Rules::LENGTH, [null, self::PARAM_RULE_NOTE_MAX_LENGTH])
                )
            ),
            $this->getValidationDecorator()->notRequiredParamRule(
                new ParamRule(
                    self::PARAMETER_NOTE,
                    new Rule(Rules::STRING_TYPE),
                    new Rule(Rules::LENGTH, [null, self::PARAM_RULE_NOTE_MAX_LENGTH])
                )
            ),
        );
    }

    /**
     * Nao servido: a leitura e' pela lista. ResourceEndpoint existe por causa
     * do update() -- o controlador REST so' roda PUT em ResourceEndpoint.
     *
     * @inheritDoc
     */
    public function getOne(): EndpointResult
    {
        throw $this->getNotImplementedException();
    }

    /**
     * @inheritDoc
     */
    public function getValidationRuleForGetOne(): ParamRuleCollection
    {
        throw $this->getNotImplementedException();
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

    /**
     * @param array[] $items
     * @return array[]
     */
    private function withPhotos(array $items, bool $checkIntegrity): array
    {
        $photos = (new PunchPhotoService())->forRecords(
            array_map(static fn (array $i) => $i['recordId'], $items),
            $checkIntegrity
        );
        foreach ($items as &$item) {
            $photo = $photos[$item['recordId']][$item['punch']] ?? null;
            $item['hasPhoto'] = $photo !== null;
            $item['photoIntegrity'] = $photo['integrity'] ?? null;
        }
        unset($item);
        return $items;
    }

    /**
     * @return array<int|string>
     */
    private function getAccessibleEmpNumbers(): array
    {
        return $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class);
    }
}
