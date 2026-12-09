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

namespace OrangeHRM\Core\Authorization\UserRole;

use OrangeHRM\Entity\User;
use OrangeHRM\Entity\UserRole;

/**
 * BR: o perfil RH (br-customizations/attendance-br/migrations/019_perfil_rh.sql).
 *
 * Enxerga as mesmas pessoas, vagas, avaliacoes e projetos que o Admin; as
 * telas e permissoes saem do banco, copiadas do Admin sem as de sistema. A
 * unica diferenca aqui: usuarios e perfis de acesso ficam fora do alcance,
 * para o RH nao conseguir criar um Admin e passar por cima do proprio perfil.
 */
class RhUserRole extends AdminUserRole
{
    protected function getAccessibleIdsForEntity(string $entityType, array $requiredPermissions = []): array
    {
        if ($entityType === User::class || $entityType === UserRole::class) {
            return [];
        }
        return parent::getAccessibleIdsForEntity($entityType, $requiredPermissions);
    }
}
