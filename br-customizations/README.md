# Customizações OrangeHRM — Brasil 🇧🇷

Este diretório contém as customizações brasileiras do OrangeHRM 5.9 Starter.

## Tradução pt_BR

### Status
- **1.262 strings** traduzidas (100% do sistema)
- Idioma: `pt_BR` (Portuguese (Brazil) - Português (Brasil))
- Aplicado diretamente no banco de dados via SQL

### Como aplicar
```bash
# Após instalação do OrangeHRM, executar a base e depois as migrações
# numeradas de i18n/ em ordem (006, 007, 008, 010...):
docker exec -i orangehrm-db mysql -uroot -p'<sua_senha>' --default-character-set=utf8mb4 orangehrm < br-customizations/i18n/pt_br_translations.sql

# Limpar o cache do I18N e devolver a pasta ao www-data (sem o chown,
# o serviço não consegue regravar o cache e toda tela em pt_BR dá erro 500):
docker exec orangehrm-web bash -c "rm -rf /var/www/html/src/cache/orangehrm/* && chown -R www-data:www-data /var/www/html/src/cache/"
```

O `pt_br_translations.sql` casa cada tradução por grupo + `unit_id` e só
insere o que falta: não apaga nem sobrescreve nada e pode rodar de novo.
A versão antiga fazia `DELETE` de todo o pt_BR e gravava por
`lang_string_id` fixo; do id 203 ao 333 (grupo `general`) cada tradução caiu
na string anterior ("Date" = "Segunda-feira", "No, Cancel" = "Gestão de
Usuários"). Banco que recebeu a versão antiga: rodar
[`i18n/015_fix_shifted_pt_br_translations.sql`](i18n/015_fix_shifted_pt_br_translations.sql),
que só troca a tradução que ainda tem o valor errado exato.

Migração de i18n nova: casar por grupo + `unit_id`, nunca por id numérico.

O `modified_at` de `ohrm_i18n_language` invalida só o cache do navegador. O
servidor guarda as traduções em `src/cache/orangehrm/` sem olhar a data, então
depois de mexer no banco é preciso limpar o cache também.

### Como ativar no sistema
1. Acesse como Admin
2. Admin → Configuration → Localization
3. Language → Portuguese (Brazil) - Português (Brasil)
4. Salvar

### Estrutura das traduções

| Grupo | Strings | Descrição |
|---|---|---|
| general | 343 | Textos gerais do sistema |
| admin | 245 | Módulo administrativo |
| pim | 188 | Gestão de funcionários (PIM) |
| leave | 107 | Folgas e licenças |
| performance | 82 | Avaliação de desempenho |
| recruitment | 68 | Recrutamento e seleção |
| time | 59 | Folhas de ponto |
| auth | 47 | Autenticação e login |
| claim | 29 | Reembolsos |
| buzz | 28 | Rede social interna |
| dashboard | 23 | Painel principal |
| attendance | 23 | Ponto eletrônico |
| maintenance | 14 | Manutenção |
| help | 6 | Ajuda |
| **Total** | **1.262** | |

## Ponto Eletrônico BR (attendance-br)

Implementação da Fase 1 de conformidade com a Portaria SEPRT 673/2021:

- NSR (Número Sequencial de Registro) em cada batida
- PIS/NIS no cadastro do funcionário
- CNPJ/CEI mapeados nos campos da Organização
- Audit trail completo de alterações
- Retificações (original permanece inalterado)
- Exportação AFD no layout da Portaria
- Colunas de geolocalização (preparação para Fase 3)

Detalhes em [`attendance-br/README.md`](attendance-br/README.md).

## PWA Mobile + Geofence (Fase 4)

Experiência mobile-first de ponto, instalável como PWA (sem lojas de app):

- **Página mobile dedicada** em `/attendance/mobile` — relógio, botão de punch
  gigante, captura de GPS, status de localização, histórico do dia
- **Geofence (área restrita)** — punch só é aceito dentro dos locais
  configurados (raio em metros, validação haversine no servidor). Desativado
  por padrão; ativa via API ou SQL:
  `attendance.br.geofence.enabled` = `true` em `hs_hr_config`
- **GPS persistido** — latitude/longitude agora são aceitos e salvos nos
  endpoints de punch (`POST/PUT /api/v2/attendance/records[...]`), corrigindo
  a lacuna em que o frontend enviava mas o backend descartava
- **Shell PWA** — manifest.webmanifest, service worker (cache do app shell,
  network-first para navegações), ícones 192/512/maskable, meta tags iOS/Android
- **Novo endpoint** `GET/PUT /api/v2/attendance/geofence` (configuração; PUT só Admin)
- **Permissões**: Admin/ESS/Supervisor leem a config; só Admin atualiza.
  Tela `Mobile Attendance` liberada para Admin, ESS e Supervisor

Como usar (após deploy):

1. Funcionário acessa `https://<servidor>/web/index.php/attendance/mobile`
2. Android: prompt de instalação automático. iOS: Compartilhar →
   "Adicionar à Tela de Início"
3. Admin define áreas permitidas via PUT `/api/v2/attendance/geofence`:
   `{"enabled": true, "locations": [{"name": "Escritório", "latitude": -23.55, "longitude": -46.63, "radius": 300}]}`

Migração: [`attendance-br/migrations/004_geofence_mobile.sql`](attendance-br/migrations/004_geofence_mobile.sql)

## Multi-empresa (Fase 5)

Um único RH atendendo várias empresas (CNPJ distintos) na mesma instalação,
usando a estrutura organizacional nativa (`ohrm_subunit`) — cada unidade pode
ser uma empresa:

- **CNPJ/CEI por unidade** — colunas `cnpj`/`cei` em `ohrm_subunit`, editáveis
  nos diálogos de adicionar/editar unidade (Admin → Organização)
- **Geofence por empresa** — locais de ponto passam a viver na tabela
  `ohrm_attendance_geofence_location` (por unidade); `subunit_id NULL` =
  conjunto padrão (fallback para unidades sem locais próprios). O JSON antigo
  em `hs_hr_config` (`attendance.br.geofence.locations`) é migrado
  automaticamente para o conjunto padrão
- **Tela administrativa** `/attendance/brGeofence` (menu Ponto → Locais de
  Ponto (Geofence)) — escolher empresa, ativar/desativar validação e gerenciar
  os locais (nome, latitude, longitude, raio)
- **Exportadores multi-empresa** — AFD, AFDT, eventos e-Social (S-1200/S-1210)
  e comprovante de punch usam o CNPJ/CEI da unidade do funcionário quando
  preenchido, caindo para o `tax_id` da organização (`EmployerResolverService`)
- **Validação no punch** — o geofence valida contra os locais da unidade do
  funcionário que está batendo o ponto (multi-empresa de verdade)

Endpoints alterados:

- `GET /api/v2/attendance/geofence?subunitId=<id>` — config + locais de uma
  unidade (sem o parâmetro: conjunto padrão)
- `PUT /api/v2/attendance/geofence` — `{enabled, subunitId|null, locations[]}`
  (upsert/delete dos locais da unidade)
- `POST/PUT /api/v2/admin/subunits` — aceitam `cnpj` e `cei` opcionais

Migração: [`attendance-br/migrations/005_multi_company.sql`](attendance-br/migrations/005_multi_company.sql)

## CNPJ e PIS — o que os arquivos fiscais exigem

Todo campo do AFD/AFDT é de largura fixa e preenchido com zeros à esquerda, então
um CNPJ ou PIS ausente produzia um arquivo bem-formado que não identifica
ninguém — aceito na exportação, recusado pelo auditor meses depois.

- **No cadastro** — CNPJ da unidade (Admin → Organização) e PIS/NIS do
  funcionário (PIM → Dados Pessoais) passam por dígito verificador. Campo em
  branco continua limpando o valor; o que é recusado é número inventado.
- **Na exportação** — AFD e AFDT recusam gerar quando falta CNPJ do empregador
  ou PIS válido de algum funcionário do período, e a mensagem nomeia qual
  empresa ou qual pessoa corrigir.
- **Qual empresa assina** — a resolução sobe a árvore da estrutura
  organizacional a partir da lotação do funcionário e para na unidade mais
  próxima que declarou CNPJ (`SubunitChainTrait`, o mesmo caminho que o
  geofence percorre). Funcionário em departamento herda o CNPJ da empresa acima.
- **CNPJ inválido é tratado como ausente** e não sobe para a empresa acima —
  arquivar o funcionário sob a empresa errada é pior do que recusar a exportação.

A aritmética dos dígitos vem do `Respect\Validation`, que já era dependência do
projeto (`Rules::CNPJ`, `Rules::PIS`). `Core\Utility\BrazilianDocument` existe
para que os exportadores, fora da camada de API, deem a mesma resposta.

## Assinatura mensal da folha

No fim do mês o funcionário assina a própria folha, na aba de histórico do
mobile, **confirmando a senha**. O uso é servir de prova numa reclamatória, e é
isso que define o desenho: não basta registrar que assinou, é preciso
demonstrar **o que exatamente** foi assinado e que aquilo não mudou depois.

- **A assinatura é um HMAC sobre os hashes dos registros do mês**, na ordem do
  NSR, com o mesmo segredo da migração 007. Batida alterada, incluída, removida
  ou reordenada depois quebra a assinatura.
- **Duas adulterações, duas verificações.** Um `UPDATE` direto no banco não
  mexe na coluna `record_hash` — o registro só deixa de gerar aquele hash. Já
  quem reassina o registro para encobrir muda a coluna. A verificação cobre as
  duas: cada registro tem de continuar gerando o hash guardado, **e** o conjunto
  tem de bater com a assinatura.
- **Confirma a senha ao assinar**, e guarda IP e user agent — "deixaram a
  sessão aberta no celular do encarregado" é a primeira coisa que se alega
  contra uma assinatura.
- **Só o mês fechado pode ser assinado.** Assinar mês em curso prenderia uma
  folha que a próxima batida muda. Batida em aberto no período impede assinar,
  e a tela diz qual é o impedimento.
- O RH vê em `Ponto → Assinaturas da Folha` quem assinou, quando, de qual IP, e
  se a folha continua íntegra.

**Ressalva:** o efeito jurídico (dispensar testemunha em reclamatória) não foi
verificado — confirme com seu jurídico. O que o sistema garante é a prova
técnica: quem assinou, quando, e que os registros não mudaram desde então.

Migração: [`012_timesheet_signature.sql`](attendance-br/migrations/012_timesheet_signature.sql)

## Caixa de entrada — avisos e justificativa de falta

Duas conversas entre RH e funcionário, nas mesmas abas do app mobile.

### Avisos do RH

O RH publica em `Ponto → Avisos` escolhendo o alcance: toda a rede, uma
empresa/posto, ou uma pessoa. O alcance **sobe a árvore** da estrutura
organizacional — aviso para a Acácia do Sul encontra quem está nos
departamentos abaixo dela, e não vaza para a empresa ao lado.

- **Ciência registrada** — marcando "Exigir ciência", o funcionário precisa
  clicar em *Estou ciente*, e isso fica gravado com data. É o que transforma
  "avisamos" em algo demonstrável.
- **Leitura e ciência são recibos separados.** Abrir o aviso grava a leitura;
  só a primeira conta, porque a pergunta é quando chegou, não quantas vezes
  abriu.
- A tela do RH mostra, por aviso, quantos leram e quantos deram ciência.

### Justificativa de falta

O funcionário envia em `Faltas`, no mobile: período, motivo, observação e
documento. O campo de arquivo usa `capture="environment"`, então **no celular
abre a câmera direto** — fotografar o atestado é um toque.

- **Atestado médico e declaração de comparecimento exigem o documento.** Sem
  ele não há o que pesar, só uma alegação.
- O RH decide em `Ponto → Justificativas de Falta`. **Recusar exige motivo** —
  sem ele o funcionário não tem como corrigir o pedido. **Decidir duas vezes é
  recusado**, para uma aprovação não virar recusa depois de comunicada.
- O download do atestado tem acesso mais estreito que o resto do módulo: é
  informação de saúde de pessoa nomeada, então só o próprio funcionário ou
  quem já enxerga os registros dele.

**O AFD não é tocado.** Ele registra marcações, não ausências — a justificativa
é um registro paralelo, para o espelho de ponto. Misturar as duas coisas
quebraria o arquivo fiscal.

Migrações: [`010_inbox.sql`](attendance-br/migrations/010_inbox.sql),
[`011_inbox_screens.sql`](attendance-br/migrations/011_inbox_screens.sql)
· strings: [`i18n/011_inbox_i18n.sql`](i18n/011_inbox_i18n.sql)

## Formulários — provas e pesquisas

O RH monta, campo a campo, **provas** (gabarito, nota automática, nota mínima)
e **pesquisas** (sem certo ou errado; podem ser anônimas) em
**Formulários**, item próprio da barra lateral (migração `016`), e envia para a rede, uma empresa/posto ou uma pessoa —
o mesmo alcance dos Avisos. Publicar cria um aviso com botão **Responder**. O
funcionário responde na aba **Provas** do mobile ou em `Ponto → Meus
formulários` no desktop (o mesmo componente, `FormFiller`).

- **Blocos:** escolha única, múltipla escolha, texto curto e longo, escala 1–5,
  Sim/Não e conteúdo (texto/imagem/vídeo sem resposta). Qualquer bloco aceita
  imagem (no banco, até 2 MB, tipo conferido pelos bytes, sem SVG) e vídeo do
  YouTube (só o ID, host comparado inteiro, exibido por youtube-nocookie).
- **Correção:** tudo ou nada por questão; múltipla só pontua com o conjunto
  exato; escala não pontua; texto fica "aguardando correção" até o RH dar os
  pontos. **O gabarito nunca vai para o navegador de quem responde** — a
  correção é só no servidor.
- **Uma tentativa**, mais as que o RH liberar; vale a última. Prazo vencido e
  formulário encerrado recusam envio.
- **Publicado trava** (as notas são dadas contra ele); para mudar, duplique.
- **Anonimato:** "quem respondeu" e "o que respondeu" ficam em tabelas
  separadas, e o envio anônimo é gravado sem funcionário, sem tentativa, sem
  horário e com ID aleatório. Pesquisa anônima para uma pessoa é recusada, e os
  resultados só aparecem a partir de **3 respostas**. Limite que o código não
  resolve: num texto a pessoa pode se identificar pelo que escreveu.
- **Resultados:** quem falta, média e aprovados, barras por opção com a certa
  em verde, escala, textos, respostas por pessoa com correção e nova tentativa,
  e CSV para Excel pt-BR (célula que parece fórmula vira texto).
- **Modelos prontos para postos** (`015`): autoavaliação do frentista, prova de
  segurança na pista (NR-20 Anexo IV e Resolução ANP 898/2022, fontes no SQL)
  e pesquisa de clima anônima. "Usar modelo" copia para um rascunho.

Ordem de aplicação: [`014_forms.sql`](attendance-br/migrations/014_forms.sql),
[`015_form_templates.sql`](attendance-br/migrations/015_form_templates.sql),
[`016_forms_side_menu.sql`](attendance-br/migrations/016_forms_side_menu.sql),
[`i18n/014_forms_i18n.sql`](i18n/014_forms_i18n.sql). Todas idempotentes.
Spec e plano: `docs/superpowers/specs/2026-09-27-formularios-design.md`,
`docs/superpowers/plans/2026-09-27-formularios.md`.

## Perfil comportamental — Big Five e DISC

Inventário comportamental para **candidatos** (link público, sem login) e
**funcionários** (aba Provas do app). Fica em **Recrutamento → Perfis
comportamentais**, só para o Admin. O banco de possíveis contratados é a lista de
candidatos do Recrutamento nativo; o perfil se soma a ela.

- **Big Five:** os 50 marcadores do IPIP (domínio público, uso comercial livre), com a
  chave oficial e a tradução brasileira do próprio IPIP. As fontes estão em
  `Service/Assessment/InventoryCatalog.php`. **DISC:** 24 frases próprias, rotuladas
  como aproximação do modelo. Eneagrama ficou de fora (não há instrumento público
  validado).
- **Cálculo:** 0–100 por fator, com as frases invertidas contando ao contrário.
  **Não há referência populacional**: é a posição na própria escala, não um percentil.
- Nas telas é apresentado como **teste de perfil** (decisão do Leo, 27/09/2026: sem
  menção a teste psicológico nem avisos psicométricos).
- **Candidato:**
  - quem se candidata pela página pública de vagas cai direto no questionário;
  - o RH também gera o link na tela ("Copiar" / "WhatsApp");
  - o link é um token de uso único (só o sha256 fica no banco) e vale 7 dias;
  - "Novo link" invalida o anterior;
  - consentimento LGPD antes de gravar qualquer coisa, com data e IP;
  - páginas salvas no servidor, retomando de onde parou;
  - o candidato não vê o resultado.
- **Perfil (RH):** radar e barras do Big Five e do DISC, estilos predominante e
  secundário, e **Baixar PDF**, que usa o salvar-como-PDF do navegador (A4, sem o app em
  volta, arquivo nomeado com a pessoa).
- **Contratação:** contratar pelo Recrutamento cria o funcionário (nativo), e o perfil
  passa a apontar para ele. Excluir o candidato (Manutenção) apaga o perfil em cascata.
- **Funcionário:** o RH envia para uma pessoa, uma empresa/posto ou a rede, e o
  questionário aparece na aba Provas como "Perfil comportamental".

Migrações: [`017_assessments.sql`](attendance-br/migrations/017_assessments.sql) e
[`i18n/017_assessments_i18n.sql`](i18n/017_assessments_i18n.sql). O
`ApplicantController` e o `AbstractCandidateActionAPI` do Recrutamento nativo foram
tocados (candidatura → questionário; contratação → perfil); o deploy copia também o
`orangehrmRecruitmentPlugin`.
Spec e plano: `docs/superpowers/specs/2026-09-27-perfil-comportamental-design.md`,
`docs/superpowers/plans/2026-09-27-perfil-comportamental.md`.

## Perfil do cargo e comparação de aderência

O RH define o perfil ideal de cada **cargo** nativo (Admin → Cargos) e compara
candidatos e funcionários de qualquer empresa do grupo contra ele. Fica em
**Recrutamento → Perfis de cargo** e **Recrutamento → Comparar perfis**, só para o Admin.

- **Perfil do cargo:** para cada um dos 9 fatores (Big Five e DISC), uma faixa de 0 a 100
  (de 5 em 5) e a importância: ignorar (0), desejável (1) ou essencial (2). Mais as
  competências do cargo (desejável/essencial, nível mínimo 1–5) e o peso do perfil
  comportamental na aderência (padrão 50 %). **Sugerir a partir de funcionários** preenche
  as faixas com média ± 1 DP dos escolhidos (± 10 com uma pessoa; largura mínima 10); só
  salva quando o RH salva.
- **Aderência** (calculada na hora, nunca gravada; `Service/JobFit/JobFit.php`):
  - fator: 100 dentro da faixa, −2,5 por ponto fora, 0 a 40 pontos da borda —
    estar na faixa conta, não ter mais;
  - comportamental: média ponderada dos fatores; competências: nota do RH (1–5 →
    0–100) ponderada;
  - geral = peso × comportamental + (1 − peso) × competências; competência sem nota deixa
    a pessoa **parcial** (o bloco usa só as notas dadas);
  - alertas, sem eliminar: fora da faixa em fator essencial; abaixo do mínimo em
    competência essencial.
- **Comparar perfis:** cargo + até 20 pessoas (filtros de tipo, vaga, empresa com
  sub-unidades e nome; "Marcar todos"). Três visões:
  - **radar** do Big Five e do DISC com a faixa do cargo em anel e até 6 pessoas sobrepostas;
  - **ranking e fatores**, com cada score colorido pela distância à faixa e as notas de
    competência lançadas ali mesmo;
  - **duelo** X × Y em barras de RPG, com a moldura da faixa e a seta para quem está mais
    perto do cargo.
  A seleção fica no endereço (recarregar ou mandar o link abre a mesma comparação).
  **Baixar PDF** imprime a visão aberta; a tabela sai em A4 paisagem.
- Atalho: em **Perfis comportamentais**, marcar os concluídos e **Comparar selecionados**.
- Pessoa = teste de perfil concluído mais recente. Candidato contratado vira o
  funcionário, e as notas de competência vão junto.

Migrações: [`018_job_fit.sql`](attendance-br/migrations/018_job_fit.sql) e
[`i18n/018_job_fit_i18n.sql`](i18n/018_job_fit_i18n.sql).
Spec e plano: `docs/superpowers/specs/2026-09-27-aderencia-cargo-design.md`,
`docs/superpowers/plans/2026-09-27-aderencia-cargo.md`.

### IP de evidência atrás da Cloudflare

O site passa pela Cloudflare e por uma bridge do Docker, então `REMOTE_ADDR` é sempre
`172.24.0.1`. Consentimento, assinatura da folha e auditoria do ponto usam
`ClientIp::fromServer()`, que lê `CF-Connecting-IP` / `X-Forwarded-For` **só quando** a
conexão vem de endereço privado (o nosso proxy). Os registros anteriores a 27/09/2026
guardaram o IP da bridge.

## Fila offline de ponto

Bater ponto sem sinal guarda a batida no aparelho e a envia quando a conexão
volta. O que fica guardado é o **horário e o GPS do momento em que o botão foi
apertado** — não os da sincronização — porque é essa a batida que aconteceu.

### O que isso custa, e por quê

O punch próprio normalmente é preso ao relógio do servidor com margem de 180
segundos, e é isso que impede o funcionário de escolher o próprio horário. Uma
batida feita sem sinal não tem como satisfazer essa regra: só o aparelho a
presenciou. **Aceitar a fila afrouxa esse controle** — não há como ter as duas
coisas.

O afrouxamento é explícito e limitado:

| Chave | Padrão | O que faz |
|---|---|---|
| `attendance.br.offline_punch.enabled` | `true` | Sem ela ligada, batida sincronizada é recusada |
| `attendance.br.offline_punch.max_hours` | `24` | Até onde a batida pode ser retroativa |

- Passada a janela, deixa de ser sincronização e vira correção — que pertence
  ao fluxo de retificação, com pedido e aprovação.
- Batida no futuro além de 180 segundos de tolerância é recusada (relógio do
  aparelho adiantado).
- Toda batida que chega por essa via ganha linha própria na trilha
  (`action = 'OFFLINE_SYNC'`), para não se confundir com uma batida que o
  servidor presenciou ao vivo.
- O geofence continua valendo: valida as coordenadas capturadas no momento da
  batida, não as da sincronização.

Para desligar: `UPDATE hs_hr_config SET value = 'false' WHERE name =
'attendance.br.offline_punch.enabled';`

### Como a fila se comporta

Esvazia na ordem em que foi criada e para na primeira que não sai — punch-out
enviado antes do seu punch-in seria recusado por não haver registro aberto.
Batida que o servidor respondeu recusando sai da fila e é reportada na tela;
mantê-la travaria todas as seguintes para sempre.

Migração: [`attendance-br/migrations/009_offline_punch.sql`](attendance-br/migrations/009_offline_punch.sql)
· strings: [`i18n/010_offline_punch_i18n.sql`](i18n/010_offline_punch_i18n.sql)

## Norma de referência — pendente de confirmação

Todo o módulo BR cita **Portaria SEPRT 673/2021** como norma de referência. Os
layouts de arquivo (AFD, Anexo I; AFDT, Anexo II) são citados como herdados da
**Portaria 1.510/2009**, que é de onde o formato vem.

**Isso ainda não foi confirmado com contador ou jurídico.** A citação foi
uniformizada para o código parar de dizer três coisas diferentes em lugares
diferentes, não porque a referência tenha sido verificada em fonte oficial. Se
o seu contador apontar outra norma, a troca é mecânica — é só texto de
comentário e documentação, nada de comportamento depende disso.

## Assinatura dos registros (inviolabilidade)

Cada registro de ponto recebe um HMAC-SHA256 quando o dia é fechado, para que
uma alteração posterior no banco não passe despercebida (Portaria 673/2021).

- **Quando assina** — no punch-out, dentro de `AttendanceDao::savePunchRecord`.
  Registro ainda aberto (`PUNCHED IN`, ou `PUNCHED OUT` sem hora de saída) não
  é assinado: as duas batidas moram na mesma linha, e assinar antes marcaria o
  próprio punch-out como adulteração.
- **O que é assinado** — `NSR | emp_number | punch_in_utc | punch_out_utc |
  state`, com a chave `attendance.br.signature_secret` de `hs_hr_config`.
- **Verificação** — `GET /api/v2/attendance/br/signature/verify?fromDate=&toDate=`
  devolve `INTEGRAL` ou `VIOLATED`; `POST` no mesmo caminho assina em lote os
  registros de um período que ainda estejam sem hash.

### O segredo — leia antes de mexer

A migração [`007_signature_secret.sql`](attendance-br/migrations/007_signature_secret.sql)
cria a chave com `SHA2(RANDOM_BYTES(64), 256)` e **não sobrescreve** uma chave
existente.

- **Guarde a chave no backup junto com o banco.** Trocar ou perder o segredo
  invalida o hash de todos os registros já assinados — eles passam a aparecer
  como `VIOLATED`, sem que ninguém tenha adulterado nada.
- **Não existe chave de fallback.** Sem o segredo o serviço recusa assinar, e
  o punch-out falha. É deliberado: um registro gravado sem hash é um registro
  sem prova de inviolabilidade, e antes disso o código caía numa chave
  derivada do hostname — pública, e diferente a cada recriação do container.
- **Limite conhecido:** o segredo mora no mesmo banco que os registros. Isso
  detecta edição direta por quem não conhece o esquema, mas não impede quem
  tem escrita no MySQL de ler a chave e recalcular um hash válido. Mover a
  chave para fora do banco (env var ou arquivo) fecharia essa brecha —
  o valor precisa ser exatamente o mesmo, senão os hashes atuais quebram.
- **Hashes anteriores à 007 não valem nada** — foram gerados com a chave de
  hostname e outro algoritmo. Precisam ser descartados e reassinados.

## Perfil RH (2026-12-09)

O Starter so' atribui Admin ou ESS. O perfil **RH** e' o Admin sem as telas de
sistema: usuarios e perfis, e-mail, idioma, modulos, LDAP/OAuth/OpenID, tema,
manutencao e marketplace. Enxerga todo mundo (`RhUserRole`, que herda do
`AdminUserRole` e so' tira usuarios e perfis), aprova o que o Admin aprova
(copia das linhas `ADMIN` de `ohrm_workflow_state_machine`) e, como todo
usuario, tambem e' ESS: bate o proprio ponto.

- Migracao: [`attendance-br/migrations/019_perfil_rh.sql`](attendance-br/migrations/019_perfil_rh.sql)
  (desfazer: `019_perfil_rh_desfaz.sql`)
- Codigo: `RhUserRole.php` + o registro em `BasicUserRoleManager`; os testes
  de nome `'Admin'` no comprovante do ponto e na avaliacao passaram a aceitar `'RH'`.
- **Migracao BR nova** que der tela ou grupo ao Admin (`user_role_id = 1`) e
  for do dia a dia do RH tem de dar ao RH tambem.
- O usuario do RH usa o e-mail do ERP como nome de usuario: e' por ele que o
  login unico do ERP vai casar.

## Login unico vindo do ERP (2026-12-09)

O app Ponto e Pessoas do ERP abre o Orange numa janela. A API do ERP assina um
passe `base64url(JSON {v, email, iat, exp, jti}).base64url(HMAC-SHA256)` e o
navegador o traz por POST (campo `passe`) a `/auth/erp`
(`ErpEntradaController`, publico). Aqui: assinatura com o segredo de
`hs_hr_config` `br.erp_entrada.segredo` (o mesmo do `ORANGE_ENTRADA_SEGREDO`
do ERP), validade de ate' 60 s (folga de 30 s no relogio), uso unico pelo
`jti` (cache), e o usuario cujo **nome e' o e-mail do ERP**. A sessao que ja'
houvesse no navegador e' encerrada antes de entrar. Sem usuario: pagina "Voce
ainda nao tem acesso ao RH". GET e' recusado (405), para o passe nunca ir
para a URL e o log.

Tambem por isso o `.htaccess` marca `HTTPS=on` quando a Cloudflare manda
`X-Forwarded-Proto: https`: sem isso os redirecionamentos saiam `http://` e o
navegador os bloqueava dentro do ERP.

Auditoria do lado do ERP: `docs/auditoria/entrada-no-orange.md`.

## Escalas e regra de ponto (2026-12-10)

Cada pessoa tem a sua escala (12x36 com fase, por dia da semana, não registra
ponto), com histórico, e o ponto é apurado como na Sólides: mês do ponto de 20
a 19, tolerância de 5 minutos, hora noturna ficta no saldo, faltas no banco de
horas, competência no mês civil com validade de 6 meses. Telas em Ponto ›
Frequência: Escalas, Inconsistências e Regra de ponto (Admin e RH).

- Explicação completa, como conferir e pendências:
  [`attendance-br/ESCALAS.md`](attendance-br/ESCALAS.md)
- Migração: [`attendance-br/migrations/021_escalas_regra_ponto.sql`](attendance-br/migrations/021_escalas_regra_ponto.sql)
  (desfazer: `021_escalas_regra_ponto_desfaz.sql`)
- Carga e conferência: `attendance-br/carga/carga_escalas.py`,
  `attendance-br/carga/confere_espelho.py` (leem `~/solides-exportacao`, fora do git)

## Modalidade e banco de horas (2026-12-11, migração 030)

Modalidade **Integral/Horista** na ficha (PIM › Trabalho), no lugar dos cargos
"... HORISTA". Banco de horas em Ponto › Frequência › Banco de horas: saldo por
pessoa e período, hora extra paga (sai do banco), estorno e o fechamento do dia
19 (negativo a descontar na folha). Movimentos só de inserir.

- Explicação, como conferir e o que fazer quando quebra:
  [`attendance-br/MODALIDADE-E-BANCO-DE-HORAS.md`](attendance-br/MODALIDADE-E-BANCO-DE-HORAS.md)
- Migração: [`attendance-br/migrations/030_modalidade_banco_horas.sql`](attendance-br/migrations/030_modalidade_banco_horas.sql)
  (desfazer: `030_modalidade_banco_horas_desfaz.sql`)
- Teste contra banco descartável: `tests/integracao/banco_horas_030.php`

## Próximas customizações planejadas

- [ ] Integração com e-Social
- [ ] Holerite brasileiro
- [x] Ponto eletrônico compatível com Portaria 673/2021
- [x] Adaptadores de PIS, CNPJ (via attendance-br)
- [x] Multi-empresa: CNPJ por unidade + geofence por empresa (Fase 5)
- [x] Assinatura dos registros no punch-out (migração 007)
- [x] CNPJ e PIS validados no cadastro e exigidos no AFD/AFDT
- [x] Fila offline de ponto no mobile (migração 009)
- [x] Avisos do RH com ciência registrada e justificativa de falta com anexo
- [x] Assinatura mensal da folha pelo funcionário (migração 012)
- [ ] Integração com WhatsApp para notificações
## Troubleshooting - Docker (IMPORTANTE)

### Tela branca apos operacoes no container

O container usa volume Docker (nao bind mount). O Apache roda como `www-data`,
mas comandos via `docker exec` rodam como `root`. Isso causa dois problemas recorrentes:

**1. Cache com permissao errada (causa tela branca / erro 500 no I18N):**

```bash
docker exec orangehrm-web bash -c "chown -R www-data:www-data /var/www/html/src/cache/ && chmod -R 775 /var/www/html/src/cache/ && rm -rf /var/www/html/src/cache/orangehrm/*"
```

**2. Assets do frontend com 403 Forbidden (causa tela branca sem erros no log):**

Apos qualquer `docker cp` para `/var/www/html/web/dist/`:

```bash
docker exec orangehrm-web bash -c "chown -R www-data:www-data /var/www/html/web/dist/ && chmod -R 755 /var/www/html/web/dist/"
```

**3. Coluna nova numa entidade nao aparece (le sempre o valor default):**

O Doctrine cacheia o mapeamento em `src/cache/doctrine_metadata/`. Limpar so
`src/cache/orangehrm/` NAO basta: a coluna existe no banco, o arquivo da
entidade esta certo, e mesmo assim a propriedade volta o default. Apos alterar
qualquer `entity/*.php`:

```bash
docker exec orangehrm-web bash -c "rm -rf /var/www/html/src/cache/doctrine_metadata/* /var/www/html/src/cache/doctrine_queries/* /var/www/html/src/cache/orangehrm/* && chown -R www-data:www-data /var/www/html/src/cache/"
```

**4. Apos `composer dump-autoload` (regenera cache como root):**

```bash
docker exec orangehrm-web bash -c "cd /var/www/html/src && php composer.phar dump-autoload && chown -R www-data:www-data /var/www/html/src/cache/"
```

### Deploy completo (frontend + backend)

```bash
# Build do frontend (no host)
cd src/client && yarn install --frozen-lockfile && yarn build

# ATENCAO: use `yarn build`, nunca `vue-cli-service build` direto.
# O script passa --dest ../../web/dist; sem ele o JS vai para src/client/dist
# e so o arquivo web/dist/build e atualizado -- a versao parece nova, o
# conteudo e velho, e o deploy publica o frontend antigo sem erro nenhum.
# Aconteceu de 31/08 a 27/09. Conferir depois do deploy:
#   curl -s https://rh.leogarcia.com.br/web/dist/js/app.js?v=$(curl -s https://rh.leogarcia.com.br/web/dist/build) | grep -c offlineSync

# Copiar dist para o container
docker cp web/dist/. orangehrm-web:/var/www/html/web/dist/

# Copiar arquivos PHP modificados
docker cp src/plugins/orangehrmAttendancePlugin/. orangehrm-web:/var/www/html/src/plugins/orangehrmAttendancePlugin/
docker cp src/plugins/orangehrmPimPlugin/. orangehrm-web:/var/www/html/src/plugins/orangehrmPimPlugin/
docker cp src/plugins/orangehrmRecruitmentPlugin/. orangehrm-web:/var/www/html/src/plugins/orangehrmRecruitmentPlugin/

# Entidade nova com relacao (ex.: formularios): gerar as classes proxy do
# Doctrine -- em prod ele nao gera sozinho e a leitura quebra com
# "Failed opening required .../proxy/__CG__..."
docker exec -u www-data orangehrm-web sh -c "cd /var/www/html && php bin/console orm:generate-proxies"

# Corrigir permissoes + regenerar autoload + limpar cache
docker exec orangehrm-web bash -c "
  chown -R www-data:www-data /var/www/html/web/dist/ &&
  chmod -R 755 /var/www/html/web/dist/ &&
  cd /var/www/html/src && php composer.phar dump-autoload &&
  chown -R www-data:www-data /var/www/html/src/cache/ &&
  rm -rf /var/www/html/src/cache/orangehrm/* /var/www/html/src/cache/doctrine_metadata/* /var/www/html/src/cache/doctrine_queries/*
"
```

### Testes BR (sem banco)

```bash
docker run --rm -v /home/leo/orangehrm-repo:/app -w /app orangehrm/orangehrm:latest \
  php /app/src/vendor/bin/phpunit -c /app/br-customizations/tests/phpunit-nodb.xml
cd src/client && npx jest && npx eslint --ext .js,.vue,.ts src/orangehrmAttendancePlugin
```

Tela nova de Ponto precisa de `menu_configurator` em `ohrm_screen` (em geral
`AttendanceMenuConfigurator`): a barra lateral casa pelo módulo da URL, e sem
ele nenhum item fica ativo e o menu de cima some (aconteceu com todas as telas
BR até a migração 016).

O `ApiRouteContractTest` confere que todo verbo das rotas do plugin de Ponto
chega a um método que o `GenericRestController` executa (PUT exige
`ResourceEndpoint`). Probe que chama o método da API direto não pega isso.

### Credenciais do banco (container orangehrm-db)

- Host: `orangehrm-db`
- User: `orangehrm`
- Pass: `OhrmDb2026!Leo`
- Database: `orangehrm`

### Manutencao (tela de senha nao aparece no Safari)

A tela de re-verificacao de credencial do Maintenance (`/maintenance/purgeEmployee`)
nao renderiza no Safari (incompatibilidade com o bundle Vue/OXD).
Usar Chrome ou Firefox para acessar funcoes de Maintenance.
