-- ============================================================================
-- OrangeHRM BR - Migracao 025: acesso ao app (link de cadastro) e PIN
-- (2026-12-10, Seu Posto) -- fase 1 do ACESSO-E-ONBOARDING.md
-- ============================================================================
--
-- O RH gera um link de cadastro por pessoa (uso unico, 7 dias; gerar outro
-- invalida o anterior). Pelo link a pessoa confere CPF + nascimento, cria a
-- senha (usuario = CPF), o PIN de 6 numeros e tira a selfie de referencia.
-- O RH nunca ve nem digita senha ou PIN.
-- PIN em toda batida do proprio funcionario; 5 erros travam por 15 minutos.
--
-- Idempotente. Desfazer: 025_acesso_pin_desfaz.sql.
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS ohrm_br_access_link (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  emp_number INT NOT NULL,
  token_hash CHAR(64) NOT NULL COMMENT 'sha256 do token; o token so existe no link',
  purpose ENUM('CADASTRO','REDEFINIR','ONBOARDING') NOT NULL,
  created_by_emp_number INT NULL,
  created_at DATETIME NOT NULL COMMENT 'UTC',
  expires_at DATETIME NOT NULL COMMENT 'UTC',
  used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  failed_checks INT NOT NULL DEFAULT 0 COMMENT 'CPF/nascimento errados',
  PRIMARY KEY (id),
  UNIQUE KEY uq_br_access_token (token_hash),
  KEY idx_br_access_emp (emp_number),
  CONSTRAINT fk_br_access_link_emp FOREIGN KEY (emp_number) REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Link de cadastro do app (025)';

CREATE TABLE IF NOT EXISTS ohrm_br_punch_pin (
  emp_number INT NOT NULL,
  pin_hash VARCHAR(255) NOT NULL COMMENT 'bcrypt; o PIN nunca e guardado',
  failed_count INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL COMMENT 'UTC',
  set_at DATETIME NOT NULL COMMENT 'UTC',
  PRIMARY KEY (emp_number),
  CONSTRAINT fk_br_punch_pin_emp FOREIGN KEY (emp_number) REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='PIN da batida (025)';

CREATE TABLE IF NOT EXISTS ohrm_br_access_event (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  emp_number INT NOT NULL,
  event VARCHAR(40) NOT NULL,
  detail VARCHAR(500) NULL,
  by_emp_number INT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL COMMENT 'UTC',
  PRIMARY KEY (id),
  KEY idx_br_access_event_emp (emp_number, created_at),
  CONSTRAINT fk_br_access_event_emp FOREIGN KEY (emp_number) REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Trilha do acesso e do PIN (025); nunca guarda senha, PIN ou token';

INSERT INTO hs_hr_config (name, value)
SELECT t.name, t.value FROM (
    SELECT 'attendance.br.pin.required' AS name, 'true' AS value UNION ALL
    SELECT 'attendance.br.pin.max_failures', '5' UNION ALL
    SELECT 'attendance.br.pin.lock_minutes', '15' UNION ALL
    SELECT 'attendance.br.access.link_days', '7' UNION ALL
    SELECT 'attendance.br.access.auto_send', 'desligado' UNION ALL
    SELECT 'attendance.br.access.public_url', 'https://rh.seuposto.app'
) AS t
WHERE NOT EXISTS (SELECT 1 FROM hs_hr_config c WHERE c.name = t.name);

-- API do RH e tela "Acesso ao app" (Admin e RH)
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');

INSERT INTO ohrm_data_group (`name`, `description`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT 'apiv2_attendance_br_access_links', 'API-v2 Attendance BR - Access Links', 1, 1, 0, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_access_links');
SET @dg = (SELECT id FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_access_links');

INSERT INTO ohrm_api_permission (`module_id`, `data_group_id`, `api_name`)
SELECT @module_attendance, @dg, 'OrangeHRM\\Attendance\\Api\\AccessLinkAPI' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\AccessLinkAPI');

INSERT INTO ohrm_user_role_data_group (`user_role_id`, `data_group_id`, `can_read`, `can_create`, `can_update`, `can_delete`, `self`)
SELECT t.role_id, @dg, 1, 1, 0, 1, 0 FROM (SELECT 1 AS role_id UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = t.role_id AND x.data_group_id = @dg);

INSERT INTO ohrm_screen (`name`, `module_id`, `action_url`, `menu_configurator`)
SELECT 'BR App Access', @module_attendance, 'brAccess', 'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brAccess');
SET @screen = (SELECT id FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brAccess');

INSERT INTO ohrm_user_role_screen (`user_role_id`, `screen_id`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT t.role_id, @screen, 1, 1, 0, 1 FROM (SELECT 1 AS role_id UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = t.role_id AND x.screen_id = @screen);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'App Access', @screen, 56, 3, 870, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_menu_item WHERE screen_id = @screen);

INSERT INTO ohrm_i18n_lang_string (unit_id, group_id, value, version)
SELECT 'App Access', 1, 'App Access', NULL FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_i18n_lang_string x WHERE x.unit_id = 'App Access' AND x.group_id = 1);

SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
INSERT INTO ohrm_i18n_translate (lang_string_id, language_id, value, customized, modified_at)
SELECT ls.id, @lang_pt_br, 'Acesso ao app', 1, NOW()
FROM ohrm_i18n_lang_string ls
WHERE ls.group_id = 1 AND ls.unit_id = 'App Access'
  AND NOT EXISTS (SELECT 1 FROM ohrm_i18n_translate t WHERE t.lang_string_id = ls.id AND t.language_id = @lang_pt_br);
UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;

-- ----------------------------------------------------------------------------
-- Conferencia:
--   SELECT name, value FROM hs_hr_config WHERE name LIKE 'attendance.br.pin%' OR name LIKE 'attendance.br.access%';
--   SELECT emp_number, purpose, created_at, expires_at, used_at, revoked_at, failed_checks
--     FROM ohrm_br_access_link ORDER BY id DESC;
--   SELECT emp_number, event, detail, created_at FROM ohrm_br_access_event ORDER BY id DESC;
-- ----------------------------------------------------------------------------
