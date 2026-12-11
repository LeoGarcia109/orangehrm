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
