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

namespace OrangeHRM\Attendance\Controller\PublicAccess;

use DateTime;
use OrangeHRM\Attendance\Exception\AttendanceServiceException;
use OrangeHRM\Attendance\Exception\PunchOwnershipException;
use OrangeHRM\Attendance\Service\Access\KioskService;
use OrangeHRM\Attendance\Service\PunchCorrectionRequestService;
use OrangeHRM\Core\Api\V2\Exception\BadRequestException;
use OrangeHRM\Core\Api\V2\Exception\NotImplementedException;
use OrangeHRM\Core\Api\V2\Exception\RecordNotFoundException;
use OrangeHRM\Core\Api\V2\Request;
use OrangeHRM\Core\Api\V2\Response;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Controller\PublicControllerInterface;
use OrangeHRM\Core\Controller\Rest\V2\AbstractRestController;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Entity\AttendanceRecord;

/**
 * BR (026): a API do computador do posto. O aparelho manda o token no
 * cabecalho X-Br-Kiosk; aparelho revogado ou desconhecido = 404.
 *
 * GET  /attendance/brQuiosque/api                       posto do aparelho
 * POST /attendance/brQuiosque/api {action: punch, cpf, pin, photo}
 * POST /attendance/brQuiosque/api {action: records, cpf, pin}
 * POST /attendance/brQuiosque/api {action: correction, cpf, pin, recordId?,
 *      punchInDate, punchInTime, punchOutDate, punchOutTime, reason}
 */
class KioskPublicRestController extends AbstractRestController implements PublicControllerInterface
{
    use EntityManagerHelperTrait;

    private ?KioskService $service = null;

    protected function handleGetRequest(Request $request): Response
    {
        $device = $this->device($request);
        return new Response(['unit' => $device['unit'], 'name' => $device['name']]);
    }

    protected function handlePostRequest(Request $request): Response
    {
        $device = $this->device($request);
        $b = $request->getBody();
        $str = static fn ($v) => is_string($v) ? $v : null;
        try {
            $employee = $this->service()->identify($device, $str($b->get('cpf')), $str($b->get('pin')));
            switch ($b->get('action')) {
                case 'punch':
                    return new Response($this->service()->punch($device, $employee, $str($b->get('photo'))));
                case 'records':
                    return new Response([
                        'firstName' => $employee->getFirstName(),
                        'records' => $this->service()->recentRecords($employee),
                    ]);
                case 'correction':
                    $record = null;
                    $recordId = $b->get('recordId');
                    if ($recordId !== null) {
                        $record = $this->getEntityManager()->find(AttendanceRecord::class, (int)$recordId);
                        if (!$record instanceof AttendanceRecord) {
                            throw new BadRequestException('Batida nao encontrada.');
                        }
                    }
                    $zone = PunchCorrectionRequestService::zone(KioskService::OFFSET);
                    $time = static function ($d, $t) use ($zone, $str) {
                        $d = $str($d);
                        $t = $str($t);
                        if (!$d || !$t || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !preg_match('/^\d{2}:\d{2}$/', $t)) {
                            return null;
                        }
                        return new DateTime("$d $t", $zone);
                    };
                    $reason = trim((string)$str($b->get('reason')));
                    if ($reason === '') {
                        throw new BadRequestException('Escolha o motivo.');
                    }
                    $r = (new PunchCorrectionRequestService())->request(
                        $employee->getEmpNumber(),
                        $record,
                        $time($b->get('punchInDate'), $b->get('punchInTime')),
                        $time($b->get('punchOutDate'), $b->get('punchOutTime')),
                        $reason,
                        KioskService::OFFSET,
                        KioskService::TIMEZONE,
                        'computador do posto ' . $device['unit']
                    );
                    return new Response(['id' => $r->getId(), 'firstName' => $employee->getFirstName()]);
            }
        } catch (PunchOwnershipException $e) {
            throw new BadRequestException($e->getMessage());
        } catch (AttendanceServiceException $e) {
            throw new BadRequestException($e->getMessage());
        }
        throw new BadRequestException('Pedido invalido.');
    }

    protected function handlePutRequest(Request $request): Response
    {
        throw new NotImplementedException();
    }

    protected function handleDeleteRequest(Request $request): Response
    {
        throw new NotImplementedException();
    }

    private function device(Request $request): array
    {
        $token = $request->getHttpRequest()->headers->get('X-Br-Kiosk');
        $device = $this->service()->findDevice($token);
        if ($device === null) {
            throw new RecordNotFoundException('Este computador nao esta registrado como ponto do posto.');
        }
        return $device;
    }

    private function service(): KioskService
    {
        return $this->service ??= new KioskService();
    }

    protected function initGetValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }

    protected function initPostValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }

    protected function initPutValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }

    protected function initDeleteValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }
}
