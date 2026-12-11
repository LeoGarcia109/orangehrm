-- ============================================================================
-- OrangeHRM BR - Desfaz a migracao 026 (ponto do posto)
-- ============================================================================
-- Apaga os aparelhos registrados (os computadores param de bater). As batidas
-- feitas no quiosque e o valor KIOSK da trilha ficam. Voltar o codigo antes.
-- ----------------------------------------------------------------------------
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
DELETE mi FROM ohrm_menu_item mi JOIN ohrm_screen s ON s.id = mi.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brKioskDevices';
DELETE rs FROM ohrm_user_role_screen rs JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brKioskDevices';
DELETE FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brKioskDevices';
DELETE g FROM ohrm_user_role_data_group g JOIN ohrm_data_group d ON d.id = g.data_group_id
 WHERE d.name = 'apiv2_attendance_br_kiosk_devices';
DELETE FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\KioskDeviceAPI';
DELETE FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_kiosk_devices';
DROP TABLE IF EXISTS ohrm_br_kiosk_device;
