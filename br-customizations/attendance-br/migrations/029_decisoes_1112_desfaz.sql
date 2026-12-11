-- OrangeHRM BR - Desfaz a 029 (voltar o codigo antes). Tira o verificador
-- offline e a API dele; as colunas de contestacao e de "antes" ficam (sao
-- historico). Batida sem internet volta a exigir o codigo de 025.
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
DELETE g FROM ohrm_user_role_data_group g JOIN ohrm_data_group d ON d.id = g.data_group_id
 WHERE d.name = 'apiv2_attendance_br_punch_pin_offline';
DELETE FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\PunchPinOfflineAPI';
DELETE FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_punch_pin_offline';
DELETE FROM hs_hr_config WHERE name = 'attendance.br.correction.max_per_month';
UPDATE ohrm_br_punch_pin SET offline_salt = NULL, offline_key = NULL, offline_iterations = NULL;
