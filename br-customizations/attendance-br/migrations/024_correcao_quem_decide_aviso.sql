-- ============================================================================
-- OrangeHRM BR - Migracao 024: quem decide, limite do pedido e aviso
-- (2026-12-10, Seu Posto) -- ajuste da 023 pedido pelo Leandro
-- ============================================================================
--
-- 1. Quem decide pedido de correcao E pendencia fora da cerca: RH e Admin.
--    Gestor (Supervisor) ve a fila da equipe mas nao decide (o codigo
--    recusa; aqui so' tira o "atualizar" da tela e da API para ficar coerente).
--    "Em servico" continua sendo justificativa que so' quem decide marca --
--    agora o RH/Admin, nao mais o gestor.
-- 2. Limite de dias para tras do pedido de correcao vira configuracao:
--    attendance.br.correction.max_days (padrao 60; 0 = sem limite), na tela
--    Ponto > Cercas por pessoa > Regras da batida.
-- 3. Aviso na caixa de entrada: comunicado ganha br_link (botao "Abrir" no
--    celular). Pedido novo avisa RH e Admin; decisao avisa o funcionario.
-- 4. Textos que diziam "gestor" passam a dizer "RH".
--
-- Idempotente. Desfazer: 024_correcao_quem_decide_aviso_desfaz.sql.
-- ----------------------------------------------------------------------------

-- 1. Supervisor nao decide pendencia
SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
UPDATE ohrm_user_role_screen rs
  JOIN ohrm_screen s ON s.id = rs.screen_id
   SET rs.can_update = 0
 WHERE s.module_id = @module_attendance AND s.action_url = 'brPunchPendencies' AND rs.user_role_id = 3;

UPDATE ohrm_user_role_data_group g
  JOIN ohrm_data_group d ON d.id = g.data_group_id
   SET g.can_update = 0
 WHERE d.name = 'apiv2_attendance_br_punch_pendency' AND g.user_role_id = 3;

-- 2. Limite do pedido de correcao
INSERT INTO hs_hr_config (name, value)
SELECT 'attendance.br.correction.max_days', '60' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM hs_hr_config WHERE name = 'attendance.br.correction.max_days');

-- 3. Link do aviso
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_br_announcement'
               AND COLUMN_NAME = 'br_link');
SET @sql = IF(@col = 0,
    'ALTER TABLE ohrm_br_announcement ADD COLUMN br_link varchar(255) NULL AFTER form_id',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Textos (so' troca o que ainda tem o valor antigo exato)
SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
UPDATE ohrm_i18n_translate t
  JOIN ohrm_i18n_lang_string ls ON ls.id = t.lang_string_id
   SET t.value = CASE ls.unit_id
        WHEN 'fotocerca_pending_hint' THEN 'O RH vai aprovar. Até lá essas horas não contam.'
        WHEN 'fotocerca_photo_optional_hint' THEN 'A foto é opcional, mas ajuda o RH a aprovar.'
        WHEN 'fotocerca_just_em_servico' THEN 'Em serviço (só o RH marca)'
        WHEN 'fotocerca_rules_hint' THEN 'Vale a partir da próxima batida.'
       END,
       t.modified_at = NOW()
 WHERE t.language_id = @lang_pt_br
   AND ((ls.unit_id = 'fotocerca_pending_hint' AND t.value = 'O gestor ou o RH vai aprovar. Até lá essas horas não contam.')
     OR (ls.unit_id = 'fotocerca_photo_optional_hint' AND t.value = 'A foto é opcional, mas ajuda o gestor a aprovar.')
     OR (ls.unit_id = 'fotocerca_just_em_servico' AND t.value = 'Em serviço (só gestor)')
     OR (ls.unit_id = 'fotocerca_rules_hint' AND t.value = 'Vale a partir da próxima batida. Batida feita pelo gestor em nome de alguém nunca pede foto.'));

UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;

-- ----------------------------------------------------------------------------
-- Conferencia:
--   SELECT name, value FROM hs_hr_config WHERE name = 'attendance.br.correction.max_days';
--   SHOW COLUMNS FROM ohrm_br_announcement LIKE 'br_link';
--   SELECT id, title, employee_id, br_link, published_at FROM ohrm_br_announcement
--    WHERE br_link IS NOT NULL ORDER BY id DESC;
-- ----------------------------------------------------------------------------
