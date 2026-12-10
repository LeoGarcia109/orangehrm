-- Desfaz a 021 (escalas e regra de ponto). APAGA a escala de cada pessoa:
-- faca backup antes. Os feriados ficam (servem as Folgas tambem); para tira-los,
-- apague em Folgas > Configurar > Feriados.
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');

DELETE x FROM ohrm_user_role_data_group x JOIN ohrm_data_group g ON g.id = x.data_group_id
 WHERE g.`name` IN ('apiv2_attendance_br_escala', 'apiv2_attendance_br_escala_pessoa',
                    'apiv2_attendance_br_regra_ponto', 'apiv2_attendance_br_inconsistencia');
DELETE FROM ohrm_api_permission
 WHERE api_name IN ('OrangeHRM\\Attendance\\Api\\EscalaAPI', 'OrangeHRM\\Attendance\\Api\\EscalaPessoaAPI',
                    'OrangeHRM\\Attendance\\Api\\RegraPontoAPI', 'OrangeHRM\\Attendance\\Api\\InconsistenciaAPI');
DELETE FROM ohrm_data_group
 WHERE `name` IN ('apiv2_attendance_br_escala', 'apiv2_attendance_br_escala_pessoa',
                  'apiv2_attendance_br_regra_ponto', 'apiv2_attendance_br_inconsistencia');

DELETE m FROM ohrm_menu_item m JOIN ohrm_screen s ON s.id = m.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url IN ('brEscalas', 'brRegraPonto', 'brInconsistencias');
DELETE x FROM ohrm_user_role_screen x JOIN ohrm_screen s ON s.id = x.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url IN ('brEscalas', 'brRegraPonto', 'brInconsistencias');
DELETE FROM ohrm_screen
 WHERE module_id = @module_attendance AND action_url IN ('brEscalas', 'brRegraPonto', 'brInconsistencias');

DROP TABLE IF EXISTS ohrm_br_escala_auditoria;
DROP TABLE IF EXISTS ohrm_br_escala_pessoa;
DROP TABLE IF EXISTS ohrm_br_escala_jornada;
DROP TABLE IF EXISTS ohrm_br_escala;
DROP TABLE IF EXISTS ohrm_br_regra_ponto;
