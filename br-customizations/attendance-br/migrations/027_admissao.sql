-- ============================================================================
-- OrangeHRM BR - Migracao 027: admissao pelo link (onboarding)
-- (2026-12-10, Seu Posto) -- fase 3 do ACESSO-E-ONBOARDING.md
-- ============================================================================
--
-- O admitido abre o link (finalidade ONBOARDING), confere o CPF, preenche a
-- ficha, manda os documentos (vao para hs_hr_emp_attachment) e cria senha e
-- PIN. O RH aprova/recusa cada documento e aprova ou devolve a ficha, com
-- motivo. So' a ficha aprovada vai para o cadastro do Orange.
-- Documentos e textos: attendance.br.onboarding.docs / .welcome / .farewell
-- (ausentes = padrao do codigo; a tela Admissoes grava).
--
-- Idempotente. Desfazer: 027_admissao_desfaz.sql.
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS ohrm_br_onboarding (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  emp_number INT NOT NULL,
  status ENUM('RASCUNHO','ENVIADO','DEVOLVIDO','APROVADO') NOT NULL DEFAULT 'RASCUNHO',
  data MEDIUMTEXT NULL COMMENT 'JSON da ficha preenchida pelo admitido',
  submitted_at DATETIME NULL,
  decided_at DATETIME NULL,
  decided_by_emp_number INT NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_br_onboarding_emp (emp_number),
  CONSTRAINT fk_br_onboarding_emp FOREIGN KEY (emp_number) REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Admissao pelo link (027)';

CREATE TABLE IF NOT EXISTS ohrm_br_onboarding_doc (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  onboarding_id INT UNSIGNED NOT NULL,
  emp_number INT NOT NULL,
  doc_code VARCHAR(40) NOT NULL,
  eattach_id INT NOT NULL COMMENT 'hs_hr_emp_attachment (emp_number, eattach_id)',
  sha256 CHAR(64) NOT NULL,
  status ENUM('ENVIADO','APROVADO','RECUSADO') NOT NULL DEFAULT 'ENVIADO',
  note VARCHAR(255) NULL,
  uploaded_at DATETIME NOT NULL,
  decided_at DATETIME NULL,
  decided_by_emp_number INT NULL,
  PRIMARY KEY (id),
  KEY idx_br_onb_doc (onboarding_id, doc_code),
  CONSTRAINT fk_br_onb_doc_onboarding FOREIGN KEY (onboarding_id) REFERENCES ohrm_br_onboarding (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Documentos da admissao e a decisao do RH (027)';

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');

INSERT INTO ohrm_data_group (`name`, `description`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT 'apiv2_attendance_br_onboardings', 'API-v2 Attendance BR - Onboardings', 1, 0, 1, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_onboardings');
SET @dg = (SELECT id FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_onboardings');

INSERT INTO ohrm_api_permission (`module_id`, `data_group_id`, `api_name`)
SELECT @module_attendance, @dg, 'OrangeHRM\\Attendance\\Api\\OnboardingAPI' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\OnboardingAPI');

INSERT INTO ohrm_user_role_data_group (`user_role_id`, `data_group_id`, `can_read`, `can_create`, `can_update`, `can_delete`, `self`)
SELECT t.role_id, @dg, 1, 0, 1, 0, 0 FROM (SELECT 1 AS role_id UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = t.role_id AND x.data_group_id = @dg);

INSERT INTO ohrm_screen (`name`, `module_id`, `action_url`, `menu_configurator`)
SELECT 'BR Onboarding', @module_attendance, 'brOnboarding', 'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brOnboarding');
SET @screen = (SELECT id FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brOnboarding');

INSERT INTO ohrm_user_role_screen (`user_role_id`, `screen_id`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT t.role_id, @screen, 1, 0, 1, 0 FROM (SELECT 1 AS role_id UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = t.role_id AND x.screen_id = @screen);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'Admissions', @screen, 56, 3, 875, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_menu_item WHERE screen_id = @screen);

INSERT INTO ohrm_i18n_lang_string (unit_id, group_id, value, version)
SELECT 'Admissions', 1, 'Admissions', NULL FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_i18n_lang_string x WHERE x.unit_id = 'Admissions' AND x.group_id = 1);
SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
INSERT INTO ohrm_i18n_translate (lang_string_id, language_id, value, customized, modified_at)
SELECT ls.id, @lang_pt_br, 'Admissões', 1, NOW() FROM ohrm_i18n_lang_string ls
WHERE ls.group_id = 1 AND ls.unit_id = 'Admissions'
  AND NOT EXISTS (SELECT 1 FROM ohrm_i18n_translate t WHERE t.lang_string_id = ls.id AND t.language_id = @lang_pt_br);
UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;

-- Conferencia:
--   SELECT o.id, o.emp_number, o.status, o.submitted_at, o.decided_at, o.decision_note FROM ohrm_br_onboarding o;
--   SELECT doc_code, eattach_id, status, note FROM ohrm_br_onboarding_doc WHERE onboarding_id = ?;
