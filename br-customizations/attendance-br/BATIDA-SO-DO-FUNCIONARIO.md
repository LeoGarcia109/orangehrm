# A batida é só do funcionário

Migrações 023 e 024, publicadas em 10/12/2026. Regra do HRR (Leandro, 10/12/2026):
**ninguém além do próprio funcionário cria, muda ou apaga batida dele** — nem
RH, nem Admin, nem gestor — para a empresa não ser acusada de fraude de ponto.
Esqueceu de bater ou bateu errado? O funcionário **pede a correção**, e o RH
aprova ou recusa. Aprovar aplica o horário que o funcionário pediu; o RH não
escolhe horário. **Decidem o RH e o Admin**; gestor, chefe de pista e
Supervisor não (era isso o "só os 3 do RH" da resposta 22 do Ruan, segundo o
Leandro). Ninguém decide o próprio pedido.

## O que estava aberto antes da 023

| Caminho | Quem podia | O que fazia |
|---|---|---|
| Ponto › Registros de funcionários › editar (`PUT /api/v2/attendance/records/{id}`) | Admin, RH (e gestor, se ligado em Configuração) | Mudava entrada e saída de qualquer um |
| Ponto › Registros de funcionários › apagar (`DELETE /api/v2/attendance/employees/{n}/records`) | Admin, RH | Apagava a batida de qualquer um |
| Bater por funcionário (`/attendance/proxyPunchInPunchOut`, `POST/PUT /api/v2/attendance/employees/{n}/records`) | Admin, RH | Batia entrada e saída em nome de outro, com qualquer horário (só pedia motivo no posto com cerca) |
| A mesma rota com o próprio número | Admin, RH | Batia a própria batida **sem a conferência do relógio** (±3 min) |
| Retificação (`/api/v2/attendance/br/retification`) | Admin, RH | Qualquer um pedia para qualquer batida e qualquer um aprovava, até o próprio pedido; aprovar mudava só a hora "do usuário", não a hora UTC usada no cálculo; listava os pedidos de todo mundo sem recorte |

Não mexem em batida (conferido): pendência (022, só aprova/recusa a batida
que o funcionário fez), faltas/atestados (`AbsenceJustificationAPI`, não toca
no registro), escalas e regra de ponto (021), cargas (`carga_escalas.py`,
`br:cercas:carga`).

## O que a 023 fechou

**No código** (vale mesmo que alguém religue permissão no banco ou na tela de
Configuração):

- `PunchOwnershipRules` (sem banco, testado em `PunchOwnershipRulesTest`): só o
  dono escreve; só o dono pede; só os papéis **RH e Admin** decidem; ninguém
  decide o próprio pedido; horário pedido não pode ser no futuro, nem passar
  do limite de dias (configurável, abaixo), e a saída vem depois da entrada;
  recusar exige motivo.
- `EmployeeAttendanceRecordAPI` (`/employees/{n}/records`): criar e fechar
  batida por essa rota é sempre 403 — a batida sai só pela tela de ponto
  (`/api/v2/attendance/records`, com a conferência do relógio). Apagar batida
  de outra pessoa é 403.
- `AttendanceRecordAPI` (`PUT /records/{id}`): mudar horário de batida de outra
  pessoa é 403 e a tentativa fica na trilha como `BLOCKED`.
- Registros de funcionários: os botões de editar e apagar só aparecem na
  batida da própria pessoa (e só se a Configuração deixar o funcionário editar,
  o que hoje está desligado).
- `AttendanceRetificationAPI` reescrita (pedido de correção, abaixo).

**No banco** (`023_batida_so_do_funcionario.sql`):

- Workflow do ponto: saíram de Admin, RH e Supervisor as ações mudar horário,
  bater por outro e apagar (14 linhas, guardadas em `ohrm_br_workflow_023`).
  Ficou só o ESS: bater entrada e saída.
- Telas "Editar registro de funcionário" e "Bater por funcionário": sem acesso
  para Admin, RH e Supervisor (guardado em `ohrm_br_screen_023`).
- API de funcionário (`/employees/{n}/records`): Admin, RH e Supervisor só leem.
- Pedido de correção: aceita batida que faltou inteira (sem registro), guarda
  o tipo (`br_kind`: CORRIGIR ou INCLUIR) e o que o RH escreveu
  (`decision_note`). O funcionário (ESS) pode pedir, ver os próprios e
  desistir.
- Tela nova **Ponto › Pedidos de correção** (`/attendance/brPunchCorrections`)
  para todos.
- Trilha: ações novas `BLOCKED`, `RECTIFY_APPROVE`, `RECTIFY_REJECT`
  (`RECTIFY` já existia e passou a marcar o pedido).

## O pedido de correção

**Funcionário** — no celular, aba de histórico, "Bateu errado ou esqueceu de
bater? Pedir correção"; ou no computador, Ponto › Pedidos de correção:

1. "Bati, mas o horário está errado": escolhe o dia e a batida.
   "Esqueci de bater": a batida que faltou inteira (entrada obrigatória).
2. Informa só o horário que está errado (entrada e/ou saída, com o dia — a
   saída do plantão noturno é no dia seguinte).
3. Motivo: Esquecimento, Sistema indisponível, Celular sem bateria ou sem
   sinal, Bati no horário errado, Outro (este pede explicação).
4. Enquanto o RH não decide, pode desistir.

**RH** — Ponto › Pedidos de correção, filtro "Esperando o RH". Cada pedido
mostra a batida como está, o que o funcionário pediu e o motivo.

- **Aprovar** (observação opcional): aplica exatamente o que foi pedido.
  Corrigir troca só os horários pedidos; incluir cria a batida, com a nota
  "Incluída a pedido do funcionário (pedido N)". As duas passam pelo
  `savePunchRecord`: NSR novo (inclusão), trilha `UPDATE`/`CREATE`, assinatura
  do registro (007). O registro fica com `is_rectified = 1`.
- **Recusar**: motivo obrigatório (é o que o funcionário lê).
- Se o horário pedido cruza com outra batida da pessoa, a aprovação é recusada
  com o aviso; o RH recusa o pedido e o funcionário pede de novo certo.
- O botão de decidir não aparece no pedido da própria pessoa, e o servidor
  também recusa.

Quem decide: RH e Admin. O gestor (Supervisor) não decide nem pedido de
correção nem pendência fora da cerca (024): vê a fila da equipe de
pendências, sem os botões, e o servidor recusa (403).

## Ajustes da 024 (10/12/2026, pedido do Leandro)

- **Admin também decide** pedido de correção e pendência fora da cerca.
  Supervisor não decide nenhum dos dois (tela e API sem "atualizar" para o
  Supervisor; o código recusa).
- **"Em serviço"** continua: é a justificativa que só quem decide marca (o
  funcionário não pode escolher). Antes "quem decide" era o gestor; agora é o
  RH/Admin. O texto virou "Em serviço (só o RH marca)", e os avisos que diziam
  "o gestor vai aprovar" agora dizem "o RH".
- **Limite de dias do pedido** virou configuração: Ponto › Cercas por pessoa ›
  Regras da batida, campo "Pedido de correção: até quantos dias para trás
  (0 = sem limite)". Chave `attendance.br.correction.max_days`, padrão 60, de 0
  a 3650. A mudança entra no "última mudança" das regras.
- **Aviso na caixa de entrada** (comunicado individual da migração 010, com
  botão "Abrir" que leva a Ponto › Pedidos de correção; some em 30 dias):
  - pedido novo → cada usuário ativo RH ou Admin (hoje Leo, Marcelo, Ruan,
    Glednay e Emanuelle), menos quem pediu;
  - aprovado ou recusado → o funcionário, com a observação ou o motivo.
  Se o aviso falhar, o pedido e a decisão valem do mesmo jeito.
  A caixa de entrada é a aba Avisos da página de ponto (`/attendance/mobile`);
  no computador não há caixa pessoal, só a tela de pedidos.
- **E-mail**: o Orange tem envio de e-mail próprio, mas **não está
  configurado** (`ohrm_email_configuration` vazia, nenhuma notificação ligada).
  Para mandar e-mail seria preciso cadastrar um SMTP (Admin › Configuração ›
  Configuração de e-mail) e escrever o envio; não foi ligado.

## Como conferir

1. Como RH, Ponto › Registros de funcionários › um funcionário: sem botões de
   editar e apagar. `/attendance/proxyPunchInPunchOut` dá 403.
2. Como funcionário, Ponto › Pedidos de correção › Pedir correção; como RH, o
   pedido aparece na fila; aprovar; a batida muda.
3. Consultas:

```sql
-- workflow do ponto: so' ESS USER, acoes 0 e 1
SELECT role, state, action FROM ohrm_workflow_state_machine WHERE workflow = '1';

-- pedidos e decisoes
SELECT id, employee_id, br_kind, status, original_record_id, requested_by_emp_number,
       approved_by_emp_number, decision_note, created_at, decided_at
  FROM ohrm_attendance_retification ORDER BY id DESC;

-- tentativas bloqueadas e a trilha dos pedidos
SELECT attendance_record_id, action, new_value, note, changed_by_emp_number, changed_at
  FROM ohrm_attendance_audit_log
 WHERE action IN ('BLOCKED', 'RECTIFY', 'RECTIFY_APPROVE', 'RECTIFY_REJECT')
 ORDER BY id DESC;
```

### Teste feito na publicação (10/12/2026, dados de teste apagados depois)

Com um funcionário e um usuário RH de teste, pela API real:

| Tentativa | Resultado |
|---|---|
| RH muda horário da batida do outro | 403, trilha `BLOCKED` |
| RH apaga a batida do outro | 403 |
| RH bate em nome do outro | 403 |
| RH pede correção para o outro | 403 |
| Funcionário pede correção da própria saída | 200, pendente, trilha `RECTIFY` |
| Funcionário aprova o próprio pedido | 403 |
| RH aprova | batida com a saída pedida (hora local e UTC), assinada, trilha `UPDATE` + `RECTIFY_APPROVE` |
| Funcionário pede incluir batida que faltou; RH recusa sem motivo | 400 "Para recusar, escreva o motivo" |
| RH aprova a inclusão | batida nova com NSR, nota "Incluída a pedido…", trilha `CREATE` + `RECTIFY_APPROVE` |
| Inclusão que cruza outra batida | aprovação recusada (400) |
| Funcionário desiste do pedido | 200 |
| Horário no futuro | 400 |

O 403 sai com a mensagem padrão "Unauthorized" (o controlador REST do Orange
troca a mensagem); na tela os botões que dariam 403 não aparecem.

### Teste da 024 (10/12/2026, dados e avisos de teste apagados depois)

| Tentativa | Resultado |
|---|---|
| Gestor (Supervisor) vê a fila de pendências | vê a equipe, `canDecide` falso |
| Gestor aprova pendência | 403 |
| Admin aprova pendência com "Em serviço" | aprovada |
| RH aprova pendência | aprovada |
| RH muda o limite para 7 dias; pedido de 20 dias atrás | 400 "Só dá para pedir correção dos últimos 7 dias" |
| Limite 0; o mesmo pedido | aceito |
| Pedido novo | 7 avisos (5 RH/Admin reais + 2 de teste), com o botão "Abrir" |
| Gestor decide pedido de correção | 403 |
| Admin aprova pedido de correção | aprovado; aviso "aprovado" na caixa do funcionário |
| RH recusa com motivo | aviso "recusado" com o motivo |

## Desfazer

`024_correcao_quem_decide_aviso_desfaz.sql` devolve ao Supervisor o
"atualizar" das pendências e os textos antigos (rodar antes do da 023).
`023_batida_so_do_funcionario_desfaz.sql` devolve workflow, telas e escrita na
API de funcionário a Admin/RH/Supervisor e tira a tela de pedidos. **Voltar o
código antes**: sem isso o bloqueio continua no código. Pedidos, colunas novas
e valores novos da trilha ficam.

Backups das publicações em `~/orangehrm/backups/`:
`orangehrm_antes_023_20261210_223530.sql.gz` e
`orangehrm_antes_024_20261210_230345.sql.gz`, mais
`attendance_plugin_antes_02{3,4}_*.tar.gz` e `web_dist_antes_02{3,4}_*.tar.gz`.

## Pendências e decisões

- **Batida em nome de outro acabou.** Quem esquece de bater pede a correção
  pelo celular. Se o frentista não tem usuário/celular, hoje não tem como
  corrigir: o RH não pode lançar por ele.
- **E-mail** dos avisos: só com SMTP configurado e com o ok do Leandro.
- **Token do GitHub** no endereço do repositório do Orange (`git remote -v`):
  pendente, não mexido.
- O AFD não marca a batida incluída a pedido de forma diferente; a prova é a
  trilha e o pedido.
- Os avisos automáticos aparecem também na lista de Comunicados do RH
  (Ponto › Avisos), misturados aos comunicados escritos à mão.

## Desde a 029 (decisões do Leandro de 11/12/2026): a correção entra na hora

- **A correção do funcionário vale na hora**, como na Sólides: não espera mais o RH.
  - A batida fica marcada na nota como "Incluída/Alterada pelo funcionário (correção N): justificativa", com a nota anterior depois de "antes:".
  - A trilha registra `RECTIFY` com o horário de antes e o de depois.
  - A correção guarda o horário anterior (`previous_punch_*`).
- **Ponto › Pedidos de correção virou o histórico:**
  - o RH e o Admin veem todas as correções, cada uma com antes, depois e justificativa;
  - o filtro "Em desacordo" mostra só as contestadas.
- **"Em desacordo":**
  - quem marca é o RH ou o Admin, com motivo obrigatório, e nunca na própria correção;
  - a trilha registra `RECTIFY_CONTEST`;
  - o funcionário recebe aviso na caixa;
  - **quem contesta não muda nem apaga a batida**: o funcionário corrige de novo, se for o caso.
- **Prazo para trás:** configurável, padrão 60 dias. A Sólides usa 90; ficou 60 por decisão do Leandro.
- **Limite por mês:** "Correções por mês por pessoa" em Regras da batida (`attendance.br.correction.max_per_month`). O padrão é 0, sem limite. Conta as correções feitas no mês civil.
- **Aviso ao RH:** virou resumo. Cada RH e Admin recebe **um aviso por dia**, "Ponto: correções feitas pelos funcionários em DD/MM (N)", com uma linha por correção. Cada correção nova atualiza o mesmo aviso e o faz voltar a aparecer como não lido. Sem serviço agendado: o resumo é montado na hora da correção.
- O computador do posto também corrige na hora, pelo mesmo serviço (`PunchCorrectionRequestService`).
- **Teste na API real** (dados apagados depois):
  - uma correção que entra na hora, com a nota e a trilha;
  - uma inclusão;
  - o resumo "(2)" para os RH e Admin;
  - contestar sem motivo dá 400; com motivo, a batida fica igual, a trilha e o aviso ao funcionário aparecem, e o ESS que tenta contestar recebe 403;
  - o filtro "Em desacordo" funciona;
  - com o limite em 2, a terceira correção é recusada; com 0, passa.

### Pendências (para confirmar)

- **Fora da cerca segue indo para aprovação.** Confirmar com o Léo e o Ruan.
- **Tempo de guarda das fotos:** decisão do Léo.
- **Liderança sem foto:** o Leandro confirma.
