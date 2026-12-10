-- ============================================================================
-- OrangeHRM BR - Migracao 022: foto na batida, cerca por pessoa e pendencia
-- (2026-12-10, Seu Posto)
-- ============================================================================
--
-- Tres coisas que a Solides Ponto faz e o Orange nao fazia:
--
-- 1. Foto na batida. O arquivo vai para o disco do volume
--    (attendance.br.photo.dir, fora do que o Apache serve); aqui fica so' o
--    registro: caminho, tamanho, SHA-256 do arquivo e a assinatura HMAC com o
--    mesmo segredo da 007. Foto trocada ou apagada no disco aparece como
--    "violada"/"ausente" na tela do RH. O hash do registro de ponto (007) e o
--    AFD/AFDT nao mudam.
--
-- 2. Cerca por pessoa. Alem das cercas do posto, a pessoa pode ter cercas
--    extras (quem cobre outro posto). A batida vale dentro de qualquer uma.
--
-- 3. Pendencia em vez de recusa. Batida fora da cerca, sem GPS, com suspeita
--    de GPS falso ou sincronizada muito depois e' gravada como pendente; o
--    gestor (Supervisor) ou o RH aprova ou recusa.
--    O registro de ponto ganha br_pendency_status:
--        NULL       batida normal
--        PENDING    tem batida esperando decisao
--        APPROVED   todas as pendencias aprovadas
--        REJECTED   alguma pendencia recusada
--    O calculo de jornada/banco de horas considera so' NULL ou APPROVED.
--
-- Configuracao em hs_hr_config (so' insere se faltar; mudar pelo Orange em
-- Ponto > Cercas por pessoa, cartao "Regras da batida", ou por UPDATE):
--   attendance.br.photo.mode            obrigatoria | opcional | desligada
--   attendance.br.photo.dir             pasta das fotos dentro do container
--   attendance.br.photo.max_kb          tamanho maximo de uma foto (KB)
--   attendance.br.geofence.outside_mode pendencia | recusar
--   attendance.br.gps_suspeito.verificar true | false
--   attendance.br.pendency.late_minutes batida offline com mais de N minutos
--                                       de atraso vira pendencia (0 = nunca)
--
-- Idempotente: pode rodar de novo. Desfazer: 022_foto_cerca_pendencia_desfaz.sql.
-- ----------------------------------------------------------------------------

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Status da pendencia no registro de ponto
-- ----------------------------------------------------------------------------
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'ohrm_attendance_record'
       AND COLUMN_NAME = 'br_pendency_status'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE ohrm_attendance_record ADD COLUMN br_pendency_status VARCHAR(10) NULL DEFAULT NULL, ADD INDEX idx_br_pendency_status (br_pendency_status)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- 2. Pendencias (uma por batida: entrada ou saida)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ohrm_br_punch_pendency (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    attendance_record_id BIGINT NOT NULL,
    employee_id INT NOT NULL,
    punch ENUM('IN', 'OUT') NOT NULL,
    reasons VARCHAR(255) NOT NULL COMMENT 'FORA_DA_CERCA, SEM_GPS, GPS_SUSPEITO, ATRASO, SEM_POSTO, SEM_CERCA',
    detail TEXT NULL COMMENT 'JSON: distancia, cerca mais proxima, precisao, sinais de GPS falso',
    latitude DECIMAL(10, 8) NULL,
    longitude DECIMAL(11, 8) NULL,
    accuracy DECIMAL(10, 2) NULL,
    justification VARCHAR(30) NULL COMMENT 'ESQUECIMENTO, SISTEMA_INDISPONIVEL, EM_SERVICO, TROCA_DE_PLANTAO',
    justification_note TEXT NULL,
    justified_by_emp_number INT NULL,
    justified_at DATETIME NULL,
    status ENUM('PENDING', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
    decided_by_emp_number INT NULL,
    decided_by_user_id INT NULL,
    decided_at DATETIME NULL,
    decision_note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_br_pendency_punch (attendance_record_id, punch),
    KEY idx_br_pendency_status (status),
    KEY idx_br_pendency_employee (employee_id),
    CONSTRAINT fk_br_pendency_record FOREIGN KEY (attendance_record_id)
        REFERENCES ohrm_attendance_record (id) ON DELETE CASCADE,
    CONSTRAINT fk_br_pendency_employee FOREIGN KEY (employee_id)
        REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
  COMMENT = 'Batida que precisa de aprovacao do gestor ou do RH';

-- ----------------------------------------------------------------------------
-- 3. Fotos da batida (o arquivo fica no disco; aqui a prova de integridade)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ohrm_br_punch_photo (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    attendance_record_id BIGINT NOT NULL,
    employee_id INT NOT NULL,
    punch ENUM('IN', 'OUT') NOT NULL,
    file_path VARCHAR(255) NOT NULL COMMENT 'relativo a attendance.br.photo.dir',
    mime_type VARCHAR(50) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    signature CHAR(64) NOT NULL COMMENT 'HMAC-SHA256(registro|batida|sha256) com o segredo da 007',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_br_photo_punch (attendance_record_id, punch),
    KEY idx_br_photo_employee (employee_id),
    CONSTRAINT fk_br_photo_record FOREIGN KEY (attendance_record_id)
        REFERENCES ohrm_attendance_record (id) ON DELETE CASCADE,
    CONSTRAINT fk_br_photo_employee FOREIGN KEY (employee_id)
        REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
  COMMENT = 'Foto tirada na hora da batida';

-- ----------------------------------------------------------------------------
-- 4. Cercas por pessoa (alem das do posto)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ohrm_br_geofence_employee (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    emp_number INT NOT NULL,
    location_id INT NOT NULL,
    origin VARCHAR(20) NOT NULL DEFAULT 'RH' COMMENT 'RH (pela tela) ou SOLIDES (carga)',
    created_by_emp_number INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_br_geofence_employee (emp_number, location_id),
    KEY idx_br_geofence_employee_location (location_id),
    CONSTRAINT fk_br_geofence_employee_emp FOREIGN KEY (emp_number)
        REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE,
    CONSTRAINT fk_br_geofence_employee_location FOREIGN KEY (location_id)
        REFERENCES ohrm_attendance_geofence_location (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
  COMMENT = 'Cerca extra de uma pessoa (quem cobre outro posto)';

-- Quem ligou ou desligou cada cerca extra, e quando (a tabela acima so' tem o
-- que vale hoje).
CREATE TABLE IF NOT EXISTS ohrm_br_geofence_employee_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    emp_number INT NOT NULL,
    location_id INT NOT NULL,
    location_name VARCHAR(255) NULL,
    action ENUM('ADD', 'REMOVE') NOT NULL,
    origin VARCHAR(20) NOT NULL DEFAULT 'RH',
    changed_by_emp_number INT NULL,
    changed_by_user_id INT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_br_geofence_employee_log_emp (emp_number)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
  COMMENT = 'Trilha das cercas por pessoa';

-- ----------------------------------------------------------------------------
-- 5. Trilha: acoes novas. O ENUM e' montado a partir do que ja existe, para
--    nao apagar valor que outra migracao (ex.: 021) tenha acrescentado.
-- ----------------------------------------------------------------------------
SET @enum_atual = (
    SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'ohrm_attendance_audit_log'
       AND COLUMN_NAME = 'action'
);
SET @valores = SUBSTRING(@enum_atual, 6, CHAR_LENGTH(@enum_atual) - 6);
SET @valores = IF(LOCATE('''PENDENCY''', @valores) = 0, CONCAT(@valores, ',''PENDENCY'''), @valores);
SET @valores = IF(LOCATE('''PENDENCY_JUSTIFY''', @valores) = 0, CONCAT(@valores, ',''PENDENCY_JUSTIFY'''), @valores);
SET @valores = IF(LOCATE('''PENDENCY_APPROVE''', @valores) = 0, CONCAT(@valores, ',''PENDENCY_APPROVE'''), @valores);
SET @valores = IF(LOCATE('''PENDENCY_REJECT''', @valores) = 0, CONCAT(@valores, ',''PENDENCY_REJECT'''), @valores);
SET @valores = IF(LOCATE('''PHOTO''', @valores) = 0, CONCAT(@valores, ',''PHOTO'''), @valores);
SET @sql = CONCAT('ALTER TABLE ohrm_attendance_audit_log MODIFY COLUMN `action` ENUM(', @valores, ') NOT NULL');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- 6. Configuracao (so' o que falta: nao sobrescreve o que o RH ja mudou)
-- ----------------------------------------------------------------------------
INSERT INTO hs_hr_config (`name`, `value`)
SELECT t.name, t.value FROM (
    SELECT 'attendance.br.photo.mode' AS name, 'obrigatoria' AS value UNION ALL
    SELECT 'attendance.br.photo.dir', '/var/www/html/data/fotos-ponto' UNION ALL
    SELECT 'attendance.br.photo.max_kb', '400' UNION ALL
    SELECT 'attendance.br.geofence.outside_mode', 'pendencia' UNION ALL
    SELECT 'attendance.br.gps_suspeito.verificar', 'true' UNION ALL
    SELECT 'attendance.br.pendency.late_minutes', '60'
) AS t
WHERE NOT EXISTS (SELECT 1 FROM hs_hr_config c WHERE c.name = t.name);

-- ----------------------------------------------------------------------------
-- 7. Permissoes das APIs
--    Papeis: 1 Admin, 2 ESS (todo funcionario), 3 Supervisor, RH (019).
-- ----------------------------------------------------------------------------
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');

INSERT INTO ohrm_data_group (`name`, `description`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT t.name, t.description, t.r, t.c, t.u, t.d FROM (
    SELECT 'apiv2_attendance_br_punch_pendency' AS name, 'API-v2 Attendance BR - Punch Pendencies' AS description,
           1 AS r, 0 AS c, 1 AS u, 0 AS d UNION ALL
    SELECT 'apiv2_attendance_br_employee_geofence', 'API-v2 Attendance BR - Employee Geofences', 1, 1, 0, 1 UNION ALL
    SELECT 'apiv2_attendance_br_punch_rules', 'API-v2 Attendance BR - Punch Rules', 1, 0, 1, 0
) AS t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group x WHERE x.name = t.name);

INSERT INTO ohrm_api_permission (`module_id`, `data_group_id`, `api_name`)
SELECT @module_attendance, dg.id, t.api FROM (
    SELECT 'apiv2_attendance_br_punch_pendency' AS dg_name, 'OrangeHRM\\Attendance\\Api\\PunchPendencyAPI' AS api UNION ALL
    SELECT 'apiv2_attendance_br_employee_geofence', 'OrangeHRM\\Attendance\\Api\\EmployeeGeofenceAPI' UNION ALL
    SELECT 'apiv2_attendance_br_punch_rules', 'OrangeHRM\\Attendance\\Api\\PunchRulesAPI'
) AS t
JOIN ohrm_data_group dg ON dg.name = t.dg_name
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission x WHERE x.api_name = t.api);

SET @dg_pendency = (SELECT id FROM ohrm_data_group WHERE `name` = 'apiv2_attendance_br_punch_pendency');
SET @dg_emp_geofence = (SELECT id FROM ohrm_data_group WHERE `name` = 'apiv2_attendance_br_employee_geofence');
SET @dg_rules = (SELECT id FROM ohrm_data_group WHERE `name` = 'apiv2_attendance_br_punch_rules');

-- Pendencias: o funcionario le as proprias e justifica (PUT); gestor e RH
-- decidem. Quem enxerga quem e' recortado no codigo (BrAccessScope).
-- Cercas por pessoa: so' Admin e RH.
-- Regras: todos leem (a pagina de ponto precisa saber se a foto e'
-- obrigatoria); so' Admin e RH mudam.
INSERT INTO ohrm_user_role_data_group (`user_role_id`, `data_group_id`, `can_read`, `can_create`, `can_update`, `can_delete`, `self`)
SELECT t.role_id, t.dg, t.r, t.c, t.u, t.d, 0
FROM (
    SELECT 1 AS role_id, @dg_pendency AS dg, 1 AS r, 0 AS c, 1 AS u, 0 AS d UNION ALL
    SELECT 2, @dg_pendency, 1, 0, 1, 0 UNION ALL
    SELECT 3, @dg_pendency, 1, 0, 1, 0 UNION ALL
    SELECT @rh, @dg_pendency, 1, 0, 1, 0 UNION ALL
    SELECT 1, @dg_emp_geofence, 1, 1, 0, 1 UNION ALL
    SELECT @rh, @dg_emp_geofence, 1, 1, 0, 1 UNION ALL
    SELECT 1, @dg_rules, 1, 0, 1, 0 UNION ALL
    SELECT 2, @dg_rules, 1, 0, 0, 0 UNION ALL
    SELECT 3, @dg_rules, 1, 0, 0, 0 UNION ALL
    SELECT @rh, @dg_rules, 1, 0, 1, 0
) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM ohrm_user_role_data_group x
     WHERE x.user_role_id = t.role_id AND x.data_group_id = t.dg
);

-- ----------------------------------------------------------------------------
-- 8. Telas: Pendencias de ponto (Admin, RH, Supervisor) e Cercas por pessoa
--    (Admin, RH), com item no menu do Ponto (parent 56).
-- ----------------------------------------------------------------------------
INSERT INTO ohrm_screen (`name`, `module_id`, `action_url`, `menu_configurator`)
SELECT 'BR Punch Pendencies', @module_attendance, 'brPunchPendencies',
       'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL WHERE NOT EXISTS (
    SELECT 1 FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brPunchPendencies'
);

INSERT INTO ohrm_screen (`name`, `module_id`, `action_url`, `menu_configurator`)
SELECT 'BR Employee Geofences', @module_attendance, 'brEmployeeGeofence',
       'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM DUAL WHERE NOT EXISTS (
    SELECT 1 FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brEmployeeGeofence'
);

SET @screen_pendencies = (SELECT id FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brPunchPendencies');
SET @screen_emp_geofence = (SELECT id FROM ohrm_screen WHERE module_id = @module_attendance AND action_url = 'brEmployeeGeofence');

INSERT INTO ohrm_user_role_screen (`user_role_id`, `screen_id`, `can_read`, `can_create`, `can_update`, `can_delete`)
SELECT t.role_id, t.screen_id, 1, t.c, t.u, t.d
FROM (
    SELECT 1 AS role_id, @screen_pendencies AS screen_id, 0 AS c, 1 AS u, 0 AS d UNION ALL
    SELECT 3, @screen_pendencies, 0, 1, 0 UNION ALL
    SELECT @rh, @screen_pendencies, 0, 1, 0 UNION ALL
    SELECT 1, @screen_emp_geofence, 1, 0, 1 UNION ALL
    SELECT @rh, @screen_emp_geofence, 1, 0, 1
) AS t
WHERE t.role_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = t.role_id AND x.screen_id = t.screen_id
);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'Employee Geofences', @screen_emp_geofence, 56, 3, 650, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_menu_item WHERE screen_id = @screen_emp_geofence);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT 'Punch Pendencies', @screen_pendencies, 56, 3, 850, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ohrm_menu_item WHERE screen_id = @screen_pendencies);

-- Titulos do menu (grupo 1 = general, onde o menu lateral busca)
INSERT INTO ohrm_i18n_lang_string (unit_id, group_id, value, version)
SELECT t.v, 1, t.v, NULL FROM (
    SELECT 'Employee Geofences' AS v UNION ALL SELECT 'Punch Pendencies'
) AS t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_i18n_lang_string x WHERE x.unit_id = t.v AND x.group_id = 1);

SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
INSERT INTO ohrm_i18n_translate (lang_string_id, language_id, value, customized, modified_at)
SELECT ls.id, @lang_pt_br,
       CASE ls.unit_id WHEN 'Employee Geofences' THEN 'Cercas por pessoa' ELSE 'Pendências de ponto' END,
       1, NOW()
FROM ohrm_i18n_lang_string ls
WHERE ls.group_id = 1 AND ls.unit_id IN ('Employee Geofences', 'Punch Pendencies')
  AND NOT EXISTS (SELECT 1 FROM ohrm_i18n_translate t WHERE t.lang_string_id = ls.id AND t.language_id = @lang_pt_br);

UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;

-- ----------------------------------------------------------------------------
-- Conferencia:
--   SHOW COLUMNS FROM ohrm_attendance_record LIKE 'br_pendency_status';
--   SHOW COLUMNS FROM ohrm_attendance_audit_log LIKE 'action';
--   SELECT name, value FROM hs_hr_config WHERE name LIKE 'attendance.br.%';
--   SELECT ap.api_name, r.name, g.can_read, g.can_create, g.can_update, g.can_delete
--     FROM ohrm_api_permission ap
--     JOIN ohrm_user_role_data_group g ON g.data_group_id = ap.data_group_id
--     JOIN ohrm_user_role r ON r.id = g.user_role_id
--    WHERE ap.api_name LIKE '%Punch%' OR ap.api_name LIKE '%EmployeeGeofence%';
-- ----------------------------------------------------------------------------
