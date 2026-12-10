-- ============================================================================
-- OrangeHRM BR - Migracao 021: escalas de trabalho por pessoa e regra de ponto
-- (2026-12-10, Grupo HRR)
-- ============================================================================
--
-- O que hoje vive na Solides Ponto e o Orange nao tinha: o Orange supunha
-- 8h de segunda a sexta para todo mundo, e ohrm_work_shift so' serve as folgas.
-- Tabelas proprias (ohrm_br_*), como o resto das customizacoes:
--
--   ohrm_br_escala          - a escala: nome (o mesmo da Solides), tipo e ciclo
--     tipo CICLO        - 12x36: trabalha ciclo_trabalho dias, folga ciclo_folga
--     tipo SEMANAL      - cada dia da semana com a sua jornada (comercial,
--                         horista, noturna, 5 dias com folgas fixas)
--     tipo NAO_REGISTRA - nao bate ponto
--   ohrm_br_escala_jornada  - os horarios: dia_semana 1=seg..7=dom, 0 = dia
--                             de plantao do ciclo; ate 2 periodos (entrada,
--                             saida); saida menor que a entrada = virou a noite
--   ohrm_br_escala_pessoa   - a escala de cada pessoa A PARTIR DE uma data
--                             (historico: trocar de escala nao reescreve o
--                             passado). data_referencia = a fase do 12x36:
--                             um dia em que a pessoa trabalha.
--   ohrm_br_escala_auditoria - quem trocou escala, mudou escala ou regra
--   ohrm_br_regra_ponto     - a regra vigente (uma linha ativa), com os
--                             valores da "Regra de Ponto - 2023" da Solides
--
-- Tambem: os feriados nacionais de 2026 e 2027 em ohrm_holiday (o calendario
-- do Orange; quem trabalha por dia da semana folga no feriado), as tres telas
-- (Escalas, Regra de ponto, Inconsistencias) no menu Ponto > Frequencia para
-- Admin e RH, e as permissoes das quatro APIs novas para Admin e RH.
--
-- As escalas abaixo sao as 50 vigentes na Solides em 09/12/2026, com os
-- horarios lidos do espelho de ponto (Quadro de Horarios) e do relatorio
-- Escala de Trabalho de dez/2026. Nenhum dado pessoal aqui: quem esta em
-- cada escala entra pela carga (br-customizations/attendance-br/carga/).
--
-- Pode rodar de novo: so' insere o que falta e nao mexe em escala ja'
-- editada na tela. Desfazer: 021_escalas_regra_ponto_desfaz.sql.
-- ----------------------------------------------------------------------------

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ohrm_br_escala (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
  tipo VARCHAR(20) NOT NULL,                 -- CICLO | SEMANAL | NAO_REGISTRA
  categoria VARCHAR(20) NOT NULL,            -- 12X36, COMERCIAL, HORISTA, NOTURNA, CINCO_DIAS, ESTAGIO, SONO, NAO_REGISTRA, OUTRA
  ciclo_trabalho TINYINT UNSIGNED NOT NULL DEFAULT 1,
  ciclo_folga TINYINT UNSIGNED NOT NULL DEFAULT 1,
  trabalha_feriado TINYINT(1) NULL,          -- NULL = padrao do tipo (ciclo trabalha, semanal folga)
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  observacao VARCHAR(500) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_br_escala_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ohrm_br_escala_jornada (
  id INT AUTO_INCREMENT PRIMARY KEY,
  escala_id INT NOT NULL,
  dia_semana TINYINT UNSIGNED NOT NULL,      -- 1=seg .. 7=dom; 0 = dia de trabalho do ciclo
  entrada1 TIME NOT NULL,
  saida1 TIME NOT NULL,
  entrada2 TIME NULL,
  saida2 TIME NULL,
  UNIQUE KEY uq_br_escala_jornada (escala_id, dia_semana),
  CONSTRAINT fk_br_escala_jornada_escala FOREIGN KEY (escala_id)
    REFERENCES ohrm_br_escala (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ohrm_br_escala_pessoa (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_number INT NOT NULL,
  escala_id INT NOT NULL,
  inicio DATE NOT NULL,                      -- vale a partir deste dia ate' a proxima vigencia
  data_referencia DATE NULL,                 -- 12x36: um dia em que a pessoa trabalha (a fase)
  origem VARCHAR(20) NOT NULL DEFAULT 'TELA', -- SOLIDES (carga) | TELA
  observacao VARCHAR(500) NULL,
  criado_por INT NULL,                       -- ohrm_user.id
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_br_escala_pessoa (emp_number, inicio),
  KEY ix_br_escala_pessoa_escala (escala_id),
  CONSTRAINT fk_br_escala_pessoa_emp FOREIGN KEY (emp_number)
    REFERENCES hs_hr_employee (emp_number) ON DELETE CASCADE,
  CONSTRAINT fk_br_escala_pessoa_escala FOREIGN KEY (escala_id)
    REFERENCES ohrm_br_escala (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ohrm_br_regra_ponto (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  vigente_desde DATE NOT NULL,
  tolerancia_min SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  dia_fechamento TINYINT UNSIGNED NOT NULL DEFAULT 19,
  noturna_inicio TIME NOT NULL DEFAULT '22:00:00',
  noturna_fim TIME NOT NULL DEFAULT '05:00:00',
  noturna_ficta TINYINT(1) NOT NULL DEFAULT 1,
  jornada_maxima_min SMALLINT UNSIGNED NOT NULL DEFAULT 720,
  interjornada_min SMALLINT UNSIGNED NOT NULL DEFAULT 660,
  intervalo_minimo_min SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  bh_validade_meses TINYINT UNSIGNED NOT NULL DEFAULT 6,
  he_ativa TINYINT(1) NOT NULL DEFAULT 0,
  he_fase1_pct SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  he_fase2_pct SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  he_excedente_pct SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  alerta_he_dia_min SMALLINT UNSIGNED NOT NULL DEFAULT 120,
  alerta_he_semana_min SMALLINT UNSIGNED NOT NULL DEFAULT 600,
  alerta_saldo_negativo_min SMALLINT UNSIGNED NOT NULL DEFAULT 120,
  atualizado_por INT NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quem mudou o que: escala de uma pessoa, uma escala, a regra.
CREATE TABLE IF NOT EXISTS ohrm_br_escala_auditoria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  alvo VARCHAR(20) NOT NULL,                 -- PESSOA (emp_number) | ESCALA (id) | REGRA (id)
  alvo_id INT NOT NULL,
  acao VARCHAR(30) NOT NULL,
  antes JSON NULL,
  depois JSON NULL,
  user_id INT NULL,
  em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_br_escala_auditoria_alvo (alvo, alvo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 1. A regra da Solides (padrao desde 23/02/2026)
-- ----------------------------------------------------------------------------
INSERT INTO ohrm_br_regra_ponto (nome, ativa, vigente_desde)
SELECT 'Regra de Ponto - 2023', 1, '2026-02-23' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ohrm_br_regra_ponto);

-- ----------------------------------------------------------------------------
-- 2. As 50 escalas vigentes na Solides
-- ----------------------------------------------------------------------------
DROP TEMPORARY TABLE IF EXISTS tmp_br_escala;
CREATE TEMPORARY TABLE tmp_br_escala (
  nome VARCHAR(120) COLLATE utf8mb4_bin PRIMARY KEY, tipo VARCHAR(20), categoria VARCHAR(20), observacao VARCHAR(500)
) DEFAULT CHARSET=utf8mb4;
DROP TEMPORARY TABLE IF EXISTS tmp_br_escala_jornada;
CREATE TEMPORARY TABLE tmp_br_escala_jornada (
  nome VARCHAR(120) COLLATE utf8mb4_bin, dia_semana TINYINT, entrada1 TIME, saida1 TIME, entrada2 TIME, saida2 TIME
) DEFAULT CHARSET=utf8mb4;

INSERT INTO tmp_br_escala (nome, tipo, categoria, observacao) VALUES
  ('ESCALA 12X36 06:00 ÀS 18:00', 'CICLO', '12X36', NULL),
  ('ESCALA 12x36 07:00 ÀS 19:00', 'CICLO', '12X36', NULL),
  ('COMERCIAL 08:00 ÁS 18:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('ESCALA 12X36 05:00 ÀS 17:00', 'CICLO', '12X36', NULL),
  ('ESCALA 12X36 12:00 ÀS 00:00', 'CICLO', '12X36', NULL),
  ('ESCALA 12X36 09:00 ÀS 21:00', 'CICLO', '12X36', NULL),
  ('COMERCIAL 07:00 AS 11:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('ESCALA 12X36 08:00 ÀS 20:00', 'CICLO', '12X36', NULL),
  ('ESCALA 12X36 10:00 ÀS 22:00', 'CICLO', '12X36', NULL),
  ('ESCALA 12X36 11:00 ÀS 23:00', 'CICLO', '12X36', NULL),
  ('Escala Padrão - Não Registra Ponto', 'NAO_REGISTRA', 'NAO_REGISTRA', NULL),
  ('ESCALA 18:00 ÁS 06:00', 'CICLO', '12X36', NULL),
  ('COMERCIAL 06:00 ÁS 16:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('Comercial Padrão', 'SEMANAL', 'COMERCIAL', NULL),
  ('COMERCIAL 07:00 AS 17:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('ESTAGÍARIO', 'SEMANAL', 'ESTAGIO', NULL),
  ('COARACI 5 DIAS 8:48  05:00 ÀS 15:48 (FOLGA DOM E SEG)', 'SEMANAL', 'CINCO_DIAS', 'horario do PDF de dezembro (o espelho de out-nov tinha outro); sabado igual aos outros dias'),
  ('Escala 12x36 19:00 ás 07:00', 'CICLO', '12X36', NULL),
  ('SONO ADM', 'SEMANAL', 'SONO', NULL),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('HORISTA 08:00 ÀS 12:00', 'SEMANAL', 'HORISTA', NULL),
  ('escala 12x36 04:00 as 16:00', 'CICLO', '12X36', NULL),
  ('COMERCIAL 08:00 AS 18:00 PRE', 'SEMANAL', 'COMERCIAL', NULL),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 'SEMANAL', 'COMERCIAL', NULL),
  ('HORISTA 16:00 ÀS 20:00', 'SEMANAL', 'HORISTA', NULL),
  ('COMERCIAL 09:00 ÁS 19:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('SONO rec 1', 'SEMANAL', 'SONO', NULL),
  ('HORISTA 17:00 às 20:00', 'SEMANAL', 'HORISTA', NULL),
  ('Horista 06:00 às 10:00', 'SEMANAL', 'HORISTA', 'sem PDF de dezembro; horarios do espelho 20/09-19/11'),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 'SEMANAL', 'COMERCIAL', NULL),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 'SEMANAL', 'COMERCIAL', NULL),
  ('SONO REC 4', 'SEMANAL', 'SONO', 'sem PDF de dezembro; horarios do espelho 20/09-19/11'),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 'SEMANAL', 'NOTURNA', NULL),
  ('HORISTA 09:00 ÁS 19:00 (FDS)', 'SEMANAL', 'HORISTA', NULL),
  ('COMERCIAL 07:00 AS 16:20', 'SEMANAL', 'COMERCIAL', NULL),
  ('COMERCIAL 11:00 ÁS 21:00', 'SEMANAL', 'COMERCIAL', 'horario do PDF de dezembro (o espelho de out-nov tinha outro); sabado igual aos outros dias'),
  ('HORISTA 17:00 AS 21:00', 'SEMANAL', 'HORISTA', NULL),
  ('ESCALA 12X36 13:00 AS 01:00', 'CICLO', '12X36', NULL),
  ('SONO REC 5', 'SEMANAL', 'SONO', NULL),
  ('COMERCIAL 08:00 AS 17:00', 'SEMANAL', 'COMERCIAL', NULL),
  ('ESCALA COM 08:00 AS 18:18', 'SEMANAL', 'COMERCIAL', NULL),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 'SEMANAL', 'COMERCIAL', NULL),
  ('HORISTA 07:00 AS 12:00', 'SEMANAL', 'HORISTA', NULL),
  ('COMERCIAL 22:00 ÁS 06:20', 'SEMANAL', 'NOTURNA', NULL),
  ('HORISTA 17:00 AS 22:00', 'SEMANAL', 'HORISTA', NULL),
  ('Horista 06:00 ás 11:00', 'SEMANAL', 'HORISTA', NULL),
  ('HORISTA 18:00 ÁS 22:00', 'SEMANAL', 'HORISTA', 'sem PDF de dezembro; horarios do espelho 20/09-19/11'),
  ('SONO rec 2', 'SEMANAL', 'SONO', NULL),
  ('7:20- 12:400 as 21;00', 'SEMANAL', 'COMERCIAL', NULL);

INSERT INTO tmp_br_escala_jornada (nome, dia_semana, entrada1, saida1, entrada2, saida2) VALUES
  ('ESCALA 12X36 06:00 ÀS 18:00', 0, '06:00', '12:00', '13:00', '18:00'),
  ('ESCALA 12x36 07:00 ÀS 19:00', 0, '07:00', '13:00', '14:00', '19:00'),
  ('COMERCIAL 08:00 ÁS 18:00', 1, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00', 2, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00', 3, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00', 4, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00', 5, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00', 6, '08:00', '12:00', NULL, NULL),
  ('ESCALA 12X36 05:00 ÀS 17:00', 0, '05:00', '11:00', '12:00', '17:00'),
  ('ESCALA 12X36 12:00 ÀS 00:00', 0, '12:00', '18:00', '19:00', '00:00'),
  ('ESCALA 12X36 09:00 ÀS 21:00', 0, '09:00', '15:00', '16:00', '21:00'),
  ('COMERCIAL 07:00 AS 11:00', 1, '07:00', '11:00', '12:00', '15:30'),
  ('COMERCIAL 07:00 AS 11:00', 2, '07:00', '11:00', '12:00', '15:30'),
  ('COMERCIAL 07:00 AS 11:00', 3, '07:00', '11:00', '12:00', '15:30'),
  ('COMERCIAL 07:00 AS 11:00', 4, '07:00', '11:00', '12:00', '15:30'),
  ('COMERCIAL 07:00 AS 11:00', 5, '07:00', '11:00', '12:00', '15:30'),
  ('COMERCIAL 07:00 AS 11:00', 6, '07:00', '11:00', NULL, NULL),
  ('ESCALA 12X36 08:00 ÀS 20:00', 0, '08:00', '14:00', '15:00', '20:00'),
  ('ESCALA 12X36 10:00 ÀS 22:00', 0, '10:00', '16:00', '17:00', '22:00'),
  ('ESCALA 12X36 11:00 ÀS 23:00', 0, '11:00', '17:00', '18:00', '23:00'),
  ('ESCALA 18:00 ÁS 06:00', 0, '18:00', '00:00', '01:00', '06:00'),
  ('COMERCIAL 06:00 ÁS 16:00', 1, '06:00', '11:00', '13:00', '16:00'),
  ('COMERCIAL 06:00 ÁS 16:00', 2, '06:00', '11:00', '13:00', '16:00'),
  ('COMERCIAL 06:00 ÁS 16:00', 3, '06:00', '11:00', '13:00', '16:00'),
  ('COMERCIAL 06:00 ÁS 16:00', 4, '06:00', '11:00', '13:00', '16:00'),
  ('COMERCIAL 06:00 ÁS 16:00', 5, '06:00', '11:00', '13:00', '16:00'),
  ('COMERCIAL 06:00 ÁS 16:00', 6, '06:00', '10:00', NULL, NULL),
  ('Comercial Padrão', 1, '08:00', '12:00', '14:00', '18:00'),
  ('Comercial Padrão', 2, '08:00', '12:00', '14:00', '18:00'),
  ('Comercial Padrão', 3, '08:00', '12:00', '14:00', '18:00'),
  ('Comercial Padrão', 4, '08:00', '12:00', '14:00', '18:00'),
  ('Comercial Padrão', 5, '08:00', '12:00', '14:00', '18:00'),
  ('Comercial Padrão', 6, '08:00', '12:00', NULL, NULL),
  ('COMERCIAL 07:00 AS 17:00', 1, '07:00', '11:00', '13:00', '17:00'),
  ('COMERCIAL 07:00 AS 17:00', 2, '07:00', '11:00', '13:00', '17:00'),
  ('COMERCIAL 07:00 AS 17:00', 3, '07:00', '11:00', '13:00', '17:00'),
  ('COMERCIAL 07:00 AS 17:00', 4, '07:00', '11:00', '13:00', '17:00'),
  ('COMERCIAL 07:00 AS 17:00', 5, '07:00', '11:00', '13:00', '17:00'),
  ('COMERCIAL 07:00 AS 17:00', 6, '10:00', '14:00', NULL, NULL),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 1, '08:00', '12:00', '14:00', '18:00'),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 2, '08:00', '12:00', '14:00', '18:00'),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 3, '08:00', '12:00', '14:00', '18:00'),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 4, '08:00', '12:00', '14:00', '18:00'),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 5, '08:00', '12:00', '14:00', '18:00'),
  ('ESCALA COMERCIAL 08:00 ás 18:00', 6, '08:00', '12:00', NULL, NULL),
  ('ESTAGÍARIO', 1, '08:00', '14:00', NULL, NULL),
  ('ESTAGÍARIO', 2, '08:00', '14:00', NULL, NULL),
  ('ESTAGÍARIO', 3, '08:00', '14:00', NULL, NULL),
  ('ESTAGÍARIO', 4, '08:00', '14:00', NULL, NULL),
  ('ESTAGÍARIO', 5, '08:00', '14:00', NULL, NULL),
  ('COARACI 5 DIAS 8:48  05:00 ÀS 15:48 (FOLGA DOM E SEG)', 2, '05:00', '09:00', '11:00', '15:48'),
  ('COARACI 5 DIAS 8:48  05:00 ÀS 15:48 (FOLGA DOM E SEG)', 3, '05:00', '09:00', '11:00', '15:48'),
  ('COARACI 5 DIAS 8:48  05:00 ÀS 15:48 (FOLGA DOM E SEG)', 4, '05:00', '09:00', '11:00', '15:48'),
  ('COARACI 5 DIAS 8:48  05:00 ÀS 15:48 (FOLGA DOM E SEG)', 5, '05:00', '09:00', '11:00', '15:48'),
  ('COARACI 5 DIAS 8:48  05:00 ÀS 15:48 (FOLGA DOM E SEG)', 6, '05:00', '09:00', '11:00', '15:48'),
  ('Escala 12x36 19:00 ás 07:00', 0, '19:00', '00:00', '01:00', '07:00'),
  ('SONO ADM', 1, '07:00', '12:00', '13:30', '17:30'),
  ('SONO ADM', 2, '07:00', '12:00', '13:30', '17:30'),
  ('SONO ADM', 3, '07:00', '12:00', '13:30', '17:30'),
  ('SONO ADM', 4, '07:00', '12:00', '13:30', '17:30'),
  ('SONO ADM', 5, '07:00', '12:00', '13:30', '16:30'),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 1, '07:00', '11:00', '13:00', '17:00'),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 2, '07:00', '11:00', '13:00', '17:00'),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 3, '07:00', '11:00', '13:00', '17:00'),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 4, '07:00', '11:00', '13:00', '17:00'),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 5, '07:00', '11:00', '13:00', '17:00'),
  ('ESCALA COMERCIAL 07:00 ÀS 17:00', 6, '07:00', '11:00', NULL, NULL),
  ('HORISTA 08:00 ÀS 12:00', 1, '08:00', '12:00', NULL, NULL),
  ('HORISTA 08:00 ÀS 12:00', 2, '08:00', '12:00', NULL, NULL),
  ('HORISTA 08:00 ÀS 12:00', 3, '08:00', '12:00', NULL, NULL),
  ('HORISTA 08:00 ÀS 12:00', 4, '08:00', '12:00', NULL, NULL),
  ('HORISTA 08:00 ÀS 12:00', 5, '08:00', '12:00', NULL, NULL),
  ('HORISTA 08:00 ÀS 12:00', 6, '08:00', '12:00', NULL, NULL),
  ('escala 12x36 04:00 as 16:00', 0, '04:00', '10:00', '11:00', '16:00'),
  ('COMERCIAL 08:00 AS 18:00 PRE', 1, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 AS 18:00 PRE', 2, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 AS 18:00 PRE', 3, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 AS 18:00 PRE', 4, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 AS 18:00 PRE', 5, '08:00', '12:00', '14:00', '18:00'),
  ('COMERCIAL 08:00 AS 18:00 PRE', 6, '08:00', '12:00', NULL, NULL),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 1, '08:00', '11:00', '13:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 2, '08:00', '11:00', '13:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 3, '08:00', '11:00', '13:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 4, '08:00', '11:00', '13:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 5, '08:00', '11:00', '13:00', '18:00'),
  ('COMERCIAL 08:00 ÁS 18:00(officeboy)', 6, '08:00', '12:00', NULL, NULL),
  ('HORISTA 16:00 ÀS 20:00', 1, '16:00', '20:00', NULL, NULL),
  ('HORISTA 16:00 ÀS 20:00', 2, '16:00', '20:00', NULL, NULL),
  ('HORISTA 16:00 ÀS 20:00', 3, '16:00', '20:00', NULL, NULL),
  ('HORISTA 16:00 ÀS 20:00', 4, '16:00', '20:00', NULL, NULL),
  ('HORISTA 16:00 ÀS 20:00', 5, '16:00', '20:00', NULL, NULL),
  ('HORISTA 16:00 ÀS 20:00', 6, '16:00', '20:00', NULL, NULL),
  ('COMERCIAL 09:00 ÁS 19:00', 1, '09:00', '14:00', '16:00', '19:00'),
  ('COMERCIAL 09:00 ÁS 19:00', 2, '09:00', '14:00', '16:00', '19:00'),
  ('COMERCIAL 09:00 ÁS 19:00', 3, '09:00', '14:00', '16:00', '19:00'),
  ('COMERCIAL 09:00 ÁS 19:00', 4, '09:00', '14:00', '16:00', '19:00'),
  ('COMERCIAL 09:00 ÁS 19:00', 5, '09:00', '14:00', '16:00', '19:00'),
  ('COMERCIAL 09:00 ÁS 19:00', 6, '09:00', '13:00', NULL, NULL),
  ('SONO rec 1', 1, '07:00', '12:30', '14:00', '17:30'),
  ('SONO rec 1', 2, '07:00', '12:30', '14:00', '17:30'),
  ('SONO rec 1', 3, '07:00', '12:30', '14:00', '17:30'),
  ('SONO rec 1', 4, '07:00', '12:30', '14:00', '17:30'),
  ('SONO rec 1', 5, '07:00', '12:30', '14:00', '16:30'),
  ('HORISTA 17:00 às 20:00', 1, '17:00', '20:00', NULL, NULL),
  ('HORISTA 17:00 às 20:00', 2, '17:00', '20:00', NULL, NULL),
  ('HORISTA 17:00 às 20:00', 3, '17:00', '20:00', NULL, NULL),
  ('HORISTA 17:00 às 20:00', 4, '17:00', '20:00', NULL, NULL),
  ('HORISTA 17:00 às 20:00', 5, '17:00', '20:00', NULL, NULL),
  ('HORISTA 17:00 às 20:00', 6, '17:00', '20:00', NULL, NULL),
  ('Horista 06:00 às 10:00', 1, '06:00', '10:00', NULL, NULL),
  ('Horista 06:00 às 10:00', 2, '06:00', '10:00', NULL, NULL),
  ('Horista 06:00 às 10:00', 3, '06:00', '10:00', NULL, NULL),
  ('Horista 06:00 às 10:00', 4, '06:00', '10:00', NULL, NULL),
  ('Horista 06:00 às 10:00', 5, '06:00', '10:00', NULL, NULL),
  ('Horista 06:00 às 10:00', 6, '06:00', '10:00', NULL, NULL),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 1, '10:40', '14:00', '16:00', '20:00'),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 2, '10:40', '14:00', '16:00', '20:00'),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 3, '10:40', '14:00', '16:00', '20:00'),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 4, '10:40', '14:00', '16:00', '20:00'),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 5, '10:40', '14:00', '16:00', '20:00'),
  ('COMERCIAL 10:50 ÁS 20:00 (07:20)', 6, '10:40', '14:00', '16:00', '20:00'),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 1, '05:00', '08:30', '10:30', '14:20'),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 2, '05:00', '08:30', '10:30', '14:20'),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 3, '05:00', '08:30', '10:30', '14:20'),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 4, '05:00', '08:30', '10:30', '14:20'),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 5, '05:00', '08:30', '10:30', '14:20'),
  ('COMERCIAL 05:00 ÁS 14:20 (07:20)', 6, '05:00', '08:30', '10:30', '14:20'),
  ('SONO REC 4', 1, '07:00', '13:00', '14:30', '17:30'),
  ('SONO REC 4', 2, '07:00', '13:00', '14:30', '16:30'),
  ('SONO REC 4', 3, '07:00', '13:00', '14:30', '17:30'),
  ('SONO REC 4', 4, '07:00', '13:00', '14:30', '17:30'),
  ('SONO REC 4', 5, '07:00', '13:00', '14:30', '17:30'),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 1, '23:50', '05:50', NULL, NULL),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 2, '23:50', '05:50', NULL, NULL),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 3, '23:50', '05:50', NULL, NULL),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 4, '23:50', '05:50', NULL, NULL),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 5, '23:50', '05:50', NULL, NULL),
  ('ESCALA COMERCIAL (NOTURNO) 23:50 ÁS 05:50', 6, '23:50', '05:50', NULL, NULL),
  ('HORISTA 09:00 ÁS 19:00 (FDS)', 7, '09:00', '13:00', '15:00', '19:00'),
  ('HORISTA 09:00 ÁS 19:00 (FDS)', 6, '13:00', '19:00', NULL, NULL),
  ('COMERCIAL 07:00 AS 16:20', 1, '07:00', '11:00', '13:00', '16:20'),
  ('COMERCIAL 07:00 AS 16:20', 2, '07:00', '11:00', '13:00', '16:20'),
  ('COMERCIAL 07:00 AS 16:20', 3, '07:00', '11:00', '13:00', '16:20'),
  ('COMERCIAL 07:00 AS 16:20', 4, '07:00', '11:00', '13:00', '16:20'),
  ('COMERCIAL 07:00 AS 16:20', 5, '07:00', '11:00', '13:00', '16:20'),
  ('COMERCIAL 07:00 AS 16:20', 6, '07:00', '11:00', '13:00', '16:20'),
  ('COMERCIAL 11:00 ÁS 21:00', 1, '11:00', '15:00', '17:00', '21:00'),
  ('COMERCIAL 11:00 ÁS 21:00', 2, '11:00', '15:00', '17:00', '21:00'),
  ('COMERCIAL 11:00 ÁS 21:00', 3, '11:00', '15:00', '17:00', '21:00'),
  ('COMERCIAL 11:00 ÁS 21:00', 4, '11:00', '15:00', '17:00', '21:00'),
  ('COMERCIAL 11:00 ÁS 21:00', 5, '11:00', '15:00', '17:00', '21:00'),
  ('COMERCIAL 11:00 ÁS 21:00', 6, '11:00', '15:00', '17:00', '21:00'),
  ('HORISTA 17:00 AS 21:00', 1, '17:00', '21:00', NULL, NULL),
  ('HORISTA 17:00 AS 21:00', 2, '17:00', '21:00', NULL, NULL),
  ('HORISTA 17:00 AS 21:00', 3, '17:00', '21:00', NULL, NULL),
  ('HORISTA 17:00 AS 21:00', 4, '17:00', '21:00', NULL, NULL),
  ('HORISTA 17:00 AS 21:00', 5, '17:00', '21:00', NULL, NULL),
  ('HORISTA 17:00 AS 21:00', 6, '17:00', '21:00', NULL, NULL),
  ('ESCALA 12X36 13:00 AS 01:00', 0, '13:00', '17:00', '18:00', '01:00'),
  ('SONO REC 5', 1, '07:00', '11:00', '12:30', '17:30'),
  ('SONO REC 5', 2, '07:00', '11:00', '12:30', '16:30'),
  ('SONO REC 5', 3, '07:00', '11:00', '12:30', '17:30'),
  ('SONO REC 5', 4, '07:00', '11:00', '12:30', '17:30'),
  ('SONO REC 5', 5, '07:00', '11:00', '12:30', '17:30'),
  ('COMERCIAL 08:00 AS 17:00', 1, '08:00', '12:00', '13:00', '17:00'),
  ('COMERCIAL 08:00 AS 17:00', 2, '08:00', '12:00', '13:00', '17:00'),
  ('COMERCIAL 08:00 AS 17:00', 3, '08:00', '12:00', '13:00', '17:00'),
  ('COMERCIAL 08:00 AS 17:00', 4, '08:00', '12:00', '13:00', '17:00'),
  ('COMERCIAL 08:00 AS 17:00', 5, '08:00', '12:00', '13:00', '17:00'),
  ('COMERCIAL 08:00 AS 17:00', 6, '08:00', '12:00', NULL, NULL),
  ('ESCALA COM 08:00 AS 18:18', 1, '08:00', '12:00', '13:30', '18:18'),
  ('ESCALA COM 08:00 AS 18:18', 2, '08:00', '12:00', '13:30', '18:18'),
  ('ESCALA COM 08:00 AS 18:18', 3, '08:00', '12:00', '13:30', '18:18'),
  ('ESCALA COM 08:00 AS 18:18', 4, '08:00', '12:00', '13:30', '18:18'),
  ('ESCALA COM 08:00 AS 18:18', 5, '08:00', '12:00', '13:30', '18:18'),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 1, '07:30', '11:00', '12:00', '15:50'),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 2, '07:30', '11:00', '12:00', '15:50'),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 3, '07:30', '11:00', '12:00', '15:50'),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 4, '07:30', '11:00', '12:00', '15:50'),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 5, '07:30', '11:00', '12:00', '15:50'),
  ('COMERCIAL 7:20 - 07:30 ÁS 15:50', 6, '07:30', '11:00', '12:00', '15:50'),
  ('HORISTA 07:00 AS 12:00', 1, '07:00', '12:00', NULL, NULL),
  ('HORISTA 07:00 AS 12:00', 2, '07:00', '12:00', NULL, NULL),
  ('HORISTA 07:00 AS 12:00', 3, '07:00', '12:00', NULL, NULL),
  ('HORISTA 07:00 AS 12:00', 4, '07:00', '12:00', NULL, NULL),
  ('HORISTA 07:00 AS 12:00', 5, '07:00', '12:00', NULL, NULL),
  ('HORISTA 07:00 AS 12:00', 6, '07:00', '12:00', NULL, NULL),
  ('COMERCIAL 22:00 ÁS 06:20', 1, '22:00', '02:00', '03:00', '06:20'),
  ('COMERCIAL 22:00 ÁS 06:20', 2, '22:00', '02:00', '03:00', '06:20'),
  ('COMERCIAL 22:00 ÁS 06:20', 3, '22:00', '02:00', '03:00', '06:20'),
  ('COMERCIAL 22:00 ÁS 06:20', 4, '22:00', '02:00', '03:00', '06:20'),
  ('COMERCIAL 22:00 ÁS 06:20', 5, '22:00', '02:00', '03:00', '06:20'),
  ('COMERCIAL 22:00 ÁS 06:20', 6, '22:00', '02:00', '03:00', '06:20'),
  ('HORISTA 17:00 AS 22:00', 1, '17:00', '22:00', NULL, NULL),
  ('HORISTA 17:00 AS 22:00', 2, '17:00', '22:00', NULL, NULL),
  ('HORISTA 17:00 AS 22:00', 3, '17:00', '22:00', NULL, NULL),
  ('HORISTA 17:00 AS 22:00', 4, '17:00', '22:00', NULL, NULL),
  ('HORISTA 17:00 AS 22:00', 5, '17:00', '22:00', NULL, NULL),
  ('HORISTA 17:00 AS 22:00', 6, '17:00', '22:00', NULL, NULL),
  ('Horista 06:00 ás 11:00', 1, '06:00', '11:00', NULL, NULL),
  ('Horista 06:00 ás 11:00', 2, '06:00', '11:00', NULL, NULL),
  ('Horista 06:00 ás 11:00', 3, '06:00', '11:00', NULL, NULL),
  ('Horista 06:00 ás 11:00', 4, '06:00', '11:00', NULL, NULL),
  ('Horista 06:00 ás 11:00', 5, '06:00', '11:00', NULL, NULL),
  ('Horista 06:00 ás 11:00', 6, '06:00', '11:00', NULL, NULL),
  ('HORISTA 18:00 ÁS 22:00', 1, '18:00', '22:00', NULL, NULL),
  ('HORISTA 18:00 ÁS 22:00', 2, '18:00', '22:00', NULL, NULL),
  ('HORISTA 18:00 ÁS 22:00', 3, '18:00', '22:00', NULL, NULL),
  ('HORISTA 18:00 ÁS 22:00', 4, '18:00', '22:00', NULL, NULL),
  ('HORISTA 18:00 ÁS 22:00', 5, '18:00', '22:00', NULL, NULL),
  ('HORISTA 18:00 ÁS 22:00', 6, '18:00', '22:00', NULL, NULL),
  ('SONO rec 2', 1, '07:00', '11:00', '12:30', '17:30'),
  ('SONO rec 2', 2, '07:00', '11:00', '12:30', '17:30'),
  ('SONO rec 2', 3, '07:00', '11:00', '12:30', '16:30'),
  ('SONO rec 2', 4, '07:00', '11:00', '12:30', '17:30'),
  ('SONO rec 2', 5, '07:00', '11:00', '12:30', '17:30'),
  ('7:20- 12:400 as 21;00', 1, '12:40', '16:00', '17:00', '21:00'),
  ('7:20- 12:400 as 21;00', 2, '12:40', '16:00', '17:00', '21:00'),
  ('7:20- 12:400 as 21;00', 3, '12:40', '16:00', '17:00', '21:00'),
  ('7:20- 12:400 as 21;00', 4, '12:40', '16:00', '17:00', '21:00'),
  ('7:20- 12:400 as 21;00', 5, '12:40', '16:00', '17:00', '21:00'),
  ('7:20- 12:400 as 21;00', 6, '12:40', '16:00', '17:00', '21:00');
-- Escala nova entra com as jornadas; escala que ja existe (talvez editada na
-- tela) fica como esta.
DROP TEMPORARY TABLE IF EXISTS tmp_br_escala_nova;
CREATE TEMPORARY TABLE tmp_br_escala_nova (nome VARCHAR(120) COLLATE utf8mb4_bin PRIMARY KEY) DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_br_escala_nova (nome)
SELECT t.nome FROM tmp_br_escala t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_br_escala e WHERE e.nome = t.nome);

INSERT INTO ohrm_br_escala (nome, tipo, categoria, observacao)
SELECT t.nome, t.tipo, t.categoria, t.observacao
FROM tmp_br_escala t JOIN tmp_br_escala_nova n ON n.nome = t.nome;

INSERT INTO ohrm_br_escala_jornada (escala_id, dia_semana, entrada1, saida1, entrada2, saida2)
SELECT e.id, j.dia_semana, j.entrada1, j.saida1, j.entrada2, j.saida2
FROM tmp_br_escala_jornada j
JOIN tmp_br_escala_nova n ON n.nome = j.nome
JOIN ohrm_br_escala e ON e.nome = j.nome;

DROP TEMPORARY TABLE IF EXISTS tmp_br_escala_nova;
DROP TEMPORARY TABLE IF EXISTS tmp_br_escala_jornada;
DROP TEMPORARY TABLE IF EXISTS tmp_br_escala;

-- ----------------------------------------------------------------------------
-- 3. Feriados nacionais 2026 e 2027 (os do "CALENDARIO PADRAO 2026" da Solides;
--    estaduais e municipais - 2 de Julho, Sao Joao, padroeiros - o RH lanca
--    em Folgas > Configurar > Feriados). Dia inteiro, sem repeticao automatica.
-- ----------------------------------------------------------------------------
INSERT INTO ohrm_holiday (description, date, recurring, length, operational_country_id)
SELECT f.descricao, f.dia, 0, 0, NULL FROM (
  SELECT 'Ano Novo' AS descricao, DATE('2026-01-01') AS dia UNION ALL
  SELECT 'Paixão de Cristo', '2026-04-03' UNION ALL
  SELECT 'Páscoa', '2026-04-05' UNION ALL
  SELECT 'Tiradentes', '2026-04-21' UNION ALL
  SELECT 'Dia do Trabalhador', '2026-05-01' UNION ALL
  SELECT 'Corpus Christi', '2026-06-04' UNION ALL
  SELECT 'Dia da Independência', '2026-09-07' UNION ALL
  SELECT 'Nossa Senhora Aparecida', '2026-10-12' UNION ALL
  SELECT 'Finados', '2026-11-02' UNION ALL
  SELECT 'Proclamação da República', '2026-11-15' UNION ALL
  SELECT 'Dia da Consciência Negra', '2026-11-20' UNION ALL
  SELECT 'Natal', '2026-12-25' UNION ALL
  SELECT 'Ano Novo', '2027-01-01' UNION ALL
  SELECT 'Paixão de Cristo', '2027-03-26' UNION ALL
  SELECT 'Páscoa', '2027-03-28' UNION ALL
  SELECT 'Tiradentes', '2027-04-21' UNION ALL
  SELECT 'Dia do Trabalhador', '2027-05-01' UNION ALL
  SELECT 'Corpus Christi', '2027-05-27' UNION ALL
  SELECT 'Dia da Independência', '2027-09-07' UNION ALL
  SELECT 'Nossa Senhora Aparecida', '2027-10-12' UNION ALL
  SELECT 'Finados', '2027-11-02' UNION ALL
  SELECT 'Proclamação da República', '2027-11-15' UNION ALL
  SELECT 'Dia da Consciência Negra', '2027-11-20' UNION ALL
  SELECT 'Natal', '2027-12-25'
) AS f
WHERE NOT EXISTS (SELECT 1 FROM ohrm_holiday h WHERE h.date = f.dia);

-- ----------------------------------------------------------------------------
-- 4. Telas e menu (Ponto > Frequencia), para Admin e RH
-- ----------------------------------------------------------------------------
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
SET @admin = (SELECT id FROM ohrm_user_role WHERE `name` = 'Admin');
SET @rh = (SELECT id FROM ohrm_user_role WHERE `name` = 'RH');
SET @menu_frequencia = (
  SELECT m.id FROM ohrm_menu_item m JOIN ohrm_screen s ON s.id = m.screen_id
  WHERE s.action_url = 'brWorkTimeReport' LIMIT 1
);
SET @menu_frequencia = (SELECT parent_id FROM ohrm_menu_item WHERE id = @menu_frequencia);

INSERT INTO ohrm_screen (`name`, module_id, action_url, menu_configurator)
SELECT t.nome, @module_attendance, t.url, 'OrangeHRM\\Attendance\\Menu\\AttendanceMenuConfigurator'
FROM (
  SELECT 'BR Escalas' AS nome, 'brEscalas' AS url UNION ALL
  SELECT 'BR Regra de Ponto', 'brRegraPonto' UNION ALL
  SELECT 'BR Inconsistencias', 'brInconsistencias'
) AS t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_screen s WHERE s.module_id = @module_attendance AND s.action_url = t.url);

INSERT INTO ohrm_user_role_screen (user_role_id, screen_id, can_read, can_create, can_update, can_delete)
SELECT r.id, s.id, 1, 1, 1, 0
FROM ohrm_screen s
JOIN ohrm_user_role r ON r.id IN (@admin, @rh)
WHERE s.module_id = @module_attendance
  AND s.action_url IN ('brEscalas', 'brRegraPonto', 'brInconsistencias')
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_screen x WHERE x.user_role_id = r.id AND x.screen_id = s.id);

INSERT INTO ohrm_menu_item (menu_title, screen_id, parent_id, level, order_hint, status)
SELECT t.titulo, s.id, @menu_frequencia, 3, t.ordem, 1
FROM (
  SELECT 'Escalas' AS titulo, 'brEscalas' AS url, 1000 AS ordem UNION ALL
  SELECT 'Inconsistências', 'brInconsistencias', 1100 UNION ALL
  SELECT 'Regra de ponto', 'brRegraPonto', 1200
) AS t
JOIN ohrm_screen s ON s.module_id = @module_attendance AND s.action_url = t.url
WHERE @menu_frequencia IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM ohrm_menu_item m WHERE m.screen_id = s.id);

-- ----------------------------------------------------------------------------
-- 5. APIs: grupos de dados e quem pode o que (Admin e RH; mais ninguem)
-- ----------------------------------------------------------------------------
INSERT INTO ohrm_data_group (`name`, `description`, can_read, can_create, can_update, can_delete)
SELECT t.nome, t.descr, 1, t.c, t.u, t.d FROM (
  SELECT 'apiv2_attendance_br_escala' AS nome, 'API-v2 Attendance BR - Escalas' AS descr, 1 AS c, 1 AS u, 0 AS d UNION ALL
  SELECT 'apiv2_attendance_br_escala_pessoa', 'API-v2 Attendance BR - Escala da pessoa', 1, 0, 1 UNION ALL
  SELECT 'apiv2_attendance_br_regra_ponto', 'API-v2 Attendance BR - Regra de ponto', 0, 1, 0 UNION ALL
  SELECT 'apiv2_attendance_br_inconsistencia', 'API-v2 Attendance BR - Inconsistencias', 0, 0, 0
) AS t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_data_group g WHERE g.`name` = t.nome);

INSERT INTO ohrm_api_permission (module_id, data_group_id, api_name)
SELECT @module_attendance, g.id, t.api FROM (
  SELECT 'apiv2_attendance_br_escala' AS grupo, 'OrangeHRM\\Attendance\\Api\\EscalaAPI' AS api UNION ALL
  SELECT 'apiv2_attendance_br_escala_pessoa', 'OrangeHRM\\Attendance\\Api\\EscalaPessoaAPI' UNION ALL
  SELECT 'apiv2_attendance_br_regra_ponto', 'OrangeHRM\\Attendance\\Api\\RegraPontoAPI' UNION ALL
  SELECT 'apiv2_attendance_br_inconsistencia', 'OrangeHRM\\Attendance\\Api\\InconsistenciaAPI'
) AS t
JOIN ohrm_data_group g ON g.`name` = t.grupo
WHERE NOT EXISTS (SELECT 1 FROM ohrm_api_permission p WHERE p.api_name = t.api);

INSERT INTO ohrm_user_role_data_group (user_role_id, data_group_id, can_read, can_create, can_update, can_delete, self)
SELECT r.id, g.id, g.can_read, g.can_create, g.can_update, g.can_delete, 0
FROM ohrm_data_group g
JOIN ohrm_user_role r ON r.id IN (@admin, @rh)
WHERE g.`name` IN ('apiv2_attendance_br_escala', 'apiv2_attendance_br_escala_pessoa',
                   'apiv2_attendance_br_regra_ponto', 'apiv2_attendance_br_inconsistencia')
  AND NOT EXISTS (SELECT 1 FROM ohrm_user_role_data_group x WHERE x.user_role_id = r.id AND x.data_group_id = g.id);

-- ----------------------------------------------------------------------------
-- Conferencia:
--   SELECT tipo, categoria, COUNT(*) FROM ohrm_br_escala GROUP BY tipo, categoria;
--   SELECT * FROM ohrm_br_regra_ponto;
--   SELECT s.action_url, r.name FROM ohrm_user_role_screen x
--     JOIN ohrm_screen s ON s.id = x.screen_id JOIN ohrm_user_role r ON r.id = x.user_role_id
--    WHERE s.action_url IN ('brEscalas','brRegraPonto','brInconsistencias');
-- Depois de aplicar: limpar src/cache/orangehrm (menu e permissoes ficam em cache).
-- ----------------------------------------------------------------------------
