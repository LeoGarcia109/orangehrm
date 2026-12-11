-- ============================================================================
-- OrangeHRM BR - Migracao 028: admissao com o Onboard da Solides
-- (2026-12-10, Seu Posto)
-- ============================================================================
-- Textos, documentos e formulario do Onboard da Solides
-- (docs/rh/onboard-solides.md no ERP) ficam no codigo como padrao e o RH
-- edita na tela Admissoes. Aqui so' o aceite do termo de privacidade: quando
-- e o hash do texto que a pessoa leu.
-- Idempotente. Desfazer: 028_onboard_solides_desfaz.sql.
-- ----------------------------------------------------------------------------
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_br_onboarding' AND COLUMN_NAME = 'privacy_accepted_at');
SET @sql = IF(@col = 0,
    'ALTER TABLE ohrm_br_onboarding ADD COLUMN privacy_accepted_at DATETIME NULL COMMENT ''UTC'' AFTER submitted_at, ADD COLUMN privacy_sha256 CHAR(64) NULL AFTER privacy_accepted_at',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- Conferencia: SELECT emp_number, status, privacy_accepted_at, privacy_sha256 FROM ohrm_br_onboarding;
