# Acesso, PIN, ponto do posto e onboarding

Desenho aprovado pelo Leandro em 10/12/2026. É construído e publicado por fases,
e cada fase tem a sua migração (025 em diante, cada uma com o `_desfaz`).

**Regra de fundo:** o RH nunca sabe nem digita a senha ou o PIN de ninguém, e
nada pode permitir que a empresa bata o ponto pelo funcionário (ver também
[BATIDA-SO-DO-FUNCIONARIO.md](BATIDA-SO-DO-FUNCIONARIO.md)).

## Decisões

| # | Decisão | Por quê |
|---|---|---|
| 1 | **Link de cadastro** por pessoa: token de 32 bytes, e o banco guarda só o SHA-256 (como o link do perfil comportamental). Vale 7 dias e serve uma vez. Gerar outro invalida o anterior. | O link é a única credencial da pessoa até ela ter senha; um link vazado do banco não funciona. |
| 2 | A página do link é **pública** (`PublicControllerInterface`, como `/recruitmentApply/assessment`). Toda falha (expirado, usado, revogado ou inexistente) responde igual. | O link não deve dar pistas para quem tenta adivinhar. |
| 3 | A pessoa prova que é ela com **CPF + data de nascimento** da ficha. Dez erros invalidam o link. | São dados que o RH já tem, e o link sozinho não basta se for encaminhado. |
| 4 | **Usuário = CPF** (só números) em `ohrm_user.user_name`, papel ESS. O login do app é CPF + senha, na tela de login de sempre. | Nenhuma tela de login nova. Quem já tem usuário (RH e Admin) continua com o nome atual; o link só troca a senha. |
| 5 | A senha segue a política do Orange que já está ligada (8+ caracteres, maiúscula, minúscula, número e símbolo), validada no servidor com o serviço do próprio Orange. | Senha fraca faz o Orange forçar a troca no login. Afrouxar a política é decisão do Leandro. |
| 6 | **PIN de 6 números**, guardado só como hash (bcrypt, `ohrm_br_punch_pin`). Recusa sequências e repetições (`123456`, `654321`, `000000`, `112233`…) e o próprio dia e mês de nascimento. | — |
| 7 | **PIN em toda batida**, no celular, no computador e no quiosque. 5 erros seguidos travam a batida por 15 minutos. Cada erro e cada trava ficam em `ohrm_br_access_event`. Os números são configuráveis. | "Pegaram meu celular desbloqueado" deixa de valer. |
| 8 | Quem tem usuário e ainda não tem PIN **não bate** quando o PIN é obrigatório (`attendance.br.pin.required`, ligado). Esses criam o PIN pelo link. | É a regra 7 sem exceção. Na publicação, os 5 usuários que existem são RH e Admin, e o ponto no Orange ainda não está em uso (5 batidas no banco). |
| 9 | **Selfie de referência** feita na página do link. Vai para a foto da ficha (`hs_hr_emp_picture`) e fica guardada com hash em `ohrm_br_access_event`. | Serve para conferir com as fotos das batidas (022). |
| 10 | **Envio do link:** botões "Copiar link", "Enviar pelo WhatsApp" (`wa.me` com o celular da ficha e a mensagem pronta) e "Enviar por e-mail" (`mailto:` com o e-mail da ficha). Envio automático (SMTP ou WhatsApp da empresa) fica como ponto de extensão, **desligado** (`attendance.br.access.auto_send = desligado`). | O Orange não tem SMTP, e o WhatsApp da empresa não está ligado. |
| 11 | **Esqueceu a senha ou o PIN:** o RH gera um link novo, com o mesmo fluxo; a pessoa refaz a senha e o PIN. | O RH nunca vê nem digita nada. |
| 12 | **Ponto do posto** (fase 2): o RH ou o Admin registra o computador uma vez. O aparelho guarda um token que o banco tem só em hash, e a lista de aparelhos permite revogar. O aparelho conta como dentro da cerca do posto. | O computador não tem GPS confiável. O que prova a presença é o aparelho no posto, a foto e o PIN. |
| 13 | **Quiosque:** CPF + PIN, depois a foto pela webcam, depois a batida pelo mesmo caminho da batida do próprio funcionário (relógio, trilha, foto), com a fonte "computador do posto X". Ninguém fica logado, e a tela volta sozinha ao início. Pelo quiosque também dá para pedir correção. | — |
| 14 | **Onboarding** (fase 3): o mesmo link, para admitido sem ficha completa, abre boas-vindas, ficha, documentos (o RH escolhe quais são obrigatórios), senha e PIN. O RH aprova ou recusa ficha e documentos, com motivo. Os documentos vão para os anexos da ficha (`hs_hr_emp_attachment`) e os avisos para a caixa de avisos. | Substitui o Onboard da Sólides Colaborador. |

## Fases

1. **Acesso de quem já tem ficha:**
   - link de cadastro (um por pessoa, ou em lote por posto) e situação de cada um;
   - página pública: CPF + nascimento, depois senha, PIN e selfie;
   - usuário ESS criado ou senha trocada;
   - PIN em toda batida, com trava, nas batidas do celular e do computador.
   - Migração 025.
2. **Ponto do posto:**
   - registro e revogação de aparelhos;
   - quiosque com CPF + PIN + webcam;
   - pedido de correção pelo quiosque.
   - Migração 026.
3. **Onboarding:**
   - ficha e documentos pelo celular;
   - o RH escolhe os obrigatórios;
   - aprovação ou recusa com motivo, e a pessoa reenvia;
   - só a ficha aprovada vale.
   - Migração 027.
   - Os textos do Onboard da Sólides entram quando o agente local mandar; até lá, os textos são provisórios.

## Situações na tela do RH

| Situação | Quando |
|---|---|
| Sem link | Nenhum link ativo e sem usuário |
| Link enviado (expira em …) | Link ativo, ainda não usado |
| Cadastrado | Tem usuário e PIN |
| Travado | PIN travado agora (até …) |
| Link vencido | O último link expirou sem uso |

## Tabelas (fase 1)

- `ohrm_br_access_link`: o link. Campos: `emp_number`, `token_hash`, `purpose` (CADASTRO ou REDEFINIR), `expires_at`, `used_at`, `revoked_at`, `created_by_emp_number`, `failed_checks`.
- `ohrm_br_punch_pin`: o PIN. Campos: `emp_number`, `pin_hash`, `failed_count`, `locked_until`, `set_at`.
- `ohrm_br_access_event`: a trilha de acesso (LINK_GERADO, LINK_REVOGADO, LINK_ABERTO, CONFERENCIA_ERRADA, CADASTRO_CONCLUIDO, PIN_ERRADO, PIN_TRAVADO, PIN_OK_DEPOIS_DE_ERRO). Não grava senha, PIN nem token.
- Configuração em `hs_hr_config`:
  - `attendance.br.pin.required`
  - `attendance.br.pin.max_failures` (5)
  - `attendance.br.pin.lock_minutes` (15)
  - `attendance.br.access.link_days` (7)
  - `attendance.br.access.auto_send` (desligado)

## O que foi construído (publicado em 10/12/2026)

### Fase 1: acesso e PIN (migração 025)

- **Ponto › Acesso ao app** (`/attendance/brAccess`, só para Admin e RH):
  - lista os ativos com a situação, com filtro por posto, nome e situação;
  - "Gerar link" para uma pessoa, ou "Gerar links do posto" para quem ainda não tem acesso nem link ativo;
  - "Link para refazer" para quem já tem acesso;
  - "Cancelar link".
- **O link aparece só na hora em que é gerado**, porque o banco guarda só o hash. Junto vêm "Copiar link", "WhatsApp" (`wa.me` com a mensagem pronta) e "E-mail" (`mailto:`). Para mandar de novo, gera-se outro.
- **Página do link** (`/attendance/brAcesso/{token}`, pública), em quatro passos:
  1. CPF + nascimento;
  2. senha, conferida pela política do Orange no servidor;
  3. PIN, conferido pelas regras de `PinRules`;
  4. selfie pela câmera.

  O usuário é criado como ESS com o CPF de nome; quem já tem usuário só troca a senha. A selfie vai para a foto da ficha.
- **PIN em toda batida:**
  - celular e computador pedem o PIN antes da foto;
  - o servidor confere em `MyAttendanceRecordAPI`;
  - na batida offline, o PIN digitado fica na fila do aparelho até sincronizar.
- **Peças:** `AccessService`, `PunchPinService`, `PinRules`, `AccessRules`, `AccessLinkAPI`, `AccessPublic*Controller`, `PunchPinPad.vue`, `BrAccess.vue`, `AccessPublic.vue`.

### Fase 2: ponto do posto (migração 026)

- **Ponto › Ponto do posto** (`/attendance/brKioskDevices`, Admin e RH):
  - no computador do posto, escolher o posto e "Registrar este computador";
  - o token fica no `localStorage` do navegador;
  - a lista de aparelhos mostra o último uso e tem "Revogar".
- **Quiosque** (`/attendance/brQuiosque`, público):
  - o aparelho se identifica pelo cabeçalho `X-Br-Kiosk`;
  - para bater: CPF → PIN → webcam → batida;
  - a hora é a do servidor, e a batida é entrada ou saída conforme a última batida aberta;
  - a batida passa pela regra da cerca com as coordenadas da cerca do posto do aparelho;
  - quem bate em outro posto cai em pendência "Fora da cerca", como na 022;
  - a trilha registra `KIOSK` com o aparelho e o posto;
  - a tela volta ao início em 6 s depois da batida e em 45 s sem uso.
- **Pedido de correção no quiosque:** CPF → PIN → escolher uma das 10 últimas batidas ou "esqueci de bater" → horário e motivo. Usa o mesmo serviço do app (`PunchCorrectionRequestService`) e avisa o RH.
- CPF inexistente responde "CPF ou PIN errado", igual a PIN errado. Assim o quiosque não serve para consultar CPF.

### Fase 3: admissão (migração 027)

- **Link de admissão:** botão "Link de admissão" em Acesso ao app.
  - Basta o CPF na ficha.
  - Se a ficha não tem nascimento, a pessoa se identifica só pelo CPF.
  - O link vale até o RH aprovar a ficha ou até vencer.
- **Página do link**, com boas-vindas e três abas:
  1. **Ficha:** os campos da seção B da Sólides, com os obrigatórios marcados.
  2. **Documentos:** foto ou PDF, até 8 MB, gravados em `hs_hr_emp_attachment` com a descrição "Admissão: … (aguardando RH)".
  3. **Senha e PIN:** o mesmo fluxo da fase 1; a selfie vira a foto da ficha.

  "Enviar tudo para o RH" confere os campos obrigatórios, os documentos obrigatórios e se a senha e o PIN foram criados, e avisa RH e Admin.
- **Ponto › Admissões** (`/attendance/brOnboarding`, Admin e RH):
  - lista as admissões;
  - abre a ficha e os documentos ("Ver" abre o anexo da ficha);
  - aprova ou recusa cada documento, e a recusa pede motivo;
  - "Devolver para corrigir" pede motivo, e a pessoa corrige pelo mesmo link;
  - "Aprovar a ficha" só fica liberado com todos os documentos obrigatórios aprovados.
  - A aba "Documentos e textos" define quais documentos são obrigatórios e os textos de boas-vindas e final.
- **Na aprovação:**
  - vão para a ficha do Orange: nascimento, gênero, estado civil, endereço, RG, PIS, CNH, reservista, celular, telefone e e-mail;
  - o contato de emergência entra nos contatos da ficha;
  - o restante (pai e mãe, escolaridade, título, CTPS, banco, filhos, raça/etnia, PcD) fica na admissão aprovada (`ohrm_br_onboarding.data`);
  - o link morre;
  - a pessoa recebe aviso na caixa de avisos.
- Ninguém aprova a própria admissão.
- **Textos:** provisórios até o agente local mandar os textos do Onboard da Sólides. Trocar em Admissões › Documentos e textos, sem código.

### Ajuste com o Onboard da Sólides (migração 028, 10/12/2026)

Fonte: `docs/rh/onboard-solides.md` no ERP.

- **Textos de boas-vindas e final:** os exatos da Sólides. A linha solta do link da PF virou "Certidão de antecedentes criminais (emitir em: https://servicos.pf.gov.br/epol-sinic-publico/)". O RH continua editando na tela.
- **Documentos:** os 7 da Sólides com títulos legíveis (sem ";" e com acentos), mais a certidão de antecedentes (com o link) e "CNH (motorista)" como item opcional.
  - **Nenhum é obrigatório**, como na Sólides; o RH muda em Admissões › Documentos e textos.
  - Cada documento tem uma descrição curta (o que mandar, onde tirar), também editável.
  - A foto 3x4 é a selfie do cadastro.
- **Formulário:** os campos e as listas da seção 3, na mesma ordem:
  - **Listas:** saudação, gênero (7 opções), estado civil (6), escolaridade (21), raça/etnia (6).
  - **Caixas de marcar:** PcD, com o tipo de deficiência; estrangeiro.
  - **Endereço** com país.
  - **Contatos:** e-mail corporativo; o contato de emergência tem nome, parentesco e telefone.
  - **Documentos:** CNPJ, RG com expedição e órgão, título com zona e seção, CTPS com número e série, banco, agência e conta.
  - **Obrigatórios como na Sólides:** nome, e-mail, nascimento, gênero e escolaridade; o CPF vem da ficha.
  - **Departamento e cargo** não aparecem para a pessoa: vêm da ficha.
  - **Nome, e-mail e nascimento** chegam preenchidos com o que a ficha já tem.
  - **Na aprovação**, o nome só muda na ficha se a pessoa o corrigiu.
  - **E-mail corporativo** vai para `emp_work_email`.
  - **Gênero:** só Masculino e Feminino viram o gênero do Orange; as outras opções ficam na admissão.
- **Termo de privacidade:** texto provisório sobre a LGPD, editável pelo RH. Enviar sem marcar "Aceito" é recusado. A admissão guarda quando foi o aceite (`privacy_accepted_at`) e o SHA-256 do texto aceito, e a tela do RH mostra "Termo de privacidade aceito em …".
- **Escolaridade:** a transcrição confirma 14 das 21 opções. As outras 7 (Tecnólogo, MBA cursando, Mestrado cursando e incompleto, Doutorado cursando e incompleto, Pós-doutorado) completam a lista e precisam ser conferidas com a Sólides.
- **Fora desta fase** (estão com o Leandro): link genérico por posto, documentos para assinar, checklist de contratação e aprovação campo a campo de alteração cadastral.
- **Teste na API real** (dados apagados depois):
  - o estado traz os textos novos, os 9 documentos não obrigatórios, a descrição com o link da PF, os 5 obrigatórios e as 21 opções de escolaridade;
  - enviar sem aceite é recusado, e com aceite e a ficha vazia lista os 5 campos que faltam;
  - preencher, criar senha e PIN e enviar grava o aceite com o hash;
  - a aprovação do RH grava nome corrigido, nascimento, gênero, estado civil, e-mail e e-mail corporativo na ficha;
  - salvar a configuração com descrição e termo funciona;
  - apagar a configuração volta ao padrão.

## Testes da publicação (10/12/2026, dados de teste apagados depois)

Todos pela API real, com funcionários de teste.

| Fase | Teste | Resultado |
|---|---|---|
| 1 | Link sem CPF ou sem nascimento na ficha | recusado com o que falta |
| 1 | Gerar o link duas vezes | o primeiro passa a dar 404 |
| 1 | CPF errado | 400; a trilha registra `CONFERENCIA_ERRADA` |
| 1 | Senha fraca | 400 com as regras do Orange |
| 1 | PIN `123456` ou o nascimento | 400 |
| 1 | Sem selfie | 400 |
| 1 | Cadastro completo | usuário = CPF, foto na ficha, link morto |
| 1 | Login com CPF + senha | entra |
| 1 | Batida sem PIN | 400 |
| 1 | 5 PINs errados | trava por 15 min, com trilha |
| 1 | PIN certo durante a trava | recusado |
| 1 | PIN certo depois da trava | bate e zera os erros |
| 1 | Link de redefinir | a senha antiga deixa de entrar e a nova entra |
| 1 | ESS na tela e na API de acesso | 403 |
| 2 | Quiosque sem token ou com aparelho revogado | 404 |
| 2 | CPF inexistente | "CPF ou PIN errado" |
| 2 | PIN errado | conta erro |
| 2 | Entrada no posto da pessoa | normal |
| 2 | Saída no computador de outro posto | pendência `FORA_DA_CERCA` |
| 2 | Pedido de correção pelo quiosque | criado |
| 2 | Trilha da batida | `KIOSK` com a foto |
| 3 | Link de admissão sem nascimento | aceito; conferência só pelo CPF |
| 3 | Enviar sem documentos ou sem senha | recusado com o que falta |
| 3 | Arquivo `.txt` | recusado |
| 3 | Editar depois de enviar | recusado |
| 3 | RH recusa um documento sem motivo | 400 |
| 3 | Recusa com motivo e devolve | a pessoa vê o motivo e reenvia |
| 3 | Envio novo do mesmo documento | o anterior fica "substituído por envio novo" |
| 3 | Aprovar a ficha com documento pendente | 400 |
| 3 | Aprovar com tudo aprovado | campos na ficha, contato de emergência, link morto, aviso |
| 3 | O RH abre o anexo | `application/pdf` |

Os 573 testes BR do PHP passaram, 29 deles de `PinRules`, `AccessRules` e `OnboardingRules`.

## Decisões do Leandro de 11/12/2026 (migração 029)

- **Senha do app:** mínimo de 8 caracteres, com pelo menos uma letra e um número, sem exigir maiúscula nem símbolo (`AppPasswordRules`).
  - Vale **só para os funcionários (ESS) que se cadastraram pelo link**.
  - O login confere isso em `LocalAuthProvider`: usuário ESS com o evento `CADASTRO_CONCLUIDO` usa a regra do app.
  - RH e Admin seguem a política do Orange, inclusive quando refazem a senha pelo link.
  - Se um desses funcionários trocar a senha pela tela do próprio Orange (Meu perfil › Alterar senha), essa tela ainda pede a política completa. Ficou pendente.
- **Batida sem internet:**
  - Ao criar o PIN, o servidor guarda K = PBKDF2(PIN). O celular recebe só o sal e o SHA-256 de K.
  - Sem sinal, o celular deriva K do PIN digitado, confere, e manda HMAC(K, "pessoa|data hora|fuso|entrada ou saída") no lugar do PIN. O servidor refaz o cálculo.
  - O celular nunca guarda o PIN nem K.
  - No celular, 5 erros travam por 15 minutos.
  - Quem nunca abriu o app com internet depois de criar o PIN não consegue bater sem sinal; a mensagem pede para conectar uma vez.
- **Computador de outro posto:** a batida vai direto se o posto do computador estiver entre as cercas da pessoa (o posto dela ou uma cerca extra por pessoa); se não, vai para aprovação. Já era assim pela regra da cerca. O teste confirmou: sem cerca extra, "Fora da cerca"; com a cerca extra do posto, direto.
- **Teste na API real** (dados apagados depois):
  - a regra de senha mostrada na página e recusando "abcdefgh";
  - cadastro com "posto2026" e login sem a troca forçada de senha;
  - o verificador conferindo com o cálculo do celular;
  - a batida offline com prova certa entrando e a errada recusada;
  - a prova da entrada não servindo para a saída;
  - o quiosque em outro posto com e sem cerca extra.

### Pendências (para confirmar)

- **Admitido bate antes da aprovação?** Hoje sim. Ver com o Ruan.
- **Aviso pelo WhatsApp em vez de e-mail:** depende de ligar o WhatsApp da empresa (não há SMTP).
- **Trocar a senha pela tela do Orange:** ainda exige a política completa para os usuários do app.

## Desfazer

Rodar `029_decisoes_1112_desfaz.sql`, `028_onboard_solides_desfaz.sql`, `027_admissao_desfaz.sql`, depois `026_ponto_do_posto_desfaz.sql`, depois `025_acesso_pin_desfaz.sql`, sempre depois de voltar o código.

Para só desligar o PIN: `attendance.br.pin.required = false`.

Backups das publicações em `~/orangehrm/backups/*antes_02{5,6,7}*`.

## Decisões que são do Leandro

1. **Política de senha:** a política atual (8+ caracteres, maiúscula, minúscula, número e símbolo) é pesada para frentista. Afrouxar é em Admin › Configuração › Política de senha do Orange.
2. **PIN na batida sem sinal:** fica guardado no celular até sincronizar. A alternativa é pedir o PIN de novo na hora de sincronizar.
3. **Quem não tem e-mail nem celular na ficha** (221 dos 263 ativos não têm celular): o RH copia o link e manda por outro canal. O envio automático (SMTP ou WhatsApp da empresa) está desligado e depende de um serviço configurado.
4. **Admitido bate ponto antes de a ficha ser aprovada?** Hoje sim: o usuário nasce quando ele cria senha e PIN. Bloquear até a aprovação é simples.
5. **Quiosque em outro posto:** hoje a batida vira pendência para o RH, como a batida fora da cerca. A alternativa é aceitar direto.
6. **Documentos obrigatórios da admissão:** hoje nenhum, como na Sólides. O RH marca na tela.
7. **Termo de privacidade:** o texto é provisório até o Leandro ou o RH aprovarem.
