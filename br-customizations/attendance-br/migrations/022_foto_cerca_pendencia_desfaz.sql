-- ============================================================================
-- OrangeHRM BR - Desfaz a migracao 022 (foto, cerca por pessoa, pendencia)
-- ============================================================================
--
-- ATENCAO: apaga as pendencias, o registro das fotos e as cercas por pessoa.
-- Para so' DESLIGAR o comportamento, nao rode isto: mude a configuracao
-- (ver FOTO-E-CERCA.md, "Como ligar e desligar").
--
-- Antes de rodar: voltar o codigo para antes da 022 (a entidade
-- AttendanceRecord mapeia br_pendency_status; sem a coluna, o ponto quebra).
-- Os arquivos de foto no disco ficam onde estao.
-- Os valores novos do ENUM da trilha ficam (linhas antigas podem usa-los).
-- ----------------------------------------------------------------------------

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');

DELETE mi FROM ohrm_menu_item mi
  JOIN ohrm_screen s ON s.id = mi.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url IN ('brPunchPendencies', 'brEmployeeGeofence');

DELETE rs FROM ohrm_user_role_screen rs
  JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url IN ('brPunchPendencies', 'brEmployeeGeofence');

DELETE FROM ohrm_screen
 WHERE module_id = @module_attendance AND action_url IN ('brPunchPendencies', 'brEmployeeGeofence');

DELETE g FROM ohrm_user_role_data_group g
  JOIN ohrm_data_group d ON d.id = g.data_group_id
 WHERE d.name IN ('apiv2_attendance_br_punch_pendency', 'apiv2_attendance_br_employee_geofence', 'apiv2_attendance_br_punch_rules');

DELETE FROM ohrm_api_permission
 WHERE api_name IN ('OrangeHRM\\Attendance\\Api\\PunchPendencyAPI',
                    'OrangeHRM\\Attendance\\Api\\EmployeeGeofenceAPI',
                    'OrangeHRM\\Attendance\\Api\\PunchRulesAPI');

DELETE FROM ohrm_data_group
 WHERE name IN ('apiv2_attendance_br_punch_pendency', 'apiv2_attendance_br_employee_geofence', 'apiv2_attendance_br_punch_rules');

DELETE FROM hs_hr_config WHERE name IN (
    'attendance.br.photo.mode', 'attendance.br.photo.dir', 'attendance.br.photo.max_kb',
    'attendance.br.geofence.outside_mode', 'attendance.br.gps_suspeito.verificar',
    'attendance.br.pendency.late_minutes'
);

DROP TABLE IF EXISTS ohrm_br_punch_pendency;
DROP TABLE IF EXISTS ohrm_br_punch_photo;
DROP TABLE IF EXISTS ohrm_br_geofence_employee;
DROP TABLE IF EXISTS ohrm_br_geofence_employee_log;

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'ohrm_attendance_record'
       AND COLUMN_NAME = 'br_pendency_status'
);
SET @sql = IF(@col_exists = 1,
    'ALTER TABLE ohrm_attendance_record DROP INDEX idx_br_pendency_status, DROP COLUMN br_pendency_status',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
