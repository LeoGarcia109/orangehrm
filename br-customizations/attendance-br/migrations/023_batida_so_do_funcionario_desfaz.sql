-- ============================================================================
-- OrangeHRM BR - Desfaz a migracao 023 (batida so' do funcionario)
-- ============================================================================
--
-- Devolve a Admin, RH e Supervisor o que a 023 tirou (bater por outro, mudar
-- horario, apagar, as duas telas e a escrita na API de funcionario) e tira a
-- tela "Pedidos de correcao". O codigo da 023 continua bloqueando: voltar o
-- codigo antes de rodar isto, senao nada muda na pratica.
--
-- Pedidos de correcao, as colunas novas e os valores novos do ENUM da trilha
-- ficam (linhas antigas podem usa-los). Pedido de batida que faltou ainda nao
-- aprovado (original_record_id nulo) impede voltar a coluna a NOT NULL; por
-- isso ela fica nula.
-- ----------------------------------------------------------------------------

INSERT INTO ohrm_workflow_state_machine
SELECT b.* FROM ohrm_br_workflow_023 b
 WHERE NOT EXISTS (SELECT 1 FROM ohrm_workflow_state_machine w WHERE w.id = b.id);

INSERT INTO ohrm_user_role_screen
SELECT b.* FROM ohrm_br_screen_023 b
 WHERE NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.id = b.id);

SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');
UPDATE ohrm_user_role_data_group g
  JOIN ohrm_data_group d ON d.id = g.data_group_id
   SET g.can_create = 1, g.can_update = 1, g.can_delete = 1
 WHERE d.name = 'apiv2_attendance_employee_attendance_record'
   AND g.self = 0
   AND g.user_role_id IN (1, 3, @rh);

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
DELETE mi FROM ohrm_menu_item mi
  JOIN ohrm_screen s ON s.id = mi.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brPunchCorrections';
DELETE rs FROM ohrm_user_role_screen rs
  JOIN ohrm_screen s ON s.id = rs.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brPunchCorrections';
DELETE FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brPunchCorrections';

DELETE g FROM ohrm_user_role_data_group g
  JOIN ohrm_data_group d ON d.id = g.data_group_id
 WHERE d.name = 'apiv2_attendance_br_retification' AND g.user_role_id IN (2, 3);

DROP TABLE IF EXISTS ohrm_br_workflow_023;
DROP TABLE IF EXISTS ohrm_br_screen_023;
