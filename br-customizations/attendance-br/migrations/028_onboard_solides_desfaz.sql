-- OrangeHRM BR - Desfaz a 028: tira o registro do aceite do termo (voltar o codigo antes).
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_br_onboarding' AND COLUMN_NAME = 'privacy_accepted_at');
SET @sql = IF(@col = 1, 'ALTER TABLE ohrm_br_onboarding DROP COLUMN privacy_accepted_at, DROP COLUMN privacy_sha256', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
DELETE FROM hs_hr_config WHERE name = 'attendance.br.onboarding.privacy';
