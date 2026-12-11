-- ============================================================================
-- OrangeHRM BR - Desfaz a migracao 024
-- ============================================================================
-- Devolve ao Supervisor o "atualizar" da tela e da API de pendencias e os
-- textos com "gestor". Voltar o codigo antes (quem decide e' o codigo).
-- A coluna br_link e a configuracao ficam (avisos ja' enviados usam o link).
-- ----------------------------------------------------------------------------

SET @module_attendance = (SELECT id FROM ohrm_module WHERE `name` = 'attendance');
UPDATE ohrm_user_role_screen rs
  JOIN ohrm_screen s ON s.id = rs.screen_id
   SET rs.can_update = 1
 WHERE s.module_id = @module_attendance AND s.action_url = 'brPunchPendencies' AND rs.user_role_id = 3;

UPDATE ohrm_user_role_data_group g
  JOIN ohrm_data_group d ON d.id = g.data_group_id
   SET g.can_update = 1
 WHERE d.name = 'apiv2_attendance_br_punch_pendency' AND g.user_role_id = 3;

SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);
UPDATE ohrm_i18n_translate t
  JOIN ohrm_i18n_lang_string ls ON ls.id = t.lang_string_id
   SET t.value = CASE ls.unit_id
        WHEN 'fotocerca_pending_hint' THEN 'O gestor ou o RH vai aprovar. Até lá essas horas não contam.'
        WHEN 'fotocerca_photo_optional_hint' THEN 'A foto é opcional, mas ajuda o gestor a aprovar.'
        WHEN 'fotocerca_just_em_servico' THEN 'Em serviço (só gestor)'
        WHEN 'fotocerca_rules_hint' THEN 'Vale a partir da próxima batida. Batida feita pelo gestor em nome de alguém nunca pede foto.'
       END,
       t.modified_at = NOW()
 WHERE t.language_id = @lang_pt_br
   AND ls.unit_id IN ('fotocerca_pending_hint', 'fotocerca_photo_optional_hint',
                      'fotocerca_just_em_servico', 'fotocerca_rules_hint');

UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;
