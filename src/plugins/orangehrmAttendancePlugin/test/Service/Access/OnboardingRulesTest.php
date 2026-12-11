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

namespace OrangeHRM\Tests\Attendance\Service\Access;

use OrangeHRM\Attendance\Service\Access\OnboardingRules;
use OrangeHRM\Tests\Util\TestCase;

/**
 * @group Attendance
 */
class OnboardingRulesTest extends TestCase
{
    private function complete(): array
    {
        return [
            'nomeMae' => 'Maria', 'nascimento' => '1999-03-02', 'genero' => 'F', 'estadoCivil' => 'Solteiro(a)',
            'escolaridade' => 'Medio completo', 'nacionalidade' => 'Brasileira', 'naturalidade' => 'Itabuna/BA',
            'cep' => '45600-000', 'logradouro' => 'Rua A', 'numero' => '10', 'bairro' => 'Centro', 'cidade' => 'Itabuna',
            'uf' => 'ba', 'rg' => '1234567', 'rgOrgao' => 'SSP/BA', 'titulo' => '123', 'pis' => '120.5474.789-2',
            'celular' => '(73) 99999-0000', 'emergenciaNome' => 'Joao', 'emergenciaTelefone' => '73 98888-0000',
        ];
    }

    public function testACompleteFormHasNothingMissing(): void
    {
        $this->assertSame([], OnboardingRules::missingFields($this->complete()));
    }

    public function testMissingAndWrongFieldsAreNamed(): void
    {
        $d = $this->complete();
        unset($d['nomeMae']);
        $d['cep'] = '123';
        $d['pis'] = '11111111111';
        $missing = OnboardingRules::missingFields($d);
        $this->assertContains('Nome da mae', $missing);
        $this->assertContains('CEP com 8 numeros', $missing);
        $this->assertContains('PIS valido', $missing);
    }

    public function testPisCheckDigit(): void
    {
        $this->assertTrue(OnboardingRules::validPis('12054747892'));
        $this->assertFalse(OnboardingRules::validPis('12054747891'));
        $this->assertFalse(OnboardingRules::validPis('00000000000'));
    }

    public function testCleanKeepsOnlyKnownShortText(): void
    {
        $clean = OnboardingRules::clean(['nomeMae' => '  Maria ', 'hack' => 'x', 'cidade' => ['a'], 'uf' => '']);
        $this->assertSame(['nomeMae' => 'Maria'], $clean);
    }

    public function testDocsRequiredForSubmissionAndApproval(): void
    {
        $cfg = OnboardingRules::DEFAULT_DOCS;
        $status = ['ctps' => 'ENVIADO', 'inss_pis' => 'APROVADO', 'residencia' => 'RECUSADO'];
        $missing = OnboardingRules::missingDocs($cfg, $status);
        $this->assertContains('Comprovante de residencia', $missing);
        $this->assertContains('RG com CPF ou CNH', $missing);
        $this->assertNotContains('PDF do app Meu INSS com o PIS', $missing);
        $pending = OnboardingRules::readyToApprove($cfg, $status);
        $this->assertContains('Extrato da carteira de trabalho digital (PDF)', $pending);
        $this->assertNotContains('PDF do app Meu INSS com o PIS', $pending);
    }

    public function testEmployeeColumns(): void
    {
        $cols = OnboardingRules::employeeColumns($this->complete());
        $this->assertSame('1999-03-02', $cols['emp_birthday']);
        $this->assertSame(2, $cols['emp_gender']);
        $this->assertSame('Single', $cols['emp_marital_status']);
        $this->assertSame('Rua A, 10', $cols['emp_street1']);
        $this->assertSame('Centro', $cols['emp_street2']);
        $this->assertSame('BA', $cols['provin_code']);
        $this->assertSame('45600000', $cols['emp_zipcode']);
        $this->assertSame('12054747892', $cols['pis_number']);
        $this->assertSame('1234567 SSP/BA', $cols['emp_other_id']);
    }

    public function testDocsConfigIsNormalized(): void
    {
        $cfg = OnboardingRules::normalizeDocsConfig([
            ['code' => 'CTPS', 'label' => 'Carteira', 'required' => 1],
            ['code' => 'ctps', 'label' => 'duplicado'],
            ['code' => '', 'label' => 'sem codigo'],
            'lixo',
        ]);
        $this->assertSame([['code' => 'ctps', 'label' => 'Carteira', 'required' => true]], $cfg);
    }
}
