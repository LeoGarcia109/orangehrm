-- ============================================================================
-- OrangeHRM BR - Desfaz a migracao 025 (acesso ao app e PIN)
-- ============================================================================
-- Para so' DESLIGAR o PIN na batida, nao rode isto:
--   UPDATE hs_hr_config SET value = 'false' WHERE name = 'attendance.br.pin.required';
-- Isto apaga links, PINs e a trilha de acesso. Usuarios criados pelo link e
-- as selfies na ficha FICAM (sao dados da pessoa). Voltar o codigo antes.
-- ----------------------------------------------------------------------------

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
DELETE mi FROM ohrm_menu_item mi JOIN ohrm_screen s ON s.id = mi.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brAccess';
DELETE rs FROM ohrm_user_role_screen rs JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brAccess';
DELETE FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brAccess';

DELETE g FROM ohrm_user_role_data_group g JOIN ohrm_data_group d ON d.id = g.data_group_id
 WHERE d.name = 'apiv2_attendance_br_access_links';
DELETE FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\AccessLinkAPI';
DELETE FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_access_links';

DELETE FROM hs_hr_config WHERE name IN (
  'attendance.br.pin.required', 'attendance.br.pin.max_failures', 'attendance.br.pin.lock_minutes',
  'attendance.br.access.link_days', 'attendance.br.access.auto_send', 'attendance.br.access.public_url'
);

DROP TABLE IF EXISTS ohrm_br_access_event;
DROP TABLE IF EXISTS ohrm_br_punch_pin;
DROP TABLE IF EXISTS ohrm_br_access_link;
