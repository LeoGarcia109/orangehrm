-- 019 — Perfil RH (2026-12-09, Seu Posto)
--
-- O Starter so' atribui Admin ou ESS. O RH do Grupo HRR (Ruan) precisa ver
-- todo mundo, mas nao mexer em sistema. Este perfil e' o Admin menos:
--   - usuarios e perfis de acesso (o RH criaria um Admin e passaria por cima);
--   - e-mail, notificacoes, idioma, modulos, LDAP, OAuth, OpenID, tema;
--   - manutencao (expurgo de dados) e marketplace.
-- Quem enxerga quem sai de RhUserRole (Admin sem usuarios); o resto, daqui.
--
-- Migracao BR nova que der permissao ao Admin (user_role_id = 1) deve dar ao
-- RH tambem, quando a tela for do dia a dia do RH.
--
-- Pode rodar de novo: so' insere o que falta. Desfazer: 019_perfil_rh_desfaz.sql.

SET @rh := (SELECT id FROM ohrm_user_role WHERE name = 'RH');
INSERT INTO ohrm_user_role (name, display_name, is_assignable, is_predefined)
SELECT 'RH', 'RH', 1, 0 FROM DUAL WHERE @rh IS NULL;
SET @rh := (SELECT id FROM ohrm_user_role WHERE name = 'RH');
SET @admin := (SELECT id FROM ohrm_user_role WHERE name = 'Admin');
SET @ess := (SELECT id FROM ohrm_user_role WHERE name = 'ESS');

-- O que fica de fora, por nome (os ids mudam de instalacao para instalacao).
DROP TEMPORARY TABLE IF EXISTS br_rh_fora_tela;
CREATE TEMPORARY TABLE br_rh_fora_tela (action_url VARCHAR(255) PRIMARY KEY);
INSERT INTO br_rh_fora_tela VALUES
  ('viewSystemUsers'), ('saveSystemUser'), ('deleteSystemUsers'),
  ('listMailConfiguration'), ('viewEmailNotification'), ('saveSubscriber'),
  ('localization'), ('languagePackage'), ('languageCustomization'),
  ('saveLanguageCustomization'), ('exportLanguagePackage'), ('fixLanguageStringErrors'),
  ('languageImport'), ('viewModules'), ('openIdProvider'), ('registerOAuthClient'),
  ('addTheme'), ('ldapConfiguration'), ('workspaceNotificationConfiguration'),
  ('purgeEmployee'), ('purgeCandidateData'), ('accessEmployeeData'),
  ('viewMaintenanceModule'), ('ohrmAddons');

DROP TEMPORARY TABLE IF EXISTS br_rh_fora_grupo;
CREATE TEMPORARY TABLE br_rh_fora_grupo (name VARCHAR(255) PRIMARY KEY);
INSERT INTO br_rh_fora_grupo VALUES
  ('apiv2_admin_user'), ('apiv2_admin_validation_user_name'),
  ('apiv2_admin_email_configuration'), ('apiv2_admin_email_subscribers'), ('apiv2_admin_email_subscriptions'),
  ('apiv2_admin_i18n_language_translation_errors'), ('apiv2_admin_i18n_translation_import'),
  ('apiv2_admin_i18n_translation_validation'),
  ('apiv2_admin_ldap_config'), ('apiv2_admin_ldap_test_connection'), ('apiv2_admin_ldap_user_sync'),
  ('apiv2_admin_localization'), ('apiv2_admin_localization_bulk_translations'),
  ('apiv2_admin_localization_groups'), ('apiv2_admin_localization_languages'),
  ('apiv2_admin_localization_translations'),
  ('apiv2_admin_modules'), ('apiv2_admin_oauth_client'), ('apiv2_auth_openid_provider'),
  ('apiv2_admin_workspace_notification_config'), ('apiv2_admin_workspace_notification_registrations'),
  ('apiv2_admin_workspace_notification_test'),
  ('apiv2_corporate_branding_theme'), ('apiv2_corporate_branding_theme_preview'),
  ('apiv2_maintenance_purge_candidate'), ('apiv2_maintenance_purge_employee'),
  ('system_users'), ('user_roles');

-- Telas: as do Admin, menos as de fora; nas de fora, o que o ESS ja' tem.
INSERT INTO ohrm_user_role_screen (user_role_id, screen_id, can_read, can_create, can_update, can_delete)
SELECT @rh, p.screen_id, p.can_read, p.can_create, p.can_update, p.can_delete
FROM ohrm_user_role_screen p
JOIN ohrm_screen s ON s.id = p.screen_id
WHERE p.user_role_id = @admin
  AND s.action_url NOT IN (SELECT action_url FROM br_rh_fora_tela)
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = @rh AND x.screen_id = p.screen_id);

INSERT INTO ohrm_user_role_screen (user_role_id, screen_id, can_read, can_create, can_update, can_delete)
SELECT @rh, p.screen_id, p.can_read, p.can_create, p.can_update, p.can_delete
FROM ohrm_user_role_screen p
JOIN ohrm_screen s ON s.id = p.screen_id
WHERE p.user_role_id = @ess
  AND s.action_url IN (SELECT action_url FROM br_rh_fora_tela)
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = @rh AND x.screen_id = p.screen_id);

-- Grupos de dados: o mesmo criterio.
INSERT INTO ohrm_user_role_data_group (user_role_id, data_group_id, can_read, can_create, can_update, can_delete, self)
SELECT @rh, p.data_group_id, p.can_read, p.can_create, p.can_update, p.can_delete, p.self
FROM ohrm_user_role_data_group p
JOIN ohrm_data_group d ON d.id = p.data_group_id
WHERE p.user_role_id = @admin
  AND d.name NOT IN (SELECT name FROM br_rh_fora_grupo)
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = @rh AND x.data_group_id = p.data_group_id AND x.self <=> p.self);

INSERT INTO ohrm_user_role_data_group (user_role_id, data_group_id, can_read, can_create, can_update, can_delete, self)
SELECT @rh, p.data_group_id, p.can_read, p.can_create, p.can_update, p.can_delete, p.self
FROM ohrm_user_role_data_group p
JOIN ohrm_data_group d ON d.id = p.data_group_id
WHERE p.user_role_id = @ess
  AND d.name IN (SELECT name FROM br_rh_fora_grupo)
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = @rh AND x.data_group_id = p.data_group_id AND x.self <=> p.self);

-- Aprovacoes (ferias, folha de horas, ponto, recrutamento, avaliacao): as do
-- Admin. O papel no fluxo casa pelo nome do perfil, sem diferenciar caixa.
INSERT INTO ohrm_workflow_state_machine (workflow, state, role, action, resulting_state, roles_to_notify, priority)
SELECT w.workflow, w.state, 'RH', w.action, w.resulting_state, w.roles_to_notify, w.priority
FROM ohrm_workflow_state_machine w
WHERE w.role = 'ADMIN'
  AND NOT EXISTS (
    SELECT 1 FROM ohrm_workflow_state_machine x
    WHERE x.role = 'RH' AND x.workflow = w.workflow AND x.state = w.state AND x.action = w.action
  );

-- Paginas iniciais: as do Admin; no modulo Admin, a estrutura em vez dos usuarios.
INSERT INTO ohrm_home_page (user_role_id, action, enable_class, priority)
SELECT @rh, h.action, h.enable_class, h.priority FROM ohrm_home_page h
WHERE h.user_role_id = @admin
  AND NOT EXISTS (SELECT 1 FROM ohrm_home_page x WHERE x.user_role_id = @rh AND x.action = h.action);

INSERT INTO ohrm_module_default_page (module_id, user_role_id, action, enable_class, priority)
SELECT m.module_id, @rh,
       IF(m.action = 'admin/viewSystemUsers', 'admin/viewCompanyStructure', m.action),
       m.enable_class, m.priority
FROM ohrm_module_default_page m
WHERE m.user_role_id = @admin
  AND NOT EXISTS (SELECT 1 FROM ohrm_module_default_page x WHERE x.user_role_id = @rh AND x.module_id = m.module_id);

DROP TEMPORARY TABLE IF EXISTS br_rh_fora_tela;
DROP TEMPORARY TABLE IF EXISTS br_rh_fora_grupo;
