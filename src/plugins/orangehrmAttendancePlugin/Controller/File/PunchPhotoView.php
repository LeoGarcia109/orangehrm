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

namespace OrangeHRM\Attendance\Controller\File;

use OrangeHRM\Attendance\Service\PunchPhotoService;
use OrangeHRM\Core\Controller\AbstractFileController;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\UserRoleManagerTrait;
use OrangeHRM\Entity\Employee;
use OrangeHRM\Framework\Http\Request;
use OrangeHRM\Framework\Http\Response;

/**
 * BR (022): a foto de uma batida, para o <img> da tela do gestor / RH.
 *
 * E' o rosto de uma pessoa: ve quem bateu e quem ja' enxerga os registros
 * dela pelo papel (Admin e RH, todos; Supervisor, a equipe). Qualquer outro
 * recebe a mesma resposta de foto inexistente.
 *
 * O cabecalho X-Integridade diz se o arquivo ainda confere com a assinatura
 * gravada na batida (integra | violada).
 */
class PunchPhotoView extends AbstractFileController
{
    use AuthUserTrait;
    use UserRoleManagerTrait;

    public function handle(Request $request): Response
    {
        $response = $this->getResponse();
        $recordId = (int)$request->attributes->get('id');
        $punch = (string)$request->attributes->get('punch');

        $service = new PunchPhotoService();
        $row = $recordId > 0 && in_array($punch, ['IN', 'OUT'], true) ? $service->find($recordId, $punch) : null;
        if ($row === null || !$this->mayView((int)$row['employee_id'])) {
            return $this->handleBadRequest($response);
        }

        $content = $service->read($row);
        if ($content === null) {
            return $this->handleBadRequest($response);
        }

        $response->setContent($content);
        $response->headers->set('Content-Type', $row['mime_type']);
        $response->headers->set('Content-Length', (string)strlen($content));
        $response->headers->set('Content-Disposition', 'inline');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->headers->set('X-Integridade', $service->integrity($row));

        return $response;
    }

    private function mayView(int $owner): bool
    {
        if ($this->getAuthUser()->getEmpNumber() === $owner) {
            return true;
        }
        return in_array(
            $owner,
            array_map('intval', $this->getUserRoleManager()->getAccessibleEntityIds(Employee::class)),
            true
        );
    }
}
