-- ============================================================================
-- OrangeHRM BR - Migracao 023: a batida e' so' do funcionario
-- (2026-12-10, Seu Posto)
-- ============================================================================
--
-- Regra do HRR (Leandro, 10/12/2026): ninguem alem do proprio funcionario
-- cria, muda ou apaga batida dele -- nem RH, nem Admin, nem gestor -- para a
-- empresa nao ser acusada de fraude de ponto. Batida esquecida ou errada
-- vira PEDIDO DE CORRECAO do funcionario; so' o RH decide (resposta 22 do
-- Ruan) e ninguem decide o proprio pedido. Aprovar aplica o que o
-- funcionario pediu.
--
-- O codigo ja' bloqueia (PunchOwnershipRules); aqui:
--   1. Workflow do ponto: tira de Admin, RH e Supervisor bater por outro
--      (procuracao), mudar horario e apagar batida. Guarda o que tirou em
--      ohrm_br_workflow_023 para o desfaz.
--   2. Telas "Editar registro de funcionario" e "Bater por funcionario":
--      tira o acesso de Admin, RH e Supervisor (guardado em
--      ohrm_br_screen_023).
--   3. API de funcionario (/employees/{n}/records): Admin, RH e Supervisor
--      so' leem.
--   4. Pedido de correcao: aceita batida que faltou (sem registro), guarda o
--      tipo e o que o RH escreveu; o funcionario (ESS) pede, ve os proprios e
--      desiste; tela "Pedidos de correcao" para todos.
--   5. Trilha: BLOCKED (tentativa recusada), RECTIFY_APPROVE, RECTIFY_REJECT.
--
-- Idempotente. Desfazer: 023_batida_so_do_funcionario_desfaz.sql.
-- ----------------------------------------------------------------------------

-- ----------------------------------------------------------------------------
-- 1. Workflow do ponto (workflow 1): acoes 2 e 3 (mudar horario), 5 e 6
--    (bater por outro), 7 (apagar) saem de ADMIN, RH e SUPERVISOR.
--    As do ESS (o proprio funcionario) ficam como estao.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ohrm_br_workflow_023 LIKE ohrm_workflow_state_machine;

INSERT INTO ohrm_br_workflow_023
SELECT w.* FROM ohrm_workflow_state_machine w
 WHERE w.workflow = '1'
   AND w.role IN ('ADMIN', 'RH', 'SUPERVISOR')
   AND w.action IN ('2', '3', '5', '6', '7')
   AND NOT EXISTS (SELECT 1 FROM ohrm_br_workflow_023 b WHERE b.id = w.id);

DELETE FROM ohrm_workflow_state_machine
 WHERE workflow = '1'
   AND role IN ('ADMIN', 'RH', 'SUPERVISOR')
   AND action IN ('2', '3', '5', '6', '7');

-- ----------------------------------------------------------------------------
-- 2. Telas de editar e de bater por outro
-- ----------------------------------------------------------------------------
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');

CREATE TABLE IF NOT EXISTS ohrm_br_screen_023 LIKE ohrm_user_role_screen;

INSERT INTO ohrm_br_screen_023
SELECT rs.* FROM ohrm_user_role_screen rs
  JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance
   AND s.action_url IN ('editEmployeeAttendanceRecord', 'proxyPunchInPunchOut')
   AND rs.user_role_id IN (1, 3, @rh)
   AND NOT EXISTS (SELECT 1 FROM ohrm_br_screen_023 b WHERE b.id = rs.id);

DELETE rs FROM ohrm_user_role_screen rs
  JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance
   AND s.action_url IN ('editEmployeeAttendanceRecord', 'proxyPunchInPunchOut')
   AND rs.user_role_id IN (1, 3, @rh);

-- ----------------------------------------------------------------------------
-- 3. API /employees/{n}/records: para os outros, so' leitura
-- ----------------------------------------------------------------------------
UPDATE ohrm_user_role_data_group g
  JOIN ohrm_data_group d ON d.id = g.data_group_id
   SET g.can_create = 0, g.can_update = 0, g.can_delete = 0
 WHERE d.name = 'apiv2_attendance_employee_attendance_record'
   AND g.self = 0
   AND g.user_role_id IN (1, 3, @rh);

-- ----------------------------------------------------------------------------
-- 4. Pedido de correcao
-- ----------------------------------------------------------------------------
ALTER TABLE ohrm_attendance_retification MODIFY original_record_id bigint NULL;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_attendance_retification'
               AND COLUMN_NAME = 'br_kind');
SET @sql = IF(@col = 0,
    'ALTER TABLE ohrm_attendance_retification ADD COLUMN br_kind varchar(10) NOT NULL DEFAULT ''CORRIGIR'' AFTER employee_id',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_attendance_retification'
               AND COLUMN_NAME = 'decision_note');
SET @sql = IF(@col = 0,
    'ALTER TABLE ohrm_attendance_retification ADD COLUMN decision_note varchar(255) NULL AFTER approved_by_emp_number',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- O funcionario (ESS) le os proprios pedidos, pede e desiste. O recorte
-- (so' os proprios; so' o RH decide) e' no codigo.
SET @dg_retif = (SELECT id FROM ohrm_data_group WHERE `name` = 'apiv2_attendance_br_retification');
INSERT INTO ohrm_user_role_data_group (`user_role_id`, `data_group_id`, `can_read`, `can_create`, `can_update`, `can_delete`, `self`)
SELECT t.role_id, @dg_retif, t.r, t.c, t.u, t.d, 0 FROM (
    SELECT 2 AS role_id, 1 AS r, 1 AS c, 0 AS u, 1 AS d UNION ALL
    SELECT 3, 1, 1, 0, 1
) AS t
WHERE @dg_retif IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = t.role_id AND x.data_group_id = @dg_retif
);

INSERT INTO ohrm_screen (`name`, `module_id`, `action_url`, `menu_configurator`)
SELECT 'BR Punch Corrections', @module_attendance, 'brPunchCorrections',
       'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL WHERE NOT EXISTS (
    SELECT 1 FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brPunchCorrections'
);
SET @screen_corr = (SELECT id FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brPunchCorrections');

INSERT INTO ohrm_user_role_screen (`user_role_id`, `screen_id`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT t.role_id, @screen_corr, 1, t.c, t.u, t.d FROM (
    SELECT 1 AS role_id, 0 AS c, 0 AS u, 0 AS d UNION ALL
    SELECT 2, 1, 0, 1 UNION ALL
    SELECT 3, 1, 0, 1 UNION ALL
    SELECT @rh, 1, 1, 1
) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = t.role_id AND x.screen_id = @screen_corr
);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'Punch Corrections', @screen_corr, 56, 3, 860, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_menu_item WHERE screen_id = @screen_corr);

INSERT INTO ohrm_i18n_lang_string (unit_id, group_id, value, version)
SELECT 'Punch Corrections', 1, 'Punch Corrections', NULL FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_i18n_lang_string x WHERE x.unit_id = 'Punch Corrections' AND x.group_id = 1);

SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
INSERT INTO ohrm_i18n_translate (lang_string_id, language_id, value, customized, modified_at)
SELECT ls.id, @lang_pt_br, 'Pedidos de correção', 1, NOW()
FROM ohrm_i18n_lang_string ls
WHERE ls.group_id = 1 AND ls.unit_id = 'Punch Corrections'
  AND NOT EXISTS (SELECT 1 FROM ohrm_i18n_translate t WHERE t.lang_string_id = ls.id AND t.language_id = @lang_pt_br);

UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;

-- ----------------------------------------------------------------------------
-- 5. Trilha: acoes novas (monta a partir do ENUM atual)
-- ----------------------------------------------------------------------------
SET @enum_atual = (
    SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'ohrm_attendance_audit_log'
       AND COLUMN_NAME = 'action'
);
SET @valores = SUBSTRING(@enum_atual, 6, CHAR_LENGTH(@enum_atual) - 6);
SET @valores = IF(LOCATE('''BLOCKED''', @valores) = 0, CONCAT(@valores, ',''BLOCKED'''), @valores);
SET @valores = IF(LOCATE('''RECTIFY_APPROVE''', @valores) = 0, CONCAT(@valores, ',''RECTIFY_APPROVE'''), @valores);
SET @valores = IF(LOCATE('''RECTIFY_REJECT''', @valores) = 0, CONCAT(@valores, ',''RECTIFY_REJECT'''), @valores);
SET @sql = CONCAT('ALTER TABLE ohrm_attendance_audit_log MODIFY COLUMN `action` ENUM(', @valores, ') NOT NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- Conferencia:
--   SELECT role, state, action FROM ohrm_workflow_state_machine WHERE workflow = '1' ORDER BY role;
--     -> so' ESS USER (0 bater entrada, 1 bater saida)
--   SELECT * FROM ohrm_br_workflow_023;   -- o que saiu
--   SHOW COLUMNS FROM ohrm_attendance_retification;
--   SELECT action, note, changed_by_emp_number, changed_at
--     FROM ohrm_attendance_audit_log WHERE action IN ('BLOCKED','RECTIFY','RECTIFY_APPROVE','RECTIFY_REJECT');
-- ----------------------------------------------------------------------------
