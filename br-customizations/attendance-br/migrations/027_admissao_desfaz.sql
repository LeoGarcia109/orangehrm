-- ============================================================================
-- OrangeHRM BR - Desfaz a migracao 027 (admissao pelo link)
-- ============================================================================
-- Apaga o registro das admissoes (ficha em rascunho/enviada e o estado dos
-- documentos). Os ANEXOS na ficha (hs_hr_emp_attachment) e o que ja' foi
-- aprovado para o cadastro FICAM. Voltar o codigo antes.
-- ----------------------------------------------------------------------------
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
DELETE mi FROM ohrm_menu_item mi JOIN ohrm_screen s ON s.id = mi.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brOnboarding';
DELETE rs FROM ohrm_user_role_screen rs JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brOnboarding';
DELETE FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brOnboarding';
DELETE g FROM ohrm_user_role_data_group g JOIN ohrm_data_group d ON d.id = g.data_group_id
 WHERE d.name = 'apiv2_attendance_br_onboardings';
DELETE FROM ohrm_api_permission WHERE api_name = 'OrangeHRM\\Attendance\\Api\\OnboardingAPI';
DELETE FROM ohrm_data_group WHERE name = 'apiv2_attendance_br_onboardings';
DELETE FROM hs_hr_config WHERE name IN ('attendance.br.onboarding.docs', 'attendance.br.onboarding.welcome', 'attendance.br.onboarding.farewell');
DROP TABLE IF EXISTS ohrm_br_onboarding_doc;
DROP TABLE IF EXISTS ohrm_br_onboarding;
