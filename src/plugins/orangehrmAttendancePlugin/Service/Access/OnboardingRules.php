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

namespace OrangeHRM\Attendance\Service\Access;

/**
 * BR (027): a ficha de admissao preenchida pelo proprio admitido (campos do
 * Onboard da Solides, docs/rh/solides-rh-como-o-hrr-usa.md secao B) e os
 * documentos. Sem banco nem framework.
 */
final class OnboardingRules
{
    public const STATUS_DRAFT = 'RASCUNHO';
    public const STATUS_SUBMITTED = 'ENVIADO';
    public const STATUS_RETURNED = 'DEVOLVIDO';
    public const STATUS_APPROVED = 'APROVADO';

    public const DOC_SENT = 'ENVIADO';
    public const DOC_APPROVED = 'APROVADO';
    public const DOC_REJECTED = 'RECUSADO';

    /** Campos da ficha: chave => [rotulo, obrigatorio]. */
    public const FIELDS = [
        'nomeMae' => ['Nome da mae', true],
        'nomePai' => ['Nome do pai', false],
        'nascimento' => ['Data de nascimento', true],
        'genero' => ['Genero', true],
        'estadoCivil' => ['Estado civil', true],
        'escolaridade' => ['Escolaridade', true],
        'curso' => ['Curso', false],
        'nacionalidade' => ['Nacionalidade', true],
        'naturalidade' => ['Naturalidade (cidade/UF onde nasceu)', true],
        'racaEtnia' => ['Raca/etnia', false],
        'pcd' => ['Pessoa com deficiencia', false],
        'cep' => ['CEP', true],
        'logradouro' => ['Rua', true],
        'numero' => ['Numero', true],
        'complemento' => ['Complemento', false],
        'bairro' => ['Bairro', true],
        'cidade' => ['Cidade', true],
        'uf' => ['Estado (UF)', true],
        'rg' => ['RG', true],
        'rgOrgao' => ['Orgao emissor do RG', true],
        'rgData' => ['Data de expedicao do RG', false],
        'cnh' => ['CNH', false],
        'cnhValidade' => ['Validade da CNH', false],
        'reservista' => ['Reservista', false],
        'titulo' => ['Titulo de eleitor', true],
        'tituloZona' => ['Zona', false],
        'tituloSecao' => ['Secao', false],
        'pis' => ['PIS', true],
        'ctps' => ['Numero da CTPS', false],
        'ctpsSerie' => ['Serie da CTPS', false],
        'banco' => ['Banco', false],
        'agencia' => ['Agencia', false],
        'conta' => ['Conta', false],
        'celular' => ['Celular', true],
        'telefone' => ['Telefone', false],
        'email' => ['E-mail pessoal', false],
        'emergenciaNome' => ['Contato de emergencia (nome)', true],
        'emergenciaParentesco' => ['Contato de emergencia (parentesco)', false],
        'emergenciaTelefone' => ['Contato de emergencia (telefone)', true],
        'filhos' => ['Quantidade de filhos', false],
    ];

    /** Documentos padrao (o RH muda quais sao obrigatorios). */
    public const DEFAULT_DOCS = [
        ['code' => 'ctps', 'label' => 'Extrato da carteira de trabalho digital (PDF)', 'required' => true],
        ['code' => 'inss_pis', 'label' => 'PDF do app Meu INSS com o PIS', 'required' => true],
        ['code' => 'residencia', 'label' => 'Comprovante de residencia', 'required' => true],
        ['code' => 'rg_cpf', 'label' => 'RG com CPF ou CNH', 'required' => true],
        ['code' => 'titulo', 'label' => 'Titulo de eleitor', 'required' => false],
        ['code' => 'escolaridade', 'label' => 'Comprovante de escolaridade ou historico escolar', 'required' => false],
        ['code' => 'filhos', 'label' => 'Certidao de nascimento de filhos e dependentes', 'required' => false],
        ['code' => 'antecedentes', 'label' => 'Certidao de antecedentes criminais (site da Policia Federal)', 'required' => false],
    ];

    public const MAX_DOC_BYTES = 8 * 1024 * 1024;
    public const DOC_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * So' as chaves conhecidas, como texto curto.
     */
    public static function clean(array $data): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $_) {
            if (array_key_exists($key, $data) && $data[$key] !== null && !is_array($data[$key])) {
                $v = trim((string)$data[$key]);
                if ($v !== '') {
                    $out[$key] = mb_substr($v, 0, 120);
                }
            }
        }
        return $out;
    }

    /**
     * @return string[] rotulos dos campos obrigatorios que faltam ou estao errados
     */
    public static function missingFields(array $data): array
    {
        $missing = [];
        foreach (self::FIELDS as $key => [$label, $required]) {
            if ($required && trim((string)($data[$key] ?? '')) === '') {
                $missing[] = $label;
            }
        }
        if (!empty($data['nascimento']) && !self::isDate($data['nascimento'])) {
            $missing[] = 'Data de nascimento (use o calendario)';
        }
        if (!empty($data['cep']) && strlen(AccessRules::digits($data['cep'])) !== 8) {
            $missing[] = 'CEP com 8 numeros';
        }
        if (!empty($data['pis']) && !self::validPis($data['pis'])) {
            $missing[] = 'PIS valido';
        }
        return $missing;
    }

    /**
     * @param array $docsConfig lista {code, label, required}
     * @param array<string, string> $docStatus code => status do ultimo envio
     * @return string[] rotulos dos documentos obrigatorios sem envio valido
     */
    public static function missingDocs(array $docsConfig, array $docStatus): array
    {
        $missing = [];
        foreach ($docsConfig as $doc) {
            $status = $docStatus[$doc['code']] ?? null;
            if (!empty($doc['required']) && !in_array($status, [self::DOC_SENT, self::DOC_APPROVED], true)) {
                $missing[] = $doc['label'];
            }
        }
        return $missing;
    }

    /**
     * A ficha so' pode ser aprovada com todos os documentos obrigatorios aprovados.
     */
    public static function readyToApprove(array $docsConfig, array $docStatus): array
    {
        $pending = [];
        foreach ($docsConfig as $doc) {
            if (!empty($doc['required']) && ($docStatus[$doc['code']] ?? null) !== self::DOC_APPROVED) {
                $pending[] = $doc['label'];
            }
        }
        return $pending;
    }

    /**
     * Configuracao de documentos vinda da tela do RH.
     */
    public static function normalizeDocsConfig(array $docs): array
    {
        $out = [];
        foreach ($docs as $doc) {
            if (!is_array($doc) || empty($doc['code']) || empty($doc['label'])) {
                continue;
            }
            $code = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$doc['code']));
            if ($code === '' || isset($out[$code])) {
                continue;
            }
            $out[$code] = [
                'code' => $code,
                'label' => mb_substr(trim((string)$doc['label']), 0, 120),
                'required' => (bool)($doc['required'] ?? false),
            ];
        }
        return array_values($out);
    }

    /**
     * Campos da ficha que vao para as colunas do Orange na aprovacao.
     */
    public static function employeeColumns(array $d): array
    {
        $cols = [];
        if (!empty($d['nascimento']) && self::isDate($d['nascimento'])) {
            $cols['emp_birthday'] = $d['nascimento'];
        }
        if (!empty($d['genero'])) {
            $g = strtoupper(substr($d['genero'], 0, 1));
            if ($g === 'M' || $g === 'F') {
                $cols['emp_gender'] = $g === 'M' ? 1 : 2;
            }
        }
        if (!empty($d['estadoCivil'])) {
            $ec = mb_strtolower($d['estadoCivil']);
            $cols['emp_marital_status'] = str_starts_with($ec, 'solteir') ? 'Single'
                : (str_starts_with($ec, 'casad') ? 'Married' : 'Other');
        }
        if (!empty($d['logradouro'])) {
            $cols['emp_street1'] = mb_substr(trim($d['logradouro'] . (!empty($d['numero']) ? ', ' . $d['numero'] : '')), 0, 100);
        }
        $street2 = trim(implode(' - ', array_filter([$d['complemento'] ?? null, $d['bairro'] ?? null])));
        if ($street2 !== '') {
            $cols['emp_street2'] = mb_substr($street2, 0, 100);
        }
        if (!empty($d['cidade'])) {
            $cols['city_code'] = $d['cidade'];
        }
        if (!empty($d['uf'])) {
            $cols['provin_code'] = strtoupper(mb_substr($d['uf'], 0, 2));
        }
        if (!empty($d['cep'])) {
            $cols['emp_zipcode'] = AccessRules::digits($d['cep']);
            $cols['coun_code'] = 'BR';
        }
        if (!empty($d['rg'])) {
            $cols['emp_other_id'] = mb_substr(trim($d['rg'] . ' ' . ($d['rgOrgao'] ?? '')), 0, 100);
        }
        if (!empty($d['pis']) && self::validPis($d['pis'])) {
            $cols['pis_number'] = AccessRules::digits($d['pis']);
        }
        if (!empty($d['cnh'])) {
            $cols['emp_dri_lice_num'] = $d['cnh'];
        }
        if (!empty($d['cnhValidade']) && self::isDate($d['cnhValidade'])) {
            $cols['emp_dri_lice_exp_date'] = $d['cnhValidade'];
        }
        if (!empty($d['reservista'])) {
            $cols['emp_military_service'] = $d['reservista'];
        }
        if (!empty($d['celular'])) {
            $cols['emp_mobile'] = mb_substr($d['celular'], 0, 50);
        }
        if (!empty($d['telefone'])) {
            $cols['emp_hm_telephone'] = mb_substr($d['telefone'], 0, 50);
        }
        if (!empty($d['email']) && filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $cols['emp_oth_email'] = mb_substr($d['email'], 0, 50);
        }
        return $cols;
    }

    public static function isDate(string $v): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v;
    }

    /**
     * PIS/PASEP/NIT: 11 digitos com digito verificador.
     */
    public static function validPis(string $value): bool
    {
        $d = AccessRules::digits($value);
        if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) {
            return false;
        }
        $weights = [3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $sum += (int)$d[$i] * $weights[$i];
        }
        $check = 11 - ($sum % 11);
        if ($check >= 10) {
            $check = 0;
        }
        return $check === (int)$d[10];
    }
}
