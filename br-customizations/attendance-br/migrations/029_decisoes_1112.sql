-- ============================================================================
-- OrangeHRM BR - Migracao 029: decisoes do Leandro de 11/12/2026
-- ============================================================================
-- 1. Correcao do funcionario entra na hora (como na Solides); o RH/Admin
--    contesta ("em desacordo", com motivo) sem mudar a batida. Guarda o
--    horario de antes; limite de correcoes por mes (0 = sem limite).
-- 2. Senha do app (ESS do link): 8+ com letra e numero -- so' codigo.
-- 3. PIN sem internet: chave derivada (PBKDF2) no servidor; o celular guarda
--    so' o sal e o verificador e manda a prova HMAC no lugar do PIN.
-- 4. Computador de outro posto: direto se o posto estiver entre as cercas
--    da pessoa -- ja' era assim (regra da cerca), so' testado.
-- Idempotente. Desfazer: 029_decisoes_1112_desfaz.sql.
-- ----------------------------------------------------------------------------

DROP PROCEDURE IF EXISTS br029_add_col;
DELIMITER //
CREATE PROCEDURE br029_add_col(IN t VARCHAR(64), IN c VARCHAR(64), IN def VARCHAR(255))
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
    SET @s = CONCAT('ALTER TABLE ', t, ' ADD COLUMN ', c, ' ', def);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END //
DELIMITER ;

CALL br029_add_col('ohrm_br_punch_pin', 'offline_salt', 'CHAR(32) NULL');
CALL br029_add_col('ohrm_br_punch_pin', 'offline_key', 'CHAR(64) NULL COMMENT ''hex de PBKDF2(PIN); nunca vai ao celular''');
CALL br029_add_col('ohrm_br_punch_pin', 'offline_iterations', 'INT NULL');
CALL br029_add_col('ohrm_attendance_retification', 'previous_punch_in_user_time', 'DATETIME NULL');
CALL br029_add_col('ohrm_attendance_retification', 'previous_punch_out_user_time', 'DATETIME NULL');
CALL br029_add_col('ohrm_attendance_retification', 'contest_note', 'VARCHAR(255) NULL');
CALL br029_add_col('ohrm_attendance_retification', 'contested_by_emp_number', 'INT NULL');
CALL br029_add_col('ohrm_attendance_retification', 'contested_at', 'DATETIME NULL');
DROP PROCEDURE br029_add_col;

SET @enum_atual = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_attendance_audit_log' AND COLUMN_NAME = 'action');
SET @valores = SUBSTRING(@enum_atual, 6, CHAR_LENGTH(@enum_atual) - 6);
SET @valores = IF(LOCATE('''RECTIFY_CONTEST''', @valores) = 0, CONCAT(@valores, ',''RECTIFY_CONTEST'''), @valores);
SET @sql = CONCAT('ALTER TABLE ohrm_attendance_audit_log MODIFY COLUMN `action` ENUM(', @valores, ') NOT NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO hs_hr_config (name, value)
SELECT 'attendance.br.correction.max_per_month', '0' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM hs_hr_config WHERE name = 'attendance.br.correction.max_per_month');

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');
INSERT INTO ohrm_data_group (`name`, `description`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT 'apiv2_attendance_br_punch_pin_offline', 'API-v2 Attendance BR - Offline PIN verifier', 1, 0, 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_punch_pin_offline');
SET @dg = (SELECT id FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_punch_pin_offline');
INSERT INTO ohrm_api_permission (`module_id`, `data_group_id`, `api_name`)
SELECT @module_attendance, @dg, 'OrangeHRM\\Attendance\\Api\\PunchPinOfflineAPI' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\PunchPinOfflineAPI');
INSERT INTO ohrm_user_role_data_group (`user_role_id`, `data_group_id`, `can_read`, `can_create`, `can_update`, `can_delete`, `self`)
SELECT t.role_id, @dg, 1, 0, 0, 0, 0 FROM (SELECT 1 AS role_id UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT @rh) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = t.role_id AND x.data_group_id = @dg);

-- Conferencia:
--   SELECT id, employee_id, status, previous_punch_in_user_time, contest_note, contested_at FROM ohrm_attendance_retification;
--   SELECT emp_number, offline_salt IS NOT NULL tem_offline FROM ohrm_br_punch_pin;
