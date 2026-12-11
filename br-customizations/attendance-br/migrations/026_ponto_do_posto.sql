-- ============================================================================
-- OrangeHRM BR - Migracao 026: ponto do posto (computador com webcam)
-- (2026-12-10, Seu Posto) -- fase 2 do ACESSO-E-ONBOARDING.md
-- ============================================================================
--
-- O RH ou o Admin registra o computador do posto uma vez (o navegador guarda
-- o token; o banco, o hash). Tela publica /attendance/brQuiosque: CPF + PIN,
-- foto pela webcam, batida com a hora do servidor; o aparelho conta como
-- dentro da cerca do posto. Ninguem fica logado. Tambem pede correcao.
--
-- Idempotente. Desfazer: 026_ponto_do_posto_desfaz.sql.
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS ohrm_br_kiosk_device (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  subunit_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_by_emp_number INT NULL,
  created_at DATETIME NOT NULL COMMENT 'UTC',
  last_seen_at DATETIME NULL COMMENT 'UTC',
  revoked_at DATETIME NULL,
  revoked_by_emp_number INT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_br_kiosk_token (token_hash),
  KEY idx_br_kiosk_subunit (subunit_id),
  CONSTRAINT fk_br_kiosk_subunit FOREIGN KEY (subunit_id) REFERENCES ohrm_subunit (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Computador registrado como ponto do posto (026)';

SET @enum_atual = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_attendance_audit_log' AND COLUMN_NAME = 'action');
SET @valores = SUBSTRING(@enum_atual, 6, CHAR_LENGTH(@enum_atual) - 6);
SET @valores = IF(LOCATE('''KIOSK''', @valores) = 0, CONCAT(@valores, ',''KIOSK'''), @valores);
SET @sql = CONCAT('ALTER TABLE ohrm_attendance_audit_log MODIFY COLUMN `action` ENUM(', @valores, ') NOT NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');

INSERT INTO ohrm_data_group (`name`, `description`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT 'apiv2_attendance_br_kiosk_devices', 'API-v2 Attendance BR - Kiosk Devices', 1, 1, 0, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_kiosk_devices');
SET @dg = (SELECT id FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_kiosk_devices');

INSERT INTO ohrm_api_permission (`module_id`, `data_group_id`, `api_name`)
SELECT @module_attendance, @dg, 'OrangeHRM\\Attendance\\Api\\KioskDeviceAPI' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\KioskDeviceAPI');

INSERT INTO ohrm_user_role_data_group (`user_role_id`, `data_group_id`, `can_read`, `can_create`, `can_update`, `can_delete`, `self`)
SELECT t.role_id, @dg, 1, 1, 0, 1, 0 FROM (SELECT 1 AS role_id UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = t.role_id AND x.data_group_id = @dg);

INSERT INTO ohrm_screen (`name`, `module_id`, `action_url`, `menu_configurator`)
SELECT 'BR Kiosk Devices', @module_attendance, 'brKioskDevices', 'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brKioskDevices');
SET @screen = (SELECT id FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brKioskDevices');

INSERT INTO ohrm_user_role_screen (`user_role_id`, `screen_id`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT t.role_id, @screen, 1, 1, 0, 1 FROM (SELECT 1 AS role_id UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = t.role_id AND x.screen_id = @screen);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'Kiosk Devices', @screen, 56, 3, 880, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_menu_item WHERE screen_id = @screen);

INSERT INTO ohrm_i18n_lang_string (unit_id, group_id, value, version)
SELECT 'Kiosk Devices', 1, 'Kiosk Devices', NULL FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_i18n_lang_string x WHERE x.unit_id = 'Kiosk Devices' AND x.group_id = 1);
SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
INSERT INTO ohrm_i18n_translate (lang_string_id, language_id, value, customized, modified_at)
SELECT ls.id, @lang_pt_br, 'Ponto do posto', 1, NOW() FROM ohrm_i18n_lang_string ls
WHERE ls.group_id = 1 AND ls.unit_id = 'Kiosk Devices'
  AND NOT EXISTS (SELECT 1 FROM ohrm_i18n_translate t WHERE t.lang_string_id = ls.id AND t.language_id = @lang_pt_br);
UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;

-- Conferencia:
--   SELECT d.id, s.name, d.name, d.created_at, d.last_seen_at, d.revoked_at FROM ohrm_br_kiosk_device d JOIN ohrm_subunit s ON s.id = d.subunit_id;
--   SELECT attendance_record_id, new_value, note, changed_at FROM ohrm_attendance_audit_log WHERE action = 'KIOSK' ORDER BY id DESC;
