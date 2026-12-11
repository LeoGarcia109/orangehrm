-- ============================================================================
-- OrangeHRM BR - Migracao 030: modalidade (integral/horista) e banco de horas
-- (2026-12-11, Grupo HRR; regras aprovadas pelo Leandro com as respostas do Ruan)
-- ============================================================================
--
-- 1. MODALIDADE no cadastro (PIM > Trabalho): INTEGRAL (padrao) ou HORISTA,
--    no lugar dos cargos duplicados "... HORISTA".
--      hs_hr_employee.modalidade            - a modalidade de hoje
--      ohrm_br_modalidade_historico         - quem mudou, de que para que, quando (so' de inserir)
--      ohrm_br_030_cargo_horista_backup     - o cargo de antes de quem foi convertido (para desfazer)
--    Conversao: quem tem um cargo "X HORISTA" passa para o cargo "X" com
--    modalidade HORISTA (o cargo "X" e' criado se nao existir). O cargo
--    antigo so' e' desativado (is_deleted = 1, o "excluir" do Orange, que
--    mantem a linha) se nada mais aponta para ele.
--
-- 2. BANCO DE HORAS: movimentos do RH, so' de inserir (gatilhos recusam
--    UPDATE e DELETE; estorno e' um movimento novo de sinal contrario).
--      ohrm_br_banco_horas_movimento - HE_PAGA (sai do banco), DESCONTO_FOLHA
--                                      (negativo descontado no fechamento do dia 19),
--                                      SALDO_INICIAL (Solides), ESTORNO
--    Regra de ponto ganha: bh_inicio (o dia em que o banco comeca no Orange),
--    bh_vencimento (MANTER | ZERAR o credito vencido) e
--    alerta_saldo_negativo_ativo (o alerta "negativo > 2h no dia" foi
--    descartado pelo RH: desligado).
--    Tela Ponto > Frequencia > Banco de horas e as 3 APIs, para Admin e RH.
--
-- Pode rodar de novo. Desfazer: 030_modalidade_banco_horas_desfaz.sql.
-- Aplicar ANTES de publicar o codigo (a ficha do funcionario le a coluna nova).
-- ----------------------------------------------------------------------------

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS br030_add_col;
DELIMITER //
CREATE PROCEDURE br030_add_col(IN t VARCHAR(64), IN c VARCHAR(64), IN def TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
    SET @s = CONCAT('ALTER TABLE ', t, ' ADD COLUMN ', c, ' ', def);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END //
DELIMITER ;

-- ----------------------------------------------------------------------------
-- 1. Modalidade
-- ----------------------------------------------------------------------------
CALL br030_add_col('hs_hr_employee', 'modalidade',
  'ENUM(''INTEGRAL'',''HORISTA'') NOT NULL DEFAULT ''INTEGRAL'' COMMENT ''BR 030: modalidade do contrato''');

CREATE TABLE IF NOT EXISTS ohrm_br_modalidade_historico (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_number INT NOT NULL,
  antes VARCHAR(10) NULL,
  depois VARCHAR(10) NOT NULL,
  origem VARCHAR(20) NOT NULL,               -- TELA | MIGRACAO_030
  observacao VARCHAR(255) NULL,
  user_id INT NULL,                          -- ohrm_user.id (NULL = migracao)
  em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_br_modalidade_hist_emp (emp_number, em),
  CONSTRAINT fk_br_modalidade_hist_emp FOREIGN KEY (emp_number)
    REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS br_modalidade_hist_sem_update;
CREATE TRIGGER br_modalidade_hist_sem_update BEFORE UPDATE ON ohrm_br_modalidade_historico
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Historico da modalidade e so de inserir';
DROP TRIGGER IF EXISTS br_modalidade_hist_sem_delete;
CREATE TRIGGER br_modalidade_hist_sem_delete BEFORE DELETE ON ohrm_br_modalidade_historico
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Historico da modalidade e so de inserir';

CREATE TABLE IF NOT EXISTS ohrm_br_030_cargo_horista_backup (
  emp_number INT PRIMARY KEY,
  job_title_code_antes INT NOT NULL,
  cargo_antes VARCHAR(100) NOT NULL,
  job_title_code_depois INT NOT NULL,
  modalidade_antes VARCHAR(10) NOT NULL,
  em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Os cargos "X HORISTA" (em qualquer caixa, com ou sem espacos a mais) e o "X" de cada um
DROP TEMPORARY TABLE IF EXISTS tmp_br030_cargo;
CREATE TEMPORARY TABLE tmp_br030_cargo (
  id INT PRIMARY KEY,
  nome VARCHAR(100),
  base_nome VARCHAR(100),
  base_id INT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_br030_cargo (id, nome, base_nome)
SELECT j.id, j.job_title,
       TRIM(REGEXP_REPLACE(j.job_title, '[[:space:]]+HORISTA[[:space:]]*$', '', 1, 0, 'i'))
  FROM ohrm_job_title j
 WHERE j.job_title REGEXP '[[:space:]]HORISTA[[:space:]]*$';

-- o "X" que ja existe (ativo de preferencia)
UPDATE tmp_br030_cargo t
   SET t.base_id = (SELECT b.id FROM ohrm_job_title b
                     WHERE b.job_title = t.base_nome AND b.id <> t.id
                     ORDER BY b.is_deleted, b.id LIMIT 1);

-- o "X" que nao existe e' criado (so' se alguem precisa dele)
INSERT INTO ohrm_job_title (job_title, job_description, note, is_deleted)
SELECT DISTINCT t.base_nome, NULL, 'Criado pela migracao 030 (cargo sem o HORISTA)', 0
  FROM tmp_br030_cargo t
 WHERE t.base_id IS NULL
   AND EXISTS (SELECT 1 FROM hs_hr_employee e WHERE e.job_title_code = t.id);
UPDATE tmp_br030_cargo t
   SET t.base_id = (SELECT b.id FROM ohrm_job_title b
                     WHERE b.job_title = t.base_nome AND b.id <> t.id
                     ORDER BY b.is_deleted, b.id LIMIT 1)
 WHERE t.base_id IS NULL;

-- reativa o "X" se estava excluido e vai receber gente
UPDATE ohrm_job_title b JOIN tmp_br030_cargo t ON t.base_id = b.id
   SET b.is_deleted = 0
 WHERE b.is_deleted = 1
   AND EXISTS (SELECT 1 FROM hs_hr_employee e WHERE e.job_title_code = t.id);

-- backup de quem vai mudar (ativos e desligados)
INSERT INTO ohrm_br_030_cargo_horista_backup (emp_number, job_title_code_antes, cargo_antes, job_title_code_depois, modalidade_antes)
SELECT e.emp_number, t.id, t.nome, t.base_id, e.modalidade
  FROM hs_hr_employee e JOIN tmp_br030_cargo t ON t.id = e.job_title_code
 WHERE t.base_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM ohrm_br_030_cargo_horista_backup x WHERE x.emp_number = e.emp_number);

-- historico antes de mudar (antes = modalidade de agora)
INSERT INTO ohrm_br_modalidade_historico (emp_number, antes, depois, origem, observacao, user_id)
SELECT e.emp_number, e.modalidade, 'HORISTA', 'MIGRACAO_030', CONCAT('Cargo "', t.nome, '" virou "', t.base_nome, '" + Horista'), NULL
  FROM hs_hr_employee e JOIN tmp_br030_cargo t ON t.id = e.job_title_code
 WHERE t.base_id IS NOT NULL;

UPDATE hs_hr_employee e JOIN tmp_br030_cargo t ON t.id = e.job_title_code
   SET e.job_title_code = t.base_id, e.modalidade = 'HORISTA'
 WHERE t.base_id IS NOT NULL;

-- o cargo "X HORISTA" so' e' desativado se nada mais aponta para ele
UPDATE ohrm_job_title j JOIN tmp_br030_cargo t ON t.id = j.id
   SET j.is_deleted = 1
 WHERE j.is_deleted = 0
   AND NOT EXISTS (SELECT 1 FROM hs_hr_employee x WHERE x.job_title_code = j.id)
   AND NOT EXISTS (SELECT 1 FROM ohrm_job_vacancy x WHERE x.job_title_code = j.id)
   AND NOT EXISTS (SELECT 1 FROM ohrm_kpi x WHERE x.job_title_code = j.id)
   AND NOT EXISTS (SELECT 1 FROM ohrm_performance_review x WHERE x.job_title_code = j.id)
   AND NOT EXISTS (SELECT 1 FROM ohrm_br_job_profile x WHERE x.job_title_id = j.id)
   AND NOT EXISTS (SELECT 1 FROM hs_hr_jobtit_empstat x WHERE x.jobtit_code = j.id)
   AND NOT EXISTS (SELECT 1 FROM ohrm_job_specification_attachment x WHERE x.job_title_id = j.id);

DROP TEMPORARY TABLE IF EXISTS tmp_br030_cargo;

-- ----------------------------------------------------------------------------
-- 2. Regra de ponto: inicio do banco, credito vencido, alerta de negativo desligado
-- ----------------------------------------------------------------------------
SET @tinha_alerta = (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_br_regra_ponto'
                        AND COLUMN_NAME = 'alerta_saldo_negativo_ativo');
CALL br030_add_col('ohrm_br_regra_ponto', 'bh_inicio', 'DATE NULL COMMENT ''dia em que o banco de horas comeca a contar no Orange''');
CALL br030_add_col('ohrm_br_regra_ponto', 'bh_vencimento', 'ENUM(''MANTER'',''ZERAR'') NOT NULL DEFAULT ''MANTER''');
CALL br030_add_col('ohrm_br_regra_ponto', 'alerta_saldo_negativo_ativo', 'TINYINT(1) NOT NULL DEFAULT 0');

INSERT INTO ohrm_br_escala_auditoria (alvo, alvo_id, acao, antes, depois, user_id)
SELECT 'REGRA', r.id, 'REGRA_ALTERADA',
       JSON_OBJECT('alertaSaldoNegativoAtivo', TRUE),
       JSON_OBJECT('alertaSaldoNegativoAtivo', FALSE, 'bhVencimento', 'MANTER', 'bhInicio', NULL,
                   'motivo', 'Migracao 030: alerta de negativo > 2h no dia descartado pelo RH (11/12/2026)'),
       NULL
  FROM ohrm_br_regra_ponto r
 WHERE r.ativa = 1 AND @tinha_alerta = 0;

DROP PROCEDURE IF EXISTS br030_add_col;

-- ----------------------------------------------------------------------------
-- 3. Movimentos do banco de horas (so' de inserir)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ohrm_br_banco_horas_movimento (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_number INT NOT NULL,
  tipo VARCHAR(20) NOT NULL,                 -- HE_PAGA | DESCONTO_FOLHA | SALDO_INICIAL | ESTORNO
  minutos INT NOT NULL,                      -- com sinal: HE_PAGA < 0, DESCONTO_FOLHA > 0
  competencia CHAR(7) NOT NULL,              -- 'AAAA-MM' (mes civil) de onde o movimento entra
  data DATE NOT NULL,                        -- o dia a partir do qual conta no saldo
  periodo_inicio DATE NULL,                  -- o mes do ponto (20 a 19) a que se refere
  periodo_fim DATE NULL,
  estorno_de INT NULL,                       -- o movimento que este desfaz
  observacao VARCHAR(500) NULL,
  criado_por INT NULL,                       -- ohrm_user.id
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_br_bh_mov_estorno (estorno_de),
  KEY ix_br_bh_mov_emp (emp_number, data),
  KEY ix_br_bh_mov_periodo (periodo_fim, tipo),
  CONSTRAINT fk_br_bh_mov_emp FOREIGN KEY (emp_number)
    REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE,
  CONSTRAINT fk_br_bh_mov_estorno FOREIGN KEY (estorno_de)
    REFERENCES ohrm_br_banco_horas_movimento (id),
  CONSTRAINT ck_br_bh_mov_tipo CHECK (tipo IN ('HE_PAGA', 'DESCONTO_FOLHA', 'SALDO_INICIAL', 'ESTORNO')),
  CONSTRAINT ck_br_bh_mov_sinal CHECK (
    (tipo = 'HE_PAGA' AND minutos < 0) OR (tipo = 'DESCONTO_FOLHA' AND minutos > 0)
    OR (tipo IN ('SALDO_INICIAL', 'ESTORNO') AND minutos <> 0)),
  CONSTRAINT ck_br_bh_mov_comp CHECK (competencia REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS br_bh_mov_sem_update;
CREATE TRIGGER br_bh_mov_sem_update BEFORE UPDATE ON ohrm_br_banco_horas_movimento
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Banco de horas: movimento nao se altera (estorne)';
DROP TRIGGER IF EXISTS br_bh_mov_sem_delete;
CREATE TRIGGER br_bh_mov_sem_delete BEFORE DELETE ON ohrm_br_banco_horas_movimento
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Banco de horas: movimento nao se apaga (estorne)';

-- ----------------------------------------------------------------------------
-- 4. Tela (Ponto > Frequencia > Banco de horas) e APIs, para Admin e RH
-- ----------------------------------------------------------------------------
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @admin = (SELECT id FROM ohrm_user_role WHERE `name` = 'Admin');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');
SET @menu_frequencia = (
  SELECT m.parent_id FROM ohrm_menu_item m JOIN ohrm_screen s ON s.id = m.screen_id
  WHERE s.action_url = 'brInconsistencias' LIMIT 1
);

INSERT INTO ohrm_screen (`name`, module_id, action_url, menu_configurator)
SELECT 'BR Banco de Horas', @module_attendance, 'brBancoHoras', 'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_screen s WHERE s.module_id = @module_attendance AND s.action_url = 'brBancoHoras');

INSERT INTO ohrm_user_role_screen (user_role_id, screen_id, can_read, can_create, can_update, can_delete)
SELECT r.id, s.id, 1, 1, 0, 0
FROM ohrm_screen s
JOIN ohrm_user_role r ON r.id IN (@admin, @rh)
WHERE s.module_id = @module_attendance AND s.action_url = 'brBancoHoras'
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = r.id AND x.screen_id = s.id);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'Banco de horas', s.id, @menu_frequencia, 3, 1150, 1
FROM ohrm_screen s
WHERE s.module_id = @module_attendance AND s.action_url = 'brBancoHoras'
  AND @menu_frequencia IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_menu_item m WHERE m.screen_id = s.id);

INSERT INTO ohrm_data_group (`name`, `description`, can_read, can_create, can_update, can_delete)
SELECT t.nome, t.descr, 1, t.c, 0, 0 FROM (
  SELECT 'apiv2_attendance_br_banco_horas' AS nome, 'API-v2 Attendance BR - Banco de horas (saldo)' AS descr, 0 AS c UNION ALL
  SELECT 'apiv2_attendance_br_banco_horas_movimento', 'API-v2 Attendance BR - Banco de horas (movimentos)', 1 UNION ALL
  SELECT 'apiv2_attendance_br_banco_horas_fechamento', 'API-v2 Attendance BR - Banco de horas (fechamento)', 1
) AS t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group g WHERE g.`name` = t.nome);

INSERT INTO ohrm_api_permission (module_id, data_group_id, api_name)
SELECT @module_attendance, g.id, t.api FROM (
  SELECT 'apiv2_attendance_br_banco_horas' AS grupo, 'OrangeHRM\\Attendance\\Api\\BancoHorasAPI' AS api UNION ALL
  SELECT 'apiv2_attendance_br_banco_horas_movimento', 'OrangeHRM\\Attendance\\Api\\BancoHorasMovimentoAPI' UNION ALL
  SELECT 'apiv2_attendance_br_banco_horas_fechamento', 'OrangeHRM\\Attendance\\Api\\BancoHorasFechamentoAPI'
) AS t
JOIN ohrm_data_group g ON g.`name` = t.grupo
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission p WHERE p.api_name = t.api);

INSERT INTO ohrm_user_role_data_group (user_role_id, data_group_id, can_read, can_create, can_update, can_delete, self)
SELECT r.id, g.id, g.can_read, g.can_create, g.can_update, g.can_delete, 0
FROM ohrm_data_group g
JOIN ohrm_user_role r ON r.id IN (@admin, @rh)
WHERE g.`name` IN ('apiv2_attendance_br_banco_horas', 'apiv2_attendance_br_banco_horas_movimento',
                   'apiv2_attendance_br_banco_horas_fechamento')
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = r.id AND x.data_group_id = g.id);

-- ----------------------------------------------------------------------------
-- Conferencia:
--   SELECT * FROM ohrm_br_030_cargo_horista_backup;
--   SELECT j.job_title, e.modalidade, COUNT(*) FROM hs_hr_employee e
--     JOIN ohrm_job_title j ON j.id = e.job_title_code GROUP BY 1, 2 ORDER BY 1;
--   SELECT id, job_title, is_deleted FROM ohrm_job_title WHERE job_title LIKE '%HORISTA%';
--   SELECT bh_inicio, bh_vencimento, alerta_saldo_negativo_ativo FROM ohrm_br_regra_ponto;
--   SHOW TRIGGERS LIKE 'ohrm_br_banco_horas_movimento';
-- Depois de aplicar: limpar src/cache/orangehrm e doctrine_metadata (coluna nova na entidade Employee).
-- ----------------------------------------------------------------------------
