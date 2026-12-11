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

use DateTime;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Service\AnnouncementAudience;
use OrangeHRM\Attendance\Service\PunchOwnershipRules;
use OrangeHRM\Core\Traits\ORM\EntityManagerHelperTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Entity\Announcement;
use OrangeHRM\Entity\Employee;

/**
 * BR (027): a admissao pelo link (substitui o Onboard da Solides
 * Colaborador). O admitido preenche a ficha, manda os documentos (vao para os
 * anexos da ficha, hs_hr_emp_attachment) e cria senha e PIN. O RH aprova ou
 * recusa cada documento e a ficha, com motivo; so' a ficha aprovada vai para
 * o cadastro do Orange.
 */
class OnboardingService
{
    use EntityManagerHelperTrait;
    use ConfigServiceTrait;

    public const KEY_DOCS = 'attendance.br.onboarding.docs';
    public const KEY_WELCOME = 'attendance.br.onboarding.welcome';
    public const KEY_FAREWELL = 'attendance.br.onboarding.farewell';
    public const KEY_PRIVACY = 'attendance.br.onboarding.privacy';
    public const RH_LINK = '/attendance/brOnboarding';

    /** Textos do Onboard da Solides (onboard-solides.md secao 1), com o link da PF explicado. */
    public const DEFAULT_WELCOME = "Seja muito bem vindo ao grupo HRR.\n\n"
        . "Veja os documentos necessário para o processo de OnBoard. Você deve anexá-los em seguida aqui no próprio aplicativo.\n\n"
        . "* EXTRATO EM PDF DA CARTEIRA DE TRABALHO DIGITAL\n\n"
        . "* PDF DO MEU INSS COM A INFORMAÇÃO DO PIS;\n\n"
        . "* COMPROVANTE DE RESIDÊNCIA;\n\n"
        . "* UMA FOTO 3X4;\n\n"
        . "* CÓPIA DE CÉDULA DE IDENTIDADE (RG COM CPF);\n\n"
        . "* CÓPIA DO TÍTULO DE ELEITOR;\n\n"
        . "* COMPROVANTE DE NÍVEL DE ESCOLARIDADE OU HISTÓRICO ESCOLAR;\n\n"
        . "* Certidão de antecedentes criminais (emitir em: https://servicos.pf.gov.br/epol-sinic-publico/)\n\n"
        . "* ATESTADO DO EXAME MÉDICO ADMISSIONAL (SERÁ AGENDADO PELA EMPRESA);\n\n"
        . "* CARTEIRA NACIONAL DE HABILITAÇÃO (PARA QUEM EXERCE FUNÇÃO DE MOTORISTA);\n\n"
        . "* CÓPIA DE CERTIDÃO DE NASCIMENTO (COM CPF) DOS FILHOS E DEPENDENTES;\n\n"
        . "Qualquer dúvida entre em contato com o RH ou o seu Líder.";
    public const DEFAULT_FAREWELL = "Parabéns! Você finalizou com sucesso todas as etapas do seu Onboard!\n\n"
        . "Agora você será direcionado a fazer o treinamento necessário para o cargo.\n\n"
        . "Mais uma vez, SEJA MUITO BEM VINDO AO GRUPO HRR!";
    /** Provisorio (o texto da Solides nao ficou visivel); o RH edita na tela. */
    public const DEFAULT_PRIVACY = "Termo de privacidade\n\n"
        . "Os dados e documentos que você informa aqui são usados pelo Grupo HRR somente para a sua relação de "
        . "trabalho: admissão, folha de pagamento, ponto, benefícios e obrigações legais (eSocial, INSS, FGTS e "
        . "Receita Federal). Eles ficam guardados pelo tempo que a lei exige e não são vendidos nem cedidos a "
        . "terceiros, exceto quando a lei obriga. Você pode pedir ao RH para ver ou corrigir os seus dados a "
        . "qualquer momento (Lei Geral de Proteção de Dados, Lei 13.709/2018).";

    // ------------------------------------------------------------------
    // Configuracao
    // ------------------------------------------------------------------

    public function docsConfig(): array
    {
        $raw = $this->getConfigService()->getConfigDao()->getValue(self::KEY_DOCS);
        $cfg = $raw ? json_decode($raw, true) : null;
        return is_array($cfg) && $cfg ? OnboardingRules::normalizeDocsConfig($cfg) : OnboardingRules::DEFAULT_DOCS;
    }

    public function texts(): array
    {
        $dao = $this->getConfigService()->getConfigDao();
        return [
            'welcome' => $dao->getValue(self::KEY_WELCOME) ?: self::DEFAULT_WELCOME,
            'farewell' => $dao->getValue(self::KEY_FAREWELL) ?: self::DEFAULT_FAREWELL,
            'privacy' => $dao->getValue(self::KEY_PRIVACY) ?: self::DEFAULT_PRIVACY,
        ];
    }

    public function saveConfig(?array $docs, ?string $welcome, ?string $farewell, ?string $privacy = null): array
    {
        $dao = $this->getConfigService()->getConfigDao();
        if ($docs !== null) {
            $norm = OnboardingRules::normalizeDocsConfig($docs);
            if (!$norm) {
                throw new AccessRuleException('A lista de documentos nao pode ficar vazia.');
            }
            $dao->setValue(self::KEY_DOCS, json_encode($norm, JSON_UNESCAPED_UNICODE));
        }
        if ($welcome !== null) {
            $dao->setValue(self::KEY_WELCOME, mb_substr(trim($welcome), 0, 2000));
        }
        if ($farewell !== null) {
            $dao->setValue(self::KEY_FAREWELL, mb_substr(trim($farewell), 0, 2000));
        }
        if ($privacy !== null) {
            $dao->setValue(self::KEY_PRIVACY, mb_substr(trim($privacy), 0, 5000));
        }
        return ['docs' => $this->docsConfig()] + $this->texts();
    }

    // ------------------------------------------------------------------
    // Lado do admitido (pelo link)
    // ------------------------------------------------------------------

    public function stateFor(int $empNumber): array
    {
        $row = $this->row($empNumber, true);
        $docs = $this->docsWithStatus((int)$row['id']);
        $data = json_decode($row['data'] ?: '{}', true) ?: [];
        // comeca com o que a ficha ja' tem
        $emp = $this->conn()->fetchAssociative(
            "SELECT CONCAT_WS(' ', emp_firstname, emp_lastname) AS nome,
                    COALESCE(NULLIF(emp_oth_email, ''), NULLIF(emp_work_email, '')) AS email, emp_birthday
               FROM hs_hr_employee WHERE emp_number = ?",
            [$empNumber]
        ) ?: [];
        foreach (['nome' => 'nome', 'email' => 'email', 'nascimento' => 'emp_birthday'] as $key => $col) {
            if (empty($data[$key]) && !empty($emp[$col])) {
                $data[$key] = trim($emp[$col]);
            }
        }
        $hasUser = (new AccessService())->userFor($empNumber) !== null;
        $hasPin = (new PunchPinService())->hasPin($empNumber);
        return [
            'status' => $row['status'],
            'data' => $data,
            'fields' => array_map(
                static fn ($k, $v) => ['key' => $k, 'label' => $v[0], 'required' => $v[1]],
                array_keys(OnboardingRules::FIELDS),
                OnboardingRules::FIELDS
            ),
            'options' => OnboardingRules::OPTIONS,
            'docs' => $docs,
            'secretsSet' => $hasUser && $hasPin,
            'privacyAcceptedAt' => $this->local($row['privacy_accepted_at'] ?? null),
            'decisionNote' => $row['decision_note'],
        ] + $this->texts();
    }

    public function saveDraft(int $empNumber, array $data): array
    {
        $row = $this->row($empNumber, true);
        $this->assertEditable($row);
        $this->conn()->update('ohrm_br_onboarding', [
            'data' => json_encode(OnboardingRules::clean($data), JSON_UNESCAPED_UNICODE),
            'updated_at' => $this->now(),
        ], ['id' => $row['id']]);
        return $this->stateFor($empNumber);
    }

    public function uploadDoc(int $empNumber, string $code, ?string $filename, ?string $dataUrl): array
    {
        $row = $this->row($empNumber, true);
        $this->assertEditable($row);
        $doc = null;
        foreach ($this->docsConfig() as $d) {
            if ($d['code'] === $code) {
                $doc = $d;
            }
        }
        if ($doc === null) {
            throw new AccessRuleException('Documento desconhecido.');
        }
        if ($dataUrl === null || preg_match('#^data:([a-z/+.-]+);base64,(.+)$#s', $dataUrl, $m) !== 1) {
            throw new AccessRuleException('Arquivo invalido. Mande foto (JPG/PNG) ou PDF.');
        }
        $bytes = base64_decode($m[2], true);
        $mime = $bytes === false ? null : (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($bytes === false || !in_array($mime, OnboardingRules::DOC_MIMES, true)) {
            throw new AccessRuleException('Arquivo invalido. Mande foto (JPG/PNG) ou PDF.');
        }
        if (strlen($bytes) > OnboardingRules::MAX_DOC_BYTES) {
            throw new AccessRuleException('Arquivo grande demais (maximo 8 MB). Tire a foto de novo ou mande o PDF.');
        }
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$filename) ?: $code;
        $name = mb_substr($code . '-' . $name, 0, 100);

        $conn = $this->conn();
        $conn->beginTransaction();
        try {
            // envio anterior do mesmo documento, ainda sem decisao: fica marcado como substituido
            $conn->executeStatement(
                "UPDATE hs_hr_emp_attachment a
                   JOIN ohrm_br_onboarding_doc d ON d.emp_number = a.emp_number AND d.eattach_id = a.eattach_id
                    SET a.eattach_desc = CONCAT('Admissao: ', ?, ' (substituido por envio novo)')
                  WHERE d.onboarding_id = ? AND d.doc_code = ? AND d.status = 'ENVIADO'",
                [$doc['label'], $row['id'], $code]
            );
            $attachId = (int)$conn->fetchOne(
                'SELECT COALESCE(MAX(eattach_id), 0) + 1 FROM hs_hr_emp_attachment WHERE emp_number = ? FOR UPDATE',
                [$empNumber]
            );
            $conn->insert('hs_hr_emp_attachment', [
                'emp_number' => $empNumber,
                'eattach_id' => $attachId,
                'eattach_desc' => mb_substr('Admissao: ' . $doc['label'] . ' (aguardando RH)', 0, 200),
                'eattach_filename' => $name,
                'eattach_size' => strlen($bytes),
                'eattach_attachment' => $bytes,
                'eattach_type' => $mime,
                'screen' => 'personal',
                'attached_by' => null,
                'attached_by_name' => 'Enviado pelo funcionario (admissao)',
            ], ['eattach_attachment' => \PDO::PARAM_LOB]);
            $conn->insert('ohrm_br_onboarding_doc', [
                'onboarding_id' => $row['id'],
                'emp_number' => $empNumber,
                'doc_code' => $code,
                'eattach_id' => $attachId,
                'sha256' => hash('sha256', $bytes),
                'status' => OnboardingRules::DOC_SENT,
                'uploaded_at' => $this->now(),
            ]);
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
        (new AccessService())->event($empNumber, 'ADMISSAO_DOCUMENTO', $code, null);
        return $this->stateFor($empNumber);
    }

    public function submit(int $empNumber, bool $privacyAccepted): array
    {
        $row = $this->row($empNumber, true);
        $this->assertEditable($row);
        if (!$privacyAccepted) {
            throw new AccessRuleException('Leia o termo de privacidade e marque "Aceito" para enviar.');
        }
        $data = json_decode($row['data'] ?: '{}', true) ?: [];
        $missing = OnboardingRules::missingFields($data);
        if ($missing) {
            throw new AccessRuleException('Falta na ficha: ' . implode(', ', $missing) . '.');
        }
        $missingDocs = OnboardingRules::missingDocs($this->docsConfig(), $this->docStatusMap((int)$row['id']));
        if ($missingDocs) {
            throw new AccessRuleException('Falta mandar: ' . implode(', ', $missingDocs) . '.');
        }
        if (!(new PunchPinService())->hasPin($empNumber) || (new AccessService())->userFor($empNumber) === null) {
            throw new AccessRuleException('Falta criar a senha e o PIN.');
        }
        $this->conn()->update('ohrm_br_onboarding', [
            'status' => OnboardingRules::STATUS_SUBMITTED,
            'submitted_at' => $this->now(),
            'updated_at' => $this->now(),
            // o aceite do termo: quando e qual texto (hash do texto mostrado)
            'privacy_accepted_at' => $this->now(),
            'privacy_sha256' => hash('sha256', $this->texts()['privacy']),
        ], ['id' => $row['id']]);
        (new AccessService())->event($empNumber, 'ADMISSAO_ENVIADA', 'termo de privacidade aceito', null);
        $name = $this->name($empNumber);
        foreach ((new \OrangeHRM\Attendance\Service\PunchCorrectionNotifier())->approverEmpNumbers() as $to) {
            $this->notify(
                $to,
                'Admissao: ficha de ' . $name . ' para conferir',
                $name . " mandou a ficha e os documentos da admissao.\nAbra Ponto > Admissoes para aprovar ou devolver.",
                self::RH_LINK
            );
        }
        $this->getEntityManager()->flush();
        return $this->stateFor($empNumber);
    }

    // ------------------------------------------------------------------
    // Lado do RH
    // ------------------------------------------------------------------

    public function listForHr(?string $status): array
    {
        $where = $status ? 'WHERE o.status = ?' : '';
        $rows = $this->conn()->fetchAllAssociative(
            "SELECT o.id, o.emp_number, o.status, o.submitted_at, o.decided_at, o.updated_at,
                    TRIM(CONCAT_WS(' ', e.emp_firstname, e.emp_lastname)) AS name, s.name AS unit,
                    (SELECT COUNT(*) FROM ohrm_br_onboarding_doc d WHERE d.onboarding_id = o.id AND d.status = 'ENVIADO') AS docs_waiting
               FROM ohrm_br_onboarding o
               JOIN hs_hr_employee e ON e.emp_number = o.emp_number
               LEFT JOIN ohrm_subunit s ON s.id = e.work_station
               $where
              ORDER BY FIELD(o.status, 'ENVIADO', 'DEVOLVIDO', 'RASCUNHO', 'APROVADO'), o.updated_at DESC",
            $status ? [$status] : []
        );
        return array_map(fn ($r) => [
            'id' => (int)$r['id'],
            'empNumber' => (int)$r['emp_number'],
            'name' => $r['name'],
            'unit' => $r['unit'],
            'status' => $r['status'],
            'docsWaiting' => (int)$r['docs_waiting'],
            'submittedAt' => $this->local($r['submitted_at']),
            'decidedAt' => $this->local($r['decided_at']),
        ], $rows);
    }

    public function detailForHr(int $id): array
    {
        $row = $this->conn()->fetchAssociative('SELECT * FROM ohrm_br_onboarding WHERE id = ?', [$id]);
        if (!$row) {
            throw new AccessRuleException('Admissao nao encontrada.');
        }
        $empNumber = (int)$row['emp_number'];
        $data = json_decode($row['data'] ?: '{}', true) ?: [];
        $fields = [];
        foreach (OnboardingRules::FIELDS as $key => [$label, $required]) {
            $fields[] = ['key' => $key, 'label' => $label, 'value' => $data[$key] ?? null, 'required' => $required];
        }
        $docs = $this->docsWithStatus($id, true);
        foreach ($docs as &$d) {
            $d['url'] = $d['attachId']
                ? sprintf('/pim/viewAttachment/empNumber/%d/attachId/%d', $empNumber, $d['attachId'])
                : null;
        }
        unset($d);
        return [
            'id' => (int)$row['id'],
            'empNumber' => $empNumber,
            'name' => $this->name($empNumber),
            'status' => $row['status'],
            'fields' => $fields,
            'missingFields' => OnboardingRules::missingFields($data),
            'docs' => $docs,
            'pendingForApproval' => OnboardingRules::readyToApprove($this->docsConfig(), $this->docStatusMap($id)),
            'decisionNote' => $row['decision_note'],
            'submittedAt' => $this->local($row['submitted_at']),
            'privacyAcceptedAt' => $this->local($row['privacy_accepted_at'] ?? null),
        ];
    }

    public function decideDoc(int $docId, bool $approve, ?string $note, ?int $byEmp): void
    {
        $doc = $this->conn()->fetchAssociative('SELECT * FROM ohrm_br_onboarding_doc WHERE id = ?', [$docId]);
        if (!$doc) {
            throw new AccessRuleException('Documento nao encontrado.');
        }
        $this->assertNotSelf((int)$doc['emp_number'], $byEmp);
        if (!$approve && trim((string)$note) === '') {
            throw new AccessRuleException('Para recusar, escreva o motivo: e o que a pessoa vai ler.');
        }
        $label = $this->docLabel($doc['doc_code']);
        $this->conn()->update('ohrm_br_onboarding_doc', [
            'status' => $approve ? OnboardingRules::DOC_APPROVED : OnboardingRules::DOC_REJECTED,
            'note' => $note === null ? null : mb_substr(trim($note), 0, 255),
            'decided_at' => $this->now(),
            'decided_by_emp_number' => $byEmp,
        ], ['id' => $docId]);
        $this->conn()->update('hs_hr_emp_attachment', [
            'eattach_desc' => mb_substr(
                'Admissao: ' . $label . ($approve ? ' (aprovado)' : ' (recusado: ' . trim((string)$note) . ')'),
                0,
                200
            ),
        ], ['emp_number' => $doc['emp_number'], 'eattach_id' => $doc['eattach_id']]);
        (new AccessService())->event(
            (int)$doc['emp_number'],
            $approve ? 'ADMISSAO_DOC_APROVADO' : 'ADMISSAO_DOC_RECUSADO',
            $doc['doc_code'],
            $byEmp
        );
    }

    /**
     * Aprova a ficha: so' com todos os documentos obrigatorios aprovados. Os
     * campos vao para a ficha do Orange; o link da admissao deixa de valer.
     */
    public function approve(int $id, ?string $note, ?int $byEmp): void
    {
        $row = $this->conn()->fetchAssociative('SELECT * FROM ohrm_br_onboarding WHERE id = ?', [$id]);
        if (!$row || $row['status'] !== OnboardingRules::STATUS_SUBMITTED) {
            throw new AccessRuleException('So da para aprovar ficha enviada pelo admitido.');
        }
        $empNumber = (int)$row['emp_number'];
        $this->assertNotSelf($empNumber, $byEmp);
        $pending = OnboardingRules::readyToApprove($this->docsConfig(), $this->docStatusMap($id));
        if ($pending) {
            throw new AccessRuleException('Aprove antes os documentos: ' . implode(', ', $pending) . '.');
        }
        $data = json_decode($row['data'] ?: '{}', true) ?: [];
        $conn = $this->conn();
        $conn->beginTransaction();
        try {
            $cols = OnboardingRules::employeeColumns($data);
            // nome: so' troca se a pessoa corrigiu (primeira palavra / resto)
            if (!empty($data['nome'])) {
                $current = mb_strtolower(trim($this->name($empNumber)));
                $typed = preg_replace('/\s+/', ' ', trim($data['nome']));
                if (mb_strtolower($typed) !== $current && str_contains($typed, ' ')) {
                    [$first, $last] = explode(' ', $typed, 2);
                    $cols['emp_firstname'] = mb_substr($first, 0, 100);
                    $cols['emp_lastname'] = mb_substr($last, 0, 100);
                }
            }
            if ($cols) {
                $conn->update('hs_hr_employee', $cols, ['emp_number' => $empNumber]);
            }
            if (!empty($data['emergenciaNome'])) {
                $seq = (int)$conn->fetchOne(
                    'SELECT COALESCE(MAX(eec_seqno), 0) + 1 FROM hs_hr_emp_emergency_contacts WHERE emp_number = ?',
                    [$empNumber]
                );
                $conn->insert('hs_hr_emp_emergency_contacts', [
                    'emp_number' => $empNumber,
                    'eec_seqno' => $seq,
                    'eec_name' => mb_substr($data['emergenciaNome'], 0, 100),
                    'eec_relationship' => mb_substr($data['emergenciaParentesco'] ?? '', 0, 100),
                    'eec_mobile_no' => mb_substr($data['emergenciaTelefone'] ?? '', 0, 100),
                ]);
            }
            $conn->update('ohrm_br_onboarding', [
                'status' => OnboardingRules::STATUS_APPROVED,
                'decided_at' => $this->now(),
                'decided_by_emp_number' => $byEmp,
                'decision_note' => $note === null ? null : mb_substr(trim($note), 0, 255),
                'updated_at' => $this->now(),
            ], ['id' => $id]);
            (new AccessService())->markLinksUsed($empNumber);
            (new AccessService())->event($empNumber, 'ADMISSAO_APROVADA', json_encode(array_keys($cols)), $byEmp);
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
        $this->notify(
            $empNumber,
            'Admissao: sua ficha foi aprovada',
            'O RH aprovou a sua ficha e os seus documentos. ' . ($note ? 'Observacao: ' . $note : ''),
            null
        );
        $this->getEntityManager()->flush();
    }

    /**
     * Devolve a ficha com motivo; a pessoa corrige pelo mesmo link.
     */
    public function giveBack(int $id, ?string $note, ?int $byEmp): void
    {
        if (trim((string)$note) === '') {
            throw new AccessRuleException('Para devolver, escreva o que a pessoa tem que corrigir.');
        }
        $row = $this->conn()->fetchAssociative('SELECT * FROM ohrm_br_onboarding WHERE id = ?', [$id]);
        if (!$row || $row['status'] !== OnboardingRules::STATUS_SUBMITTED) {
            throw new AccessRuleException('So da para devolver ficha enviada pelo admitido.');
        }
        $empNumber = (int)$row['emp_number'];
        $this->assertNotSelf($empNumber, $byEmp);
        $this->conn()->update('ohrm_br_onboarding', [
            'status' => OnboardingRules::STATUS_RETURNED,
            'decided_at' => $this->now(),
            'decided_by_emp_number' => $byEmp,
            'decision_note' => mb_substr(trim($note), 0, 255),
            'updated_at' => $this->now(),
        ], ['id' => $id]);
        (new AccessService())->event($empNumber, 'ADMISSAO_DEVOLVIDA', $note, $byEmp);
        $this->notify(
            $empNumber,
            'Admissao: o RH pediu correcao na sua ficha',
            "O que corrigir: $note\nAbra de novo o link da admissao que o RH mandou. Se ele venceu, peca outro ao RH.",
            null
        );
        $this->getEntityManager()->flush();
    }

    // ------------------------------------------------------------------

    private function row(int $empNumber, bool $create): array
    {
        $row = $this->conn()->fetchAssociative('SELECT * FROM ohrm_br_onboarding WHERE emp_number = ?', [$empNumber]);
        if (!$row && $create) {
            $this->conn()->insert('ohrm_br_onboarding', [
                'emp_number' => $empNumber,
                'status' => OnboardingRules::STATUS_DRAFT,
                'data' => '{}',
                'created_at' => $this->now(),
                'updated_at' => $this->now(),
            ]);
            $row = $this->conn()->fetchAssociative('SELECT * FROM ohrm_br_onboarding WHERE emp_number = ?', [$empNumber]);
        }
        return $row;
    }

    private function assertEditable(array $row): void
    {
        if (!in_array($row['status'], [OnboardingRules::STATUS_DRAFT, OnboardingRules::STATUS_RETURNED], true)) {
            throw new AccessRuleException(
                $row['status'] === OnboardingRules::STATUS_APPROVED
                    ? 'A sua ficha ja foi aprovada.'
                    : 'A sua ficha esta com o RH. Se o RH pedir correcao, voce recebe o aviso.'
            );
        }
    }

    private function assertNotSelf(int $empNumber, ?int $byEmp): void
    {
        if ($byEmp !== null && $byEmp === $empNumber) {
            throw new AccessRuleException('Ninguem aprova a propria admissao.');
        }
    }

    /**
     * Ultimo envio de cada documento configurado.
     */
    private function docsWithStatus(int $onboardingId, bool $withHistory = false): array
    {
        $rows = $this->conn()->fetchAllAssociative(
            'SELECT * FROM ohrm_br_onboarding_doc WHERE onboarding_id = ? ORDER BY id',
            [$onboardingId]
        );
        $last = [];
        $history = [];
        foreach ($rows as $r) {
            $last[$r['doc_code']] = $r;
            $history[$r['doc_code']][] = [
                'id' => (int)$r['id'],
                'attachId' => (int)$r['eattach_id'],
                'status' => $r['status'],
                'note' => $r['note'],
                'uploadedAt' => $this->local($r['uploaded_at']),
            ];
        }
        $out = [];
        foreach ($this->docsConfig() as $doc) {
            $r = $last[$doc['code']] ?? null;
            $item = $doc + [
                'docId' => $r ? (int)$r['id'] : null,
                'attachId' => $r ? (int)$r['eattach_id'] : null,
                'status' => $r['status'] ?? null,
                'note' => $r['note'] ?? null,
                'uploadedAt' => $r ? $this->local($r['uploaded_at']) : null,
            ];
            if ($withHistory) {
                $item['history'] = $history[$doc['code']] ?? [];
            }
            $out[] = $item;
        }
        return $out;
    }

    private function docStatusMap(int $onboardingId): array
    {
        $map = [];
        foreach ($this->docsWithStatus($onboardingId) as $d) {
            if ($d['status'] !== null) {
                $map[$d['code']] = $d['status'];
            }
        }
        return $map;
    }

    private function docLabel(string $code): string
    {
        foreach ($this->docsConfig() as $d) {
            if ($d['code'] === $code) {
                return $d['label'];
            }
        }
        return $code;
    }

    private function notify(int $empNumber, string $title, string $body, ?string $link): void
    {
        $employee = $this->getEntityManager()->find(Employee::class, $empNumber);
        if (!$employee instanceof Employee) {
            return;
        }
        $a = new Announcement();
        $a->setTitle(mb_substr($title, 0, 150));
        $a->setBody($body);
        $a->setScope(AnnouncementAudience::SCOPE_EMPLOYEE);
        $a->setEmployee($employee);
        $a->setExpiresAt((new DateTime())->modify('+30 days'));
        $a->setBrLink($link);
        $this->getEntityManager()->persist($a);
    }

    private function name(int $empNumber): string
    {
        return trim((string)$this->conn()->fetchOne(
            "SELECT CONCAT_WS(' ', emp_firstname, emp_lastname) FROM hs_hr_employee WHERE emp_number = ?",
            [$empNumber]
        ));
    }

    private function conn(): Connection
    {
        return $this->getEntityManager()->getConnection();
    }

    private function now(): string
    {
        return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    private function local(?string $utc): ?string
    {
        return $utc ? (new DateTime($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('America/Bahia'))->format('d/m/Y H:i') : null;
    }
}
