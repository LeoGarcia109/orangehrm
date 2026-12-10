# Pendencias - Relatorio de Jornada BR

## Relatorio em branco (2026-07-30) - RESOLVIDO em 2026-08-17

Era a hipotese 2 da lista original. `WorkTimeReportAPI::getAll()` montava
`new EndpointCollectionResult(ArrayModel::class, [[$result]], ...)` com um nivel
de array a mais, serializando como `data: [[{...}]]`. O Vue faz
`this.report = data[0]`, recebia um array em vez do objeto e todos os campos
resolviam para undefined. Como array nao-vazio e truthy, o `v-if="report"`
passava e os cards apareciam vazios. Corrigido para `[$result]`.

Nao tinha nada a ver com permissao nem com o formato do empNumber.

Outros tres bugs da mesma familia (contrato backend/frontend divergente)
foram corrigidos junto:

- Dropdown de empresas do geofence em branco: `oxd-select` renderiza
  `option.label`, e as opcoes eram montadas com `name`.
- PUT do geofence sempre 422: rota injeta `id: 0` e as regras de update nao
  excluiam `CommonParams::PARAMETER_ID`.
- AFD/AFDT com 500: `EndpointResourceResult` recebia um `ParameterBag` na
  posicao do model. Viraram controllers de download (`Controller/File/`).

## Pendente

1. [ ] Traduzir labels do formulario para portugues (ainda em ingles/hardcoded)
2. [ ] Relatorio nao filtra por empresa/unidade (ver Fase 5, item 2)

# Fase 4 - PWA Mobile + Geofence (2026-08-15)

## Entregue

- [x] Pagina mobile `/attendance/mobile` (punch com GPS, historico do dia)
- [x] Backend aceita/persiste latitude/longitude no punch (POST/PUT records)
- [x] GeofenceService (haversine) + endpoint GET/PUT /api/v2/attendance/geofence
- [x] Shell PWA: manifest.webmanifest, sw.js, icones, meta tags iOS/Android
- [x] Migracao 004: permissoes, tela, config defaults, i18n pt_BR

## Pendente (fase 4)

1. [x] Tela admin para gerenciar areas do geofence → feita na Fase 5
      (`/attendance/brGeofence`, por empresa)
2. [ ] Notificacoes push (lembrete de punch out) — exige VAPID keys
3. [x] **Fila offline de punch (2026-08-31, migracao 009).**

      Bater sem sinal guarda a batida no aparelho (`localStorage`) com o
      **horario e o GPS do momento em que o botao foi apertado**, nao os da
      sincronizacao — e essa a batida que de fato aconteceu, e e ela que o
      geofence e a folha precisam ver.

      Descoberta que definiu o desenho: o punch proprio ja recusava qualquer
      horario fora de ±180 segundos do relogio do servidor
      (`MyAttendanceRecordAPI::isCurrantDateTimeValid`), que e justamente o que
      impede o funcionario de escolher o proprio horario. Batida offline nao
      tem como satisfazer isso. Entao aceitar a fila **afrouxa esse controle**,
      e o afrouxamento e explicito:

      - o empregador liga `attendance.br.offline_punch.enabled` (ja ligada);
      - `attendance.br.offline_punch.max_hours` (24h) limita ate onde a batida
        pode ser retroativa; passado isso vira correcao, que pertence ao fluxo
        de retificacao com pedido e aprovacao;
      - batida no futuro alem de 180s de tolerancia e recusada;
      - toda batida que chega por essa via ganha linha propria na trilha
        (`action = 'OFFLINE_SYNC'`).

      A fila esvazia na ordem em que foi criada e para na primeira que nao sai:
      punch-out replicado antes do punch-in seria recusado por nao haver
      registro aberto. Batida que o servidor respondeu recusando sai da fila e
      e reportada na tela, senao travaria todas as seguintes para sempre.

      `OfflinePunchWindow` (7 testes PHP) e `useOfflinePunchQueue`
      (12 testes Jest).

4. [x] Camera/selfie no punch -- feito em 2026-12-10 (migracao 022), junto com
      cerca por pessoa e pendencia para aprovar. Ver FOTO-E-CERCA.md.
5. [ ] Testar instalacao PWA em iOS real (Safari → Adicionar à Tela de Início)
6. [ ] Menu lateral: link para a pagina mobile (opcional; funcionarios
      acessam direto pelo link compartilhado)
7. [x] **Central de notificacoes e justificativa de falta (2026-09-01,
      migracoes 010 e 011).**

      Duas conversas entre RH e funcionario na mesma caixa de entrada.

      **Avisos** — RH publica para a rede, para uma empresa/posto ou para uma
      pessoa. O alcance sobe a arvore como o geofence e o CNPJ, entao aviso
      para a Acacia encontra quem esta nos departamentos abaixo e nao vaza
      para a empresa ao lado. Comunicado pode exigir ciencia: o funcionario
      clica "estou ciente" e fica datado. Leitura e ciencia sao recibos
      separados; so a primeira leitura conta.

      **Faltas** — funcionario envia periodo, motivo, observacao e documento
      (o input usa `capture=environment`, entao no celular abre a camera).
      Atestado e declaracao exigem o documento: sem ele nao ha o que pesar.
      RH aprova ou recusa; recusar exige motivo; decidir duas vezes e
      recusado.

      Telas do RH: `/attendance/brAnnouncements` (publicar + quem leu/deu
      ciencia) e `/attendance/brAbsences` (fila, aprovar/recusar, abrir o
      documento). O download do atestado tem acesso mais estreito que o resto
      do modulo — e informacao de saude de pessoa nomeada.

      O AFD nao foi tocado: ele registra marcacoes, nao ausencias.

      `AnnouncementAudience` (10 testes) e `AbsenceJustificationRules` (15).

### Pendente da caixa de entrada

8. [x] **Assinatura mensal da folha (2026-09-01, migracao 012).**

      O funcionario assina a folha do mes fechado na aba de historico do
      mobile, **confirmando a senha**. Escolha do Leo: so assinar, sem
      contestar; o uso e judicial (segundo ele, dispensa testemunha em
      reclamatoria -- **nao confirmado**, ver ressalva da norma).

      A assinatura e um HMAC sobre os hashes dos registros do mes, na ordem do
      NSR, com o mesmo segredo da 007. Guarda tambem IP e user agent, porque
      "deixaram a sessao aberta" e a primeira coisa que se alega contra uma
      assinatura.

      **Furo encontrado pela propria sonda e corrigido:** a primeira versao
      comparava so os `record_hash` guardados, e um UPDATE direto no banco nao
      mexe nessa coluna -- entao a folha continuava "integra" depois de a
      batida ser alterada, e so quebrava se o fraudador reassinasse o
      registro. Exatamente ao contrario do que importa. Agora o `isIntact()`
      faz as duas verificacoes: cada registro tem de continuar gerando o hash
      guardado (pega o UPDATE cru) **e** o conjunto tem de bater com a
      assinatura (pega a reassinatura). Conferido nos dados reais: as duas
      adulteracoes derrubam a folha.

      Regras: mes tem de estar fechado (assinar mes em curso prenderia uma
      folha que a proxima batida muda); batida em aberto impede assinar;
      assinar duas vezes e recusado.

      `TimesheetSignatureRules`, 23 testes.

### Incidente 2026-09-27: ponto no mobile recusado com "Invalid Parameter"

Duas causas independentes, as duas minhas:

1. **Todo booleano opcional que criei rejeitava a requisicao quando ausente.**
   `notRequiredParamRule` monta `ONE_OF(NotRequired, regra)`: exatamente um
   lado pode passar. `BOOL_VAL` le `null` como `false` e aceita, entao com o
   flag ausente os dois lados passavam e o `ONE_OF` recusava. Derrubava o
   punch (`offlineSync`, que so a fila offline manda) e todas as abas da
   caixa de entrada (`sent`, `queue`, `acknowledge`, `requiresAck`).
   Corrigido no padrao do proprio OrangeHRM: corpo JSON usa `BOOL_TYPE`
   dentro do `notRequiredParamRule`; query string usa `BOOL_VAL` sem ele.
   `BrOptionalFlagValidationTest` roda as regras reais de cada endpoint.

   Minhas sondas testavam os servicos, nunca a camada de validacao da API.

2. **O frontend de 31/08 em diante nunca foi ao ar.** Buildei com
   `vue-cli-service build` direto, que grava em `src/client/dist`; o script
   do projeto (`yarn build`) passa `--dest ../../web/dist`. So o arquivo de
   versao ia para `web/dist`, entao o deploy publicava o JS de 17/08 sem
   erro nenhum. Minha verificacao checava o codigo HTTP das rotas, nao o
   conteudo do bundle. Agora o README manda conferir o JS servido.

### Incidente 2026-09-27 (tarde): "nao autorizado" nas abas novas

As quatro APIs da caixa de entrada foram registradas nas rotas mas nao em
`ohrm_api_permission`, entao o OrangeHRM recusava todo mundo com 403 --
inclusive o Admin. Migracao 013.

Junto, um erro de permissao meu nas migracoes 010 e 012: tratei o papel 2
como Supervisor, e ele e o **ESS -- todo funcionario**. As telas do RH de
Justificativas (com permissao de alterar) e de Assinaturas estavam abertas a
qualquer funcionario. Corrigido: ESS removido, Supervisor (papel 3) incluido.

E um furo que so aparece com as permissoes certas: as mesmas APIs servem a
caixa do funcionario e a fila do RH, e o OrangeHRM autoriza por API e verbo,
nao por `?queue=1`. Liberar leitura ao ESS deixaria qualquer um listar os
atestados de todo mundo. `BrAccessScope` recorta o modo RH pelos
`getAccessibleEntityIds`: Admin ve todos, Supervisor a equipe, ESS ninguem.
Decidir falta de quem voce nao enxerga responde "nao encontrado", igual a id
inexistente. A lista de avisos publicados exige permissao de publicar.

**Nao verificado ponta a ponta com um usuario so-ESS** -- nao existe nenhum
no banco. Testado: a regra de recorte (6 testes) e as permissoes aplicadas.
Criar um funcionario de teste sem papel de Admin e conferir antes de liberar
para a rede.

Dock do mobile: as abas foram para baixo, como barra de navegacao de
celular. `viewport-fit=cover` so na pagina mobile, para o dock respeitar a
barra de gesto do iPhone; as outras paginas continuam com o viewport antigo.

### Incidente 2026-09-27 (noite): card da folha, Avisos e Faltas sem estilo

A pagina mobile usa CSS com escopo (`scoped`), e no Vue esse CSS so alcanca
a **raiz** dos componentes filhos, nunca o que esta dentro deles. Todo o
estilo do card da folha, da aba Avisos e do formulario de Faltas estava no
arquivo da pagina-mae, entao nada disso se aplicava -- o Leo viu o campo de
senha colado no botao. Cada filho agora tem o proprio estilo
(`mobile-timesheet.scss`, `mobile-inbox.scss`, tokens em
`_mobile-tokens.scss`).

O card da folha foi refeito: mostra o mes, o estado e os totais com um botao
"Assinar folha"; a senha so aparece numa etapa de confirmacao que explica o
que esta sendo assinado. `MobileTimesheet.spec.js`, 9 testes.

Conferido com foto (Chromium em largura de iPhone, HTML real dos componentes
gerado pelo Jest + CSS compilado). A foto pegou um defeito que o teste nao
pegaria: os campos de Faltas vazavam do card (faltava `box-sizing:
border-box`), e o texto a 13,6px faria o iPhone dar zoom ao tocar -- agora 16px.

### Pendente da assinatura da folha

12. [ ] **Ninguem avisa o funcionario que a folha abriu para assinatura.** Ele
      precisa entrar na aba de historico. Resolver junto com push (fase 4,
      item 2) ou publicando um comunicado automatico no dia 1.

13. [ ] **Folha quebrada nao notifica ninguem.** A tela do RH mostra, mas so
      quem abrir vai ver. Vale um alerta quando `broken > 0`.

9. [ ] **Notificacao de aviso novo so aparece ao abrir o app.** Sem push
      (item 2 desta fase), o funcionario precisa entrar para ver. O contador
      de ciencia pendente ja carrega junto com a tela de ponto.

10. [ ] **Comunicado nao pode ser editado nem removido depois de publicado.**
      Falta decidir se apagar deve existir, e o que acontece com os recibos.

11. [ ] **`ESocialEventAPI` tem o bug de formato do `data[[...]]`.** Passa
      `[$events]` para o `EndpointCollectionResult`, entao a lista inteira
      vira um unico item — a mesma familia do bug do relatorio de jornada,
      corrigido na af80ca24d. Nao mexi porque o e-Social nao esta implantado
      e nao teria como conferir; corrigir junto com o P3 item 13.

# Fase 5 - Multi-empresa (2026-08-15)

## Entregue

- [x] CNPJ/CEI por unidade da estrutura organizacional (colunas em ohrm_subunit
      + campos nos dialogos SaveOrgUnit/EditOrgUnit)
- [x] Tabela ohrm_attendance_geofence_location (locais por unidade;
      subunit_id NULL = conjunto padrao/fallback)
- [x] GeofenceService reescrito: getLocationsForScope/replaceLocationsForScope/
      validateForEmployee (locais da unidade do funcionario que bate ponto)
- [x] GeofenceConfigurationAPI v2: GET ?subunitId= / PUT com upsert+delete
      por escopo; JSON antigo migrado para a tabela
- [x] Tela admin /attendance/brGeofence + item de menu (Admin only)
- [x] EmployerResolverService: AFD/AFDT/e-Social/comprovante usam o CNPJ da
      unidade do funcionario (fallback: tax_id da organizacao)
- [x] Migracao 005_multi_company.sql (idempotente)

## Pendente (fase 5 / proximas)

1. [ ] Cadastro em massa de empresas/funcionarios por CNPJ (importacao CSV?)
2. [ ] Relatorio de jornada agrupado por empresa (o brWorkTimeReport atual
      nao filtra por unidade)
3. [ ] AFD multi-empresa: exportar um arquivo por CNPJ em lote (hoje o
      cabecalho por unidade vale apenas para exportacao por funcionario)
4. [x] Selfie/camera no punch (2026-12-10, migracao 022, FOTO-E-CERCA.md)
5. [ ] Fila offline de punch (pendente da fase 4)

# Roadmap de conformidade (2026-08-17)

Levantado consultando o banco e o codigo, nao a documentacao.

Premissas confirmadas com o Leo:
- A raiz "Grupo HRR" nao tem funcionarios; ela so agrupa as ~30 empresas, e o
  CNPJ vive em cada unidade filha. Logo NAO faz sentido preencher CNPJ na raiz.
- Funcionario unico atual e de teste; PIS vazio nao e problema hoje.
- **Geofence sera obrigatorio para as empresas selecionadas**, bloqueando o
  ponto fora do raio. Esse requisito nao e atendido hoje (bloco P0 abaixo).

## P0 - Geofence por empresa - FEITO (2026-08-17, migracao 006)

1. [x] Flag `ohrm_subunit.geofence_required` por unidade; a chave global
      `attendance.br.geofence.enabled` vira chave-mestra.
2. [x] Fail-closed: empresa que exige geofence sem local cadastrado RECUSA o
      ponto (antes liberava em silencio).
3. [x] Funcionario sem unidade e recusado (`missing_subunit`).
4. [x] Resolucao sobe a arvore (departamento -> empresa -> raiz); o conjunto
      padrao (`subunit_id NULL`) saiu da validacao.
5. [x] Tela: switch "Exigir geofence nesta empresa" + aviso quando marcada sem
      local cadastrado.

## P1 - Inviolabilidade dos registros - FEITO (2026-08-28, migracao 007)

6. [x] **Segredo criado.** `attendance.br.signature_secret` agora existe em
      `hs_hr_config`, gerado com `SHA2(RANDOM_BYTES(64), 256)` pela migracao
      007 (idempotente: nao sobrescreve um segredo ja existente).
      O fallback derivado do hostname foi **removido** — ele deixava o codigo
      assinar com uma chave publica e trocava sozinho a cada deploy. Sem o
      segredo o servico agora recusa assinar
      (`AttendanceServiceException::signatureSecretNotConfigured`).
      O hash passou de `sha256(campos|segredo)` para
      `hash_hmac('sha256', campos, segredo)`.

5. [x] **Assinatura roda no fluxo de punch.** `AttendanceDao::savePunchRecord`
      assina o registro quando ele fica final (`isSignable`: state
      `PUNCHED OUT` **e** `punch_out_utc_time` preenchido). Registro ainda
      aberto nao e assinado — na mesma linha ficam as duas batidas, e assinar
      antes marcaria o proprio punch-out como adulteracao.

      Diferente do audit log, **nao e best-effort**: se o segredo sumir, o
      punch-out falha em vez de gravar um registro sem prova de
      inviolabilidade. Decisao consciente, mesma politica fail-closed do P0.

      Verificado contra o banco real (dentro de transacao revertida): punch-in
      nao assina; punch-out assina; `UPDATE` direto no `punch_out_utc_time`
      derruba a verificacao para `VIOLATED`; sem a chave, recusa.

      Testes: `RecordSignatureTest`, 12 casos sobre o hash e a regra de quando
      assinar, sem banco.

### Pendente do P1

- [ ] **Reassinar os 5 registros existentes** (`backfill_signatures.php`).
      O registro 1 tem hash gerado antes da 007, com a chave derivada do
      hostname e o algoritmo antigo: ele **nao prova nada** e nunca vai
      conferir. Os outros 4 estao com `record_hash` NULL. Precisa descartar o
      hash antigo e reassinar os 5 — sao registros do usuario de teste.

- [ ] **Registro que fica aberto nunca e assinado.** Se o funcionario esquece
      o punch-out, a linha fica sem hash ate ser fechada. O
      `verifyPeriod` reporta isso como `unsigned`, mas ninguem olha.
      -> Avaliar alerta ou fechamento automatico.

## P2 - Antes de cadastrar as empresas reais - PARCIAL (2026-08-28)

7. [x] **CNPJ validado no cadastro e exigido na exportacao.**
      `Rules::CNPJ` (do Respect\Validation, que ja vinha no projeto) passou a
      valer no `SubunitAPI`: CNPJ com digito trocado ou `00.000.000/0000-00` e
      recusado ao salvar a unidade. String vazia continua limpando o campo.

      Achado no caminho: **`EmployerResolverService` nao subia a arvore.** Ele
      so olhava a lotacao imediata do funcionario, entao funcionario em
      departamento abaixo da empresa nao encontrava CNPJ nenhum e caia no
      `tax_id` da raiz -- que e NULL por decisao. Agora sobe a cadeia como o
      geofence, parando na unidade mais proxima que declarou CNPJ. A subida
      virou `SubunitChainTrait`, compartilhado com o `GeofenceService`, para os
      dois nunca discordarem sobre a qual empresa o funcionario pertence.

      CNPJ invalido e tratado como ausente e **nao** sobe para a empresa acima:
      arquivar o funcionario sob a empresa errada e pior do que recusar.

8. [x] **PIS/NIS exigido na exportacao.** `Rules::PIS` no
      `EmployeePersonalDetailAPI` recusa digito verificador errado. O AFD/AFDT
      recusa exportar quando o funcionario nao tem PIS valido, nomeando quem
      esta pendente. O fallback para "Other Id" continua, mas so quando o que
      esta la e mesmo um PIS -- numero de cracha nao entra mais no arquivo.

      **Consequencia imediata:** o AFD nao gera enquanto o funcionario de teste
      estiver sem PIS e sem lotacao. Era esse o ponto: antes gerava um arquivo
      com `000000000000` que so seria recusado pelo auditor.

      Guardas em `BrExportGuard`, 9 testes; validadores em
      `Core\Utility\BrazilianDocument`, 18 testes.

### Pendente do P2

9. [ ] **Cadastro em massa das ~30 empresas** (ver Fase 5, item 1).

10. [ ] **Campo de PIS aceita 12 caracteres, entao PIS pontuado
      (`120.64487.89-3`, 14 caracteres) e recusado pelo tamanho antes de chegar
      na validacao.** So digitos funciona. Avaliar aumentar o limite ou
      normalizar na tela.

11. [ ] **e-Social e comprovante de punch nao tem essas guardas.** Usam o mesmo
      `EmployerResolverService` (entao ja subem a arvore), mas ainda formatam
      zeros quando falta CNPJ/PIS. Fazer quando o e-Social for implantado
      (P3, item 13).

## P3 - Limpeza e documentacao - QUASE FECHADO (2026-08-28, migracao 008)

10. [x] **`NsrService` removido.** Era codigo morto: o NSR real sempre saiu de
      `AttendanceDao::getNextNsr()` com `SELECT ... FOR UPDATE`, e ninguem
      chamava o servico.

11. [x] **Batida por terceiro agora exige justificativa.**
      Achado ao investigar: nao era o geofence do admin sendo validado -- o
      `isGeofenceApplicable()` ja limitava a validacao a batidas proprias.
      O problema era outro e maior: **a batida por terceiro pulava o geofence
      por completo**, e era a unica rota em volta de uma cerca que a empresa
      tornou obrigatoria.

      Nao da para validar a cerca nesse caso: as coordenadas sao de quem opera
      a tela, nao do trabalhador. Entao a batida continua permitida (esquecer
      de bater tem de ser corrigivel) mas, em empresa que exige geofence,
      precisa de motivo com pelo menos 5 caracteres.

      A justificativa vira uma linha propria na trilha
      (`action = 'PROXY_PUNCH'`, migracao 008), para o desvio ser consultavel
      e nao apenas dedutivel de `changed_by <> employee_id`.

      `ProxyPunchGuard`, 7 testes. Conferido contra os dados reais: na Acacia
      recusa sem motivo e aceita com; no Grupo HRR, que nao exige, nada muda.

12. [x] **Norma uniformizada em "Portaria SEPRT 673/2021"** (escolha do Leo).
      Os layouts de arquivo continuam citados como herdados da Portaria
      1.510/2009 (AFD, Anexo I; AFDT, Anexo II), que e de onde o formato vem.

      **Continua pendente de confirmacao com contador/juridico.** A busca web
      falhou no ambiente, entao a citacao nao foi verificada em fonte oficial;
      foi so uniformizada para o codigo parar de dizer tres coisas diferentes.
      Ressalva registrada no README. Nada de comportamento depende disso.

### Corrigido de passagem (2026-08-31)

14. [x] **A trilha de auditoria nunca gravava o autor.**
      `AttendanceDao::getCurrentEmpNumber()` chamava um
      `Services::getContainer()` estatico que nao existe, dentro de um
      `catch (\Throwable)` — entao toda linha CREATE/UPDATE era gravada com
      `changed_by_emp_number` NULL, em silencio. As duas linhas que existiam
      no banco estavam assim.

      Passou a usar o `AuthUserTrait`, que e o idioma que o resto do codigo ja
      usa. Conferido: agora grava `changed_by_emp_number = 1`.

      Isso importa para o P3 item 11: a justificativa da batida por terceiro
      so vale como prova se der para dizer quem bateu.

### Pendente do P3

13. [ ] **e-Social nao implantado** (`ohrm_br_esocial_config` vazio). O gerador
      S-1200/S-1210 existe; falta configuracao e processo.

## Consequencia operacional a decidir

Com geofence exigindo coordenadas, batida sem GPS e recusada
(`missing_coordinates`). A tela desktop padrao (`/attendance/punchIn`) nao envia
coordenadas, entao funcionarios de empresa com geofence terao de usar a pagina
mobile (`/attendance/mobile`). Confirmar que e o fluxo desejado.

# Formularios - provas e pesquisas (2026-09-27, migracoes 014 e 015)

## Entregue

- [x] Construtor do RH (desktop): 7 tipos de bloco, imagem, video do YouTube,
      reordenar/duplicar/excluir, pre-visualizar sem gabarito, publicar com a
      recusa apontando o bloco ("Bloco N: ..."), encerrar, duplicar.
- [x] Resposta pelo mobile (aba Provas, com contador) e pelo desktop (Meus
      formularios), rascunho no aparelho, confirmacao antes de enviar.
- [x] Correcao automatica, correcao manual de texto, nova tentativa, resultados
      e CSV. Pesquisa anonima sem nada que ligue a pessoa a resposta.
- [x] Aviso com botao Responder; modelos prontos para postos.
- [x] Testes: PHPUnit (regras puras, validacao das APIs, contrato das rotas),
      Jest (FormFiller, aba, construtor, lista, resultados), probes no banco
      real com rollback, e ponta a ponta pelo GenericRestController (15/15).
- [x] Publicados para o Leo testar (funcionario 1, prazo 27/10/2026): a prova
      de seguranca (form 57) e a autoavaliacao (form 56).

### Incidente encontrado de passagem: aprovar/recusar falta dava 501

O `GenericRestController` so executa PUT em quem implementa `ResourceEndpoint`;
o `AbsenceJustificationAPI` so implementava `CollectionEndpoint`, entao todo
clique em aprovar/recusar respondia "Not Implemented". Passou porque o probe
chamava `update()` direto. Corrigido, e o `ApiRouteContractTest` agora confere
o contrato de todas as rotas do plugin.

### Pendente dos formularios

- [ ] Conferir com um usuario so ESS (nao ha nenhum no banco).
- [ ] Revisao do conteudo dos modelos pelo RH/seguranca; colar o video de
      treinamento no bloco "Antes de comecar" da prova.
- [ ] Fora da primeira versao (decidido): montar pelo celular, arrastar e
      soltar, secoes e ramificacao, imagem nas opcoes, ponto parcial na
      multipla, Supervisor criando/corrigindo, fila offline de respostas, push.
- [x] Traducoes `general.*` do pt_BR trocadas na instalacao (ex.: "No, Cancel"
      aparece como "Gestao de Usuarios", `general.date` como "Segunda-feira").
      Causa: `i18n/pt_br_translations.sql` gravava por id numerico. Corrigido
      pela `i18n/015_fix_shifted_pt_br_translations.sql` (74 linhas, 27/09/2026);
      a base agora casa por grupo + `unit_id` e so insere.

# Perfil comportamental - Big Five + DISC (2026-09-27, migracao 017)

## Entregue

- [x] Inventarios (IPIP-50 com a traducao brasileira do IPIP; DISC proprio),
      calculo 0-100 com invertidas, estilos DISC, faixas descritivas.
- [x] Link publico do candidato (token de uso unico, 7 dias, so o hash no banco),
      consentimento LGPD com data e IP real, paginas salvas no servidor.
- [x] Candidatura pela pagina publica de vagas leva direto ao questionario
      (verificado por HTTP real, com CSRF e curriculo).
- [x] Convites para funcionarios pela aba Provas; telas do RH (lista, novo convite,
      WhatsApp, novo link, cancelar, perfil com aviso legal).
- [x] Contratacao liga o perfil ao funcionario criado (verificado pela API nativa).
- [x] Menu "Formularios" na barra lateral; menu de cima de volta nas telas BR (016).

### Corrigido de passagem

- IP de evidencia (auditoria do ponto, assinatura da folha) gravava o da bridge do
  Docker (172.24.0.1). `ClientIp` resolve pelo cabecalho da Cloudflare, so vindo do proxy.

### Pendente / proximos ciclos

- [x] D e E: perfil do cargo e comparacao de aderencia (migracao 018, secao abaixo).
- [ ] Revisao das 24 frases do DISC pelo RH.
- [ ] Redirecionamentos do Recrutamento nativo saem com http:// atras do proxy
      (inclusive o sucesso nativo); a Cloudflare corrige para https, mas vale
      configurar trusted proxies no Symfony.
- [ ] Conferir com um usuario so ESS.

# Perfil do cargo e aderencia (2026-09-27, migracao 018)

## Entregue

- [x] Perfil ideal por cargo nativo: faixa e importancia dos 9 fatores, competencias
      com nivel minimo, peso comportamental x competencias.
- [x] Sugestao das faixas a partir de funcionarios de referencia (media +- 1 DP).
- [x] Comparar perfis: ate 20 pessoas (candidatos e funcionarios, filtro por vaga,
      empresa e nome), radar sobreposto com a faixa do cargo, ranking com tabela fator
      por fator e notas de competencia, duelo X x Y em barras de RPG, PDF.
- [x] Atalho "Comparar selecionados" em Perfis comportamentais.
- [x] Contratacao leva as notas de competencia do candidato ao funcionario.
- [x] Verificado: 5 APIs pela GenericRestController (14/14), servico (22/22), menu das
      3 telas, fotos com dados reais e PDFs (radar e duelo em retrato, tabela em
      paisagem).

### Pendente / proximos ciclos

- [ ] Nota de competencia vinda de uma prova dos Formularios.
- [ ] Historico de comparacoes salvas.
- [ ] Perfis de cargo prontos por ramo (posto, clinica).
- [ ] Media da equipe de uma empresa como serie no radar.
- [ ] Cadastrar os cargos reais em Admin -> Cargos (hoje nao ha nenhum).

## Escalas e regra de ponto (migracao 021, 2026-12-10)

- [x] Escala por pessoa com historico: 12x36 com fase, por dia da semana, noturna, nao registra.
- [x] As 50 escalas da Solides e a escala de 258 dos 271 ativos (carga por CPF; fase do PDF de dezembro).
- [x] Regra de ponto configuravel: 20 a 19, tolerancia 5 min, noturna ficta, jornada maxima, BH 6 meses, HE desligada.
- [x] Apuracao pela escala no banco de horas e no relatorio de jornada (conferida contra o espelho da Solides).
- [x] Inconsistencias: as 6 da Solides + jornada maxima, entrada sem saida, 12x36 sem fase.
- [x] Telas Escalas, Regra de ponto e Inconsistencias (Admin e RH).

### Pendente

- [ ] Alerta diario de inconsistencias por e-mail a gestores e RH.
- [ ] Importar o saldo do banco de horas por competencia na vespera da troca.
- [ ] Motivos de ajuste (abono, folga, compensacao, falta justificada abonada/nao abonada...).
- [ ] Regra do saldo vencido (pagar, zerar, compensar) - pergunta ao RH.
- [ ] Fechamento/trava do periodo.
- [ ] Feriados municipais e estaduais por posto.
