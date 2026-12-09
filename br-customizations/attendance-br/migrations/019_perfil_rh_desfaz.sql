-- Desfaz a 019 (perfil RH). Antes, troque o perfil de quem for RH (Admin ou
-- ESS): usuario com perfil apagado nao entra mais.
SET @rh := (SELECT id FROM ohrm_user_role WHERE name = 'RH');
DELETE FROM ohrm_module_default_page WHERE user_role_id = @rh;
DELETE FROM ohrm_home_page WHERE user_role_id = @rh;
DELETE FROM ohrm_workflow_state_machine WHERE role = 'RH';
DELETE FROM ohrm_user_role_data_group WHERE user_role_id = @rh;
DELETE FROM ohrm_user_role_screen WHERE user_role_id = @rh;
DELETE FROM ohrm_user_role WHERE id = @rh AND NOT EXISTS (SELECT 1 FROM ohrm_user WHERE user_role_id = @rh AND deleted = 0);
