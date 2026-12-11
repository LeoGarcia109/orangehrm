-- Desfaz a 030 (modalidade e banco de horas). Voltar o codigo ANTES: o codigo
-- da 030 le hs_hr_employee.modalidade e as tabelas novas.
-- APAGA os movimentos do banco de horas (HE pagas, descontos, estornos) e o
-- historico da modalidade: faca backup antes.
-- Quem foi convertido pela 030 e ainda esta no cargo novo volta ao cargo "X HORISTA".
SET NAMES utf8mb4;
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');

DELETE x FROM ohrm_user_role_data_group x JOIN ohrm_data_group g ON g.id = x.data_group_id
 WHERE g.`name` IN ('apiv2_attendance_br_banco_horas', 'apiv2_attendance_br_banco_horas_movimento',
                    'apiv2_attendance_br_banco_horas_fechamento');
DELETE FROM ohrm_api_permission
 WHERE api_name IN ('OrangeHRM\\Attendance\\Api\\BancoHorasAPI', 'OrangeHRM\\Attendance\\Api\\BancoHorasMovimentoAPI',
                    'OrangeHRM\\Attendance\\Api\\BancoHorasFechamentoAPI');
DELETE FROM ohrm_data_group
 WHERE `name` IN ('apiv2_attendance_br_banco_horas', 'apiv2_attendance_br_banco_horas_movimento',
                  'apiv2_attendance_br_banco_horas_fechamento');

DELETE m FROM ohrm_menu_item m JOIN ohrm_screen s ON s.id = m.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brBancoHoras';
DELETE x FROM ohrm_user_role_screen x JOIN ohrm_screen s ON s.id = x.screen_id
 WHERE s.module_id = @module_attendance AND s.action_url = 'brBancoHoras';
DELETE FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brBancoHoras';

DROP TRIGGER IF EXISTS br_bh_mov_sem_update;
DROP TRIGGER IF EXISTS br_bh_mov_sem_delete;
DROP TABLE IF EXISTS ohrm_br_banco_horas_movimento;

-- o cargo de antes (so' de quem continua no cargo que a 030 deu)
UPDATE hs_hr_employee e JOIN ohrm_br_030_cargo_horista_backup b ON b.emp_number = e.emp_number
   SET e.job_title_code = b.job_title_code_antes
 WHERE e.job_title_code = b.job_title_code_depois;
UPDATE ohrm_job_title j
   SET j.is_deleted = 0
 WHERE j.id IN (SELECT job_title_code_antes FROM ohrm_br_030_cargo_horista_backup);
DROP TABLE IF EXISTS ohrm_br_030_cargo_horista_backup;

DROP TRIGGER IF EXISTS br_modalidade_hist_sem_update;
DROP TRIGGER IF EXISTS br_modalidade_hist_sem_delete;
DROP TABLE IF EXISTS ohrm_br_modalidade_historico;

DROP PROCEDURE IF EXISTS br030_drop_col;
DELIMITER //
CREATE PROCEDURE br030_drop_col(IN t VARCHAR(64), IN c VARCHAR(64))
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
    SET @s = CONCAT('ALTER TABLE ', t, ' DROP COLUMN ', c);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END //
DELIMITER ;
CALL br030_drop_col('hs_hr_employee', 'modalidade');
CALL br030_drop_col('ohrm_br_regra_ponto', 'bh_inicio');
CALL br030_drop_col('ohrm_br_regra_ponto', 'bh_vencimento');
CALL br030_drop_col('ohrm_br_regra_ponto', 'alerta_saldo_negativo_ativo');
DROP PROCEDURE IF EXISTS br030_drop_col;
-- A auditoria da regra (ohrm_br_escala_auditoria) e os cargos criados pela 030 ficam.
