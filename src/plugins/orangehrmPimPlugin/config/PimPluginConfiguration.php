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

use OrangeHRM\Core\Traits\EventDispatcherTrait;
use OrangeHRM\Core\Traits\ServiceContainerTrait;
use OrangeHRM\Framework\Console\Console;
use OrangeHRM\Framework\Console\ConsoleConfigurationInterface;
use OrangeHRM\Framework\Http\Request;
use OrangeHRM\Framework\PluginConfigurationInterface;
use OrangeHRM\Framework\Services;
use OrangeHRM\Pim\Command\ErpCargaCommand;
use OrangeHRM\Pim\Service\EmployeeSalaryService;
use OrangeHRM\Pim\Service\EmployeeService;
use OrangeHRM\Pim\Subscriber\ErpAvisoSubscriber;

class PimPluginConfiguration implements PluginConfigurationInterface, ConsoleConfigurationInterface
{
    use ServiceContainerTrait;
    use EventDispatcherTrait;

    /**
     * @inheritDoc
     */
    public function initialize(Request $request): void
    {
        $this->getContainer()->register(
            Services::EMPLOYEE_SERVICE,
            EmployeeService::class
        );
        $this->getContainer()->register(
            Services::EMPLOYEE_SALARY_SERVICE,
            EmployeeSalaryService::class
        );
        // BR: avisa o ERP quando uma ficha ou unidade muda (ErpAvisoSubscriber).
        $this->getEventDispatcher()->addSubscriber(new ErpAvisoSubscriber());
    }

    /**
     * BR: carga inicial do ERP (ErpCargaCommand).
     */
    public function registerCommands(Console $console): void
    {
        $console->add(new ErpCargaCommand());
    }
}
