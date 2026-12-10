-- ============================================================================
-- OrangeHRM BR - Strings da foto na batida, cerca por pessoa e pendencias
-- Migracao i18n 022 (acompanha attendance-br/migrations/022_foto_cerca_pendencia.sql)
-- ============================================================================
-- Uso: mysql ... orangehrm < 022_foto_cerca_i18n.sql
-- Idempotente: insere o que falta e reescreve o pt_BR das chaves fotocerca_*.
-- Gerado por um dicionario (chave, ingles, portugues); mudar as duas colunas juntas.
-- Depois: limpar src/cache/orangehrm/* e devolver ao www-data.
-- ============================================================================

SET NAMES utf8mb4;

INSERT INTO ohrm_i18n_lang_string (unit_id, group_id, value, version)
SELECT t.unit_id, 17, t.value, NULL FROM (
  SELECT 'fotocerca_accuracy' AS unit_id, 'GPS accuracy {meters} m' AS value UNION ALL
  SELECT 'fotocerca_approve', 'Approve' UNION ALL
  SELECT 'fotocerca_reject', 'Reject' UNION ALL
  SELECT 'fotocerca_distance', '{meters} m from {fence}' UNION ALL
  SELECT 'fotocerca_evidence', 'Photo / approval' UNION ALL
  SELECT 'fotocerca_fence', 'Fence' UNION ALL
  SELECT 'fotocerca_home_unit', 'Station' UNION ALL
  SELECT 'fotocerca_justification', 'Justification' UNION ALL
  SELECT 'fotocerca_late_minutes', 'synced {minutes} min late' UNION ALL
  SELECT 'fotocerca_no_photo', 'No photo' UNION ALL
  SELECT 'fotocerca_note_optional', 'Note (optional)' UNION ALL
  SELECT 'fotocerca_note_required', 'Note (required)' UNION ALL
  SELECT 'fotocerca_origin', 'Source' UNION ALL
  SELECT 'fotocerca_origin_rh', 'HR' UNION ALL
  SELECT 'fotocerca_origin_solides', 'Sólides import' UNION ALL
  SELECT 'fotocerca_other', 'Other' UNION ALL
  SELECT 'fotocerca_remove', 'Remove' UNION ALL
  SELECT 'fotocerca_pending_hint', 'Your manager or HR will approve it. Until then these hours do not count.' UNION ALL
  SELECT 'fotocerca_pending_in', 'Clock-in waiting for approval' UNION ALL
  SELECT 'fotocerca_pending_out', 'Clock-out waiting for approval' UNION ALL
  SELECT 'fotocerca_pending_title', 'Sent for approval' UNION ALL
  SELECT 'fotocerca_people_empty', 'Nobody has extra fences.' UNION ALL
  SELECT 'fotocerca_people_intro', 'Extra places where a person may clock in, besides their own station (e.g. who covers another station). The station fence keeps working.' UNION ALL
  SELECT 'fotocerca_people_title', 'Fences per person' UNION ALL
  SELECT 'fotocerca_photo_alt', 'Photo taken at clock-in/out' UNION ALL
  SELECT 'fotocerca_photo_blocked', 'The browser blocked the camera. Use the button to open the phone camera.' UNION ALL
  SELECT 'fotocerca_photo_failed', 'Could not take the photo. Try again.' UNION ALL
  SELECT 'fotocerca_photo_open_camera', 'Open camera' UNION ALL
  SELECT 'fotocerca_photo_opening', 'Opening camera…' UNION ALL
  SELECT 'fotocerca_photo_optional_hint', 'The photo is optional, but helps your manager approve.' UNION ALL
  SELECT 'fotocerca_photo_required_hint', 'Look at the camera. Without the photo the punch is not recorded.' UNION ALL
  SELECT 'fotocerca_photo_shoot', 'Take photo' UNION ALL
  SELECT 'fotocerca_photo_skip', 'Punch without photo' UNION ALL
  SELECT 'fotocerca_photo_title', 'Photo for the punch' UNION ALL
  SELECT 'fotocerca_photo_violada', 'Altered' UNION ALL
  SELECT 'fotocerca_photo_ausente', 'Missing' UNION ALL
  SELECT 'fotocerca_photo_integra', 'Intact' UNION ALL
  SELECT 'fotocerca_photo_mode_obrigatoria', 'Required' UNION ALL
  SELECT 'fotocerca_photo_mode_opcional', 'Optional' UNION ALL
  SELECT 'fotocerca_photo_mode_desligada', 'Off' UNION ALL
  SELECT 'fotocerca_outside_mode_pendencia', 'Record and send for approval' UNION ALL
  SELECT 'fotocerca_outside_mode_recusar', 'Refuse the punch' UNION ALL
  SELECT 'fotocerca_punch_in', 'Clock-in' UNION ALL
  SELECT 'fotocerca_punch_out', 'Clock-out' UNION ALL
  SELECT 'fotocerca_punch_pending', 'Punch recorded, waiting for approval: {reasons}.' UNION ALL
  SELECT 'fotocerca_queue_empty', 'No punch here.' UNION ALL
  SELECT 'fotocerca_queue_intro', 'Punches outside the fence, without GPS, with suspicious GPS or synced late. Pending punches do not count in the hours until approved.' UNION ALL
  SELECT 'fotocerca_queue_title', 'Punch approvals' UNION ALL
  SELECT 'fotocerca_reason_fora_da_cerca', 'Outside the fence' UNION ALL
  SELECT 'fotocerca_reason_sem_gps', 'No GPS' UNION ALL
  SELECT 'fotocerca_reason_gps_suspeito', 'Suspicious GPS' UNION ALL
  SELECT 'fotocerca_reason_atraso', 'Late punch' UNION ALL
  SELECT 'fotocerca_reason_sem_posto', 'No station on file' UNION ALL
  SELECT 'fotocerca_reason_sem_cerca', 'Station without fence' UNION ALL
  SELECT 'fotocerca_just_esquecimento', 'Forgot' UNION ALL
  SELECT 'fotocerca_just_sistema_indisponivel', 'System unavailable' UNION ALL
  SELECT 'fotocerca_just_em_servico', 'On duty (manager only)' UNION ALL
  SELECT 'fotocerca_just_troca_de_plantao', 'Shift swap' UNION ALL
  SELECT 'fotocerca_gps_precisao_impossivel', 'accuracy under 1 m' UNION ALL
  SELECT 'fotocerca_gps_coordenada_digitada', 'typed coordinates' UNION ALL
  SELECT 'fotocerca_gps_deslocamento_impossivel', 'impossible travel since last punch' UNION ALL
  SELECT 'fotocerca_rules_fake_gps', 'Check for fake GPS' UNION ALL
  SELECT 'fotocerca_rules_hint', 'Changes apply to the next punch. Proxy punches (manager punching for someone) never need a photo.' UNION ALL
  SELECT 'fotocerca_rules_last_change', 'Last change: {at}' UNION ALL
  SELECT 'fotocerca_rules_late', 'Offline punch late after (minutes, 0 = never)' UNION ALL
  SELECT 'fotocerca_rules_late_invalid', 'Whole minutes from 0 to 1440' UNION ALL
  SELECT 'fotocerca_rules_outside', 'Punch outside the fence' UNION ALL
  SELECT 'fotocerca_rules_photo', 'Photo on the punch' UNION ALL
  SELECT 'fotocerca_rules_title', 'Punch rules' UNION ALL
  SELECT 'fotocerca_search', 'Search' UNION ALL
  SELECT 'fotocerca_see_map', 'see on map' UNION ALL
  SELECT 'fotocerca_send_justification', 'Send justification' UNION ALL
  SELECT 'fotocerca_shoot_in', 'Take photo and clock in' UNION ALL
  SELECT 'fotocerca_shoot_out', 'Take photo and clock out' UNION ALL
  SELECT 'fotocerca_status_pending', 'Pending' UNION ALL
  SELECT 'fotocerca_status_approved', 'Approved' UNION ALL
  SELECT 'fotocerca_status_rejected', 'Rejected' UNION ALL
  SELECT 'fotocerca_status_all', 'All'
) AS t
WHERE NOT EXISTS (SELECT 1 FROM ohrm_i18n_lang_string x WHERE x.unit_id = t.unit_id AND x.group_id = 17);

SET @lang_pt_br = (SELECT id FROM ohrm_i18n_language WHERE code = 'pt_BR' LIMIT 1);

INSERT INTO ohrm_i18n_translate (lang_string_id, language_id, value, customized, modified_at)
SELECT ls.id, @lang_pt_br,
  CASE ls.unit_id
    WHEN 'fotocerca_accuracy' THEN 'precisão do GPS {meters} m'
    WHEN 'fotocerca_approve' THEN 'Aprovar'
    WHEN 'fotocerca_reject' THEN 'Recusar'
    WHEN 'fotocerca_distance' THEN '{meters} m de {fence}'
    WHEN 'fotocerca_evidence' THEN 'Foto / aprovação'
    WHEN 'fotocerca_fence' THEN 'Cerca'
    WHEN 'fotocerca_home_unit' THEN 'Posto'
    WHEN 'fotocerca_justification' THEN 'Justificativa'
    WHEN 'fotocerca_late_minutes' THEN 'sincronizada {minutes} min depois'
    WHEN 'fotocerca_no_photo' THEN 'Sem foto'
    WHEN 'fotocerca_note_optional' THEN 'Observação (opcional)'
    WHEN 'fotocerca_note_required' THEN 'Observação (obrigatória)'
    WHEN 'fotocerca_origin' THEN 'Origem'
    WHEN 'fotocerca_origin_rh' THEN 'RH'
    WHEN 'fotocerca_origin_solides' THEN 'Carga da Sólides'
    WHEN 'fotocerca_other' THEN 'Outro'
    WHEN 'fotocerca_remove' THEN 'Remover'
    WHEN 'fotocerca_pending_hint' THEN 'O gestor ou o RH vai aprovar. Até lá essas horas não contam.'
    WHEN 'fotocerca_pending_in' THEN 'Entrada esperando aprovação'
    WHEN 'fotocerca_pending_out' THEN 'Saída esperando aprovação'
    WHEN 'fotocerca_pending_title' THEN 'Enviada para aprovação'
    WHEN 'fotocerca_people_empty' THEN 'Ninguém tem cerca extra.'
    WHEN 'fotocerca_people_intro' THEN 'Lugares extras onde a pessoa pode bater ponto, além do próprio posto (ex.: quem cobre folga em outro posto). A cerca do posto continua valendo.'
    WHEN 'fotocerca_people_title' THEN 'Cercas por pessoa'
    WHEN 'fotocerca_photo_alt' THEN 'Foto tirada na batida'
    WHEN 'fotocerca_photo_blocked' THEN 'O navegador bloqueou a câmera. Use o botão para abrir a câmera do celular.'
    WHEN 'fotocerca_photo_failed' THEN 'Não deu para tirar a foto. Tente de novo.'
    WHEN 'fotocerca_photo_open_camera' THEN 'Abrir câmera'
    WHEN 'fotocerca_photo_opening' THEN 'Abrindo a câmera…'
    WHEN 'fotocerca_photo_optional_hint' THEN 'A foto é opcional, mas ajuda o gestor a aprovar.'
    WHEN 'fotocerca_photo_required_hint' THEN 'Olhe para a câmera. Sem a foto a batida não é registrada.'
    WHEN 'fotocerca_photo_shoot' THEN 'Tirar foto'
    WHEN 'fotocerca_photo_skip' THEN 'Bater sem foto'
    WHEN 'fotocerca_photo_title' THEN 'Foto da batida'
    WHEN 'fotocerca_photo_violada' THEN 'Alterada'
    WHEN 'fotocerca_photo_ausente' THEN 'Sumiu'
    WHEN 'fotocerca_photo_integra' THEN 'Íntegra'
    WHEN 'fotocerca_photo_mode_obrigatoria' THEN 'Obrigatória'
    WHEN 'fotocerca_photo_mode_opcional' THEN 'Opcional'
    WHEN 'fotocerca_photo_mode_desligada' THEN 'Desligada'
    WHEN 'fotocerca_outside_mode_pendencia' THEN 'Gravar e mandar para aprovação'
    WHEN 'fotocerca_outside_mode_recusar' THEN 'Recusar a batida'
    WHEN 'fotocerca_punch_in' THEN 'Entrada'
    WHEN 'fotocerca_punch_out' THEN 'Saída'
    WHEN 'fotocerca_punch_pending' THEN 'Batida gravada, esperando aprovação: {reasons}.'
    WHEN 'fotocerca_queue_empty' THEN 'Nenhuma batida aqui.'
    WHEN 'fotocerca_queue_intro' THEN 'Batidas fora da cerca, sem GPS, com GPS suspeito ou sincronizadas com atraso. Batida pendente não conta nas horas até ser aprovada.'
    WHEN 'fotocerca_queue_title' THEN 'Pendências de ponto'
    WHEN 'fotocerca_reason_fora_da_cerca' THEN 'Fora da cerca'
    WHEN 'fotocerca_reason_sem_gps' THEN 'Sem GPS'
    WHEN 'fotocerca_reason_gps_suspeito' THEN 'GPS suspeito'
    WHEN 'fotocerca_reason_atraso' THEN 'Ponto em atraso'
    WHEN 'fotocerca_reason_sem_posto' THEN 'Sem posto na ficha'
    WHEN 'fotocerca_reason_sem_cerca' THEN 'Posto sem cerca'
    WHEN 'fotocerca_just_esquecimento' THEN 'Esquecimento'
    WHEN 'fotocerca_just_sistema_indisponivel' THEN 'Sistema indisponível'
    WHEN 'fotocerca_just_em_servico' THEN 'Em serviço (só gestor)'
    WHEN 'fotocerca_just_troca_de_plantao' THEN 'Troca de plantão'
    WHEN 'fotocerca_gps_precisao_impossivel' THEN 'precisão menor que 1 m'
    WHEN 'fotocerca_gps_coordenada_digitada' THEN 'coordenada digitada'
    WHEN 'fotocerca_gps_deslocamento_impossivel' THEN 'deslocamento impossível desde a última batida'
    WHEN 'fotocerca_rules_fake_gps' THEN 'Verificar GPS falso'
    WHEN 'fotocerca_rules_hint' THEN 'Vale a partir da próxima batida. Batida feita pelo gestor em nome de alguém nunca pede foto.'
    WHEN 'fotocerca_rules_last_change' THEN 'Última mudança: {at}'
    WHEN 'fotocerca_rules_late' THEN 'Batida offline em atraso depois de (minutos, 0 = nunca)'
    WHEN 'fotocerca_rules_late_invalid' THEN 'Minutos inteiros de 0 a 1440'
    WHEN 'fotocerca_rules_outside' THEN 'Batida fora da cerca'
    WHEN 'fotocerca_rules_photo' THEN 'Foto na batida'
    WHEN 'fotocerca_rules_title' THEN 'Regras da batida'
    WHEN 'fotocerca_search' THEN 'Buscar'
    WHEN 'fotocerca_see_map' THEN 'ver no mapa'
    WHEN 'fotocerca_send_justification' THEN 'Enviar justificativa'
    WHEN 'fotocerca_shoot_in' THEN 'Tirar foto e bater entrada'
    WHEN 'fotocerca_shoot_out' THEN 'Tirar foto e bater saída'
    WHEN 'fotocerca_status_pending' THEN 'Pendente'
    WHEN 'fotocerca_status_approved' THEN 'Aprovada'
    WHEN 'fotocerca_status_rejected' THEN 'Recusada'
    WHEN 'fotocerca_status_all' THEN 'Todas'
  END,
  1, NOW()
FROM ohrm_i18n_lang_string ls
WHERE ls.group_id = 17 AND ls.unit_id LIKE 'fotocerca\_%'
  AND NOT EXISTS (
    SELECT 1 FROM ohrm_i18n_translate t
    WHERE t.lang_string_id = ls.id AND t.language_id = @lang_pt_br
  );

UPDATE ohrm_i18n_translate t
JOIN ohrm_i18n_lang_string ls ON ls.id = t.lang_string_id
SET t.value =
  CASE ls.unit_id
    WHEN 'fotocerca_accuracy' THEN 'precisão do GPS {meters} m'
    WHEN 'fotocerca_approve' THEN 'Aprovar'
    WHEN 'fotocerca_reject' THEN 'Recusar'
    WHEN 'fotocerca_distance' THEN '{meters} m de {fence}'
    WHEN 'fotocerca_evidence' THEN 'Foto / aprovação'
    WHEN 'fotocerca_fence' THEN 'Cerca'
    WHEN 'fotocerca_home_unit' THEN 'Posto'
    WHEN 'fotocerca_justification' THEN 'Justificativa'
    WHEN 'fotocerca_late_minutes' THEN 'sincronizada {minutes} min depois'
    WHEN 'fotocerca_no_photo' THEN 'Sem foto'
    WHEN 'fotocerca_note_optional' THEN 'Observação (opcional)'
    WHEN 'fotocerca_note_required' THEN 'Observação (obrigatória)'
    WHEN 'fotocerca_origin' THEN 'Origem'
    WHEN 'fotocerca_origin_rh' THEN 'RH'
    WHEN 'fotocerca_origin_solides' THEN 'Carga da Sólides'
    WHEN 'fotocerca_other' THEN 'Outro'
    WHEN 'fotocerca_remove' THEN 'Remover'
    WHEN 'fotocerca_pending_hint' THEN 'O gestor ou o RH vai aprovar. Até lá essas horas não contam.'
    WHEN 'fotocerca_pending_in' THEN 'Entrada esperando aprovação'
    WHEN 'fotocerca_pending_out' THEN 'Saída esperando aprovação'
    WHEN 'fotocerca_pending_title' THEN 'Enviada para aprovação'
    WHEN 'fotocerca_people_empty' THEN 'Ninguém tem cerca extra.'
    WHEN 'fotocerca_people_intro' THEN 'Lugares extras onde a pessoa pode bater ponto, além do próprio posto (ex.: quem cobre folga em outro posto). A cerca do posto continua valendo.'
    WHEN 'fotocerca_people_title' THEN 'Cercas por pessoa'
    WHEN 'fotocerca_photo_alt' THEN 'Foto tirada na batida'
    WHEN 'fotocerca_photo_blocked' THEN 'O navegador bloqueou a câmera. Use o botão para abrir a câmera do celular.'
    WHEN 'fotocerca_photo_failed' THEN 'Não deu para tirar a foto. Tente de novo.'
    WHEN 'fotocerca_photo_open_camera' THEN 'Abrir câmera'
    WHEN 'fotocerca_photo_opening' THEN 'Abrindo a câmera…'
    WHEN 'fotocerca_photo_optional_hint' THEN 'A foto é opcional, mas ajuda o gestor a aprovar.'
    WHEN 'fotocerca_photo_required_hint' THEN 'Olhe para a câmera. Sem a foto a batida não é registrada.'
    WHEN 'fotocerca_photo_shoot' THEN 'Tirar foto'
    WHEN 'fotocerca_photo_skip' THEN 'Bater sem foto'
    WHEN 'fotocerca_photo_title' THEN 'Foto da batida'
    WHEN 'fotocerca_photo_violada' THEN 'Alterada'
    WHEN 'fotocerca_photo_ausente' THEN 'Sumiu'
    WHEN 'fotocerca_photo_integra' THEN 'Íntegra'
    WHEN 'fotocerca_photo_mode_obrigatoria' THEN 'Obrigatória'
    WHEN 'fotocerca_photo_mode_opcional' THEN 'Opcional'
    WHEN 'fotocerca_photo_mode_desligada' THEN 'Desligada'
    WHEN 'fotocerca_outside_mode_pendencia' THEN 'Gravar e mandar para aprovação'
    WHEN 'fotocerca_outside_mode_recusar' THEN 'Recusar a batida'
    WHEN 'fotocerca_punch_in' THEN 'Entrada'
    WHEN 'fotocerca_punch_out' THEN 'Saída'
    WHEN 'fotocerca_punch_pending' THEN 'Batida gravada, esperando aprovação: {reasons}.'
    WHEN 'fotocerca_queue_empty' THEN 'Nenhuma batida aqui.'
    WHEN 'fotocerca_queue_intro' THEN 'Batidas fora da cerca, sem GPS, com GPS suspeito ou sincronizadas com atraso. Batida pendente não conta nas horas até ser aprovada.'
    WHEN 'fotocerca_queue_title' THEN 'Pendências de ponto'
    WHEN 'fotocerca_reason_fora_da_cerca' THEN 'Fora da cerca'
    WHEN 'fotocerca_reason_sem_gps' THEN 'Sem GPS'
    WHEN 'fotocerca_reason_gps_suspeito' THEN 'GPS suspeito'
    WHEN 'fotocerca_reason_atraso' THEN 'Ponto em atraso'
    WHEN 'fotocerca_reason_sem_posto' THEN 'Sem posto na ficha'
    WHEN 'fotocerca_reason_sem_cerca' THEN 'Posto sem cerca'
    WHEN 'fotocerca_just_esquecimento' THEN 'Esquecimento'
    WHEN 'fotocerca_just_sistema_indisponivel' THEN 'Sistema indisponível'
    WHEN 'fotocerca_just_em_servico' THEN 'Em serviço (só gestor)'
    WHEN 'fotocerca_just_troca_de_plantao' THEN 'Troca de plantão'
    WHEN 'fotocerca_gps_precisao_impossivel' THEN 'precisão menor que 1 m'
    WHEN 'fotocerca_gps_coordenada_digitada' THEN 'coordenada digitada'
    WHEN 'fotocerca_gps_deslocamento_impossivel' THEN 'deslocamento impossível desde a última batida'
    WHEN 'fotocerca_rules_fake_gps' THEN 'Verificar GPS falso'
    WHEN 'fotocerca_rules_hint' THEN 'Vale a partir da próxima batida. Batida feita pelo gestor em nome de alguém nunca pede foto.'
    WHEN 'fotocerca_rules_last_change' THEN 'Última mudança: {at}'
    WHEN 'fotocerca_rules_late' THEN 'Batida offline em atraso depois de (minutos, 0 = nunca)'
    WHEN 'fotocerca_rules_late_invalid' THEN 'Minutos inteiros de 0 a 1440'
    WHEN 'fotocerca_rules_outside' THEN 'Batida fora da cerca'
    WHEN 'fotocerca_rules_photo' THEN 'Foto na batida'
    WHEN 'fotocerca_rules_title' THEN 'Regras da batida'
    WHEN 'fotocerca_search' THEN 'Buscar'
    WHEN 'fotocerca_see_map' THEN 'ver no mapa'
    WHEN 'fotocerca_send_justification' THEN 'Enviar justificativa'
    WHEN 'fotocerca_shoot_in' THEN 'Tirar foto e bater entrada'
    WHEN 'fotocerca_shoot_out' THEN 'Tirar foto e bater saída'
    WHEN 'fotocerca_status_pending' THEN 'Pendente'
    WHEN 'fotocerca_status_approved' THEN 'Aprovada'
    WHEN 'fotocerca_status_rejected' THEN 'Recusada'
    WHEN 'fotocerca_status_all' THEN 'Todas'
  ELSE t.value END,
  t.modified_at = NOW()
WHERE t.language_id = @lang_pt_br AND ls.group_id = 17 AND ls.unit_id LIKE 'fotocerca\_%';

UPDATE ohrm_i18n_language SET modified_at = NOW() WHERE id = @lang_pt_br;
