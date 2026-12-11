# Foto na batida, cerca por pessoa e pendência para aprovar

Migração 022, publicada em 10/12/2026. Três coisas que a Sólides Ponto faz e o
Orange não fazia. Construção aprovada pelo Leandro em 10/12; **se o HRR vai
mesmo trabalhar assim ainda está em aberto** (ver "Decisão em aberto"). Por
isso tudo liga e desliga sem mexer em código.

## O que muda para o frentista na hora de bater

1. Ele aperta **Entrada** (ou **Saída**) na página de ponto do celular
   (`/attendance/mobile`) ou na tela de Ponto do computador.
2. A **câmera da frente abre dentro da página**. Ele olha para a câmera e toca
   em "Tirar foto e bater entrada". A hora da batida é a hora da foto.
   - Se o navegador bloquear a câmera, aparece um botão "Abrir câmera" que abre
     a câmera do celular.
   - Com a foto **obrigatória** (o padrão), sem foto não há batida.
3. Dentro da cerca do posto (ou de uma cerca extra dele): aparece "salvo", como
   sempre.
4. **Fora da cerca, sem GPS ou com GPS suspeito**: a batida **é gravada**, mas
   aparece um cartão amarelo "Entrada esperando aprovação — Fora da cerca". Ali
   ele pode escolher uma justificativa (Esquecimento, Sistema indisponível,
   Troca de plantão — esta pede observação) e enviar. Até o RH aprovar,
   essas horas não contam.
5. No histórico do celular, o registro mostra "Pendente", "Aprovada" ou
   "Recusada".

Batida feita por outra pessoa em nome do funcionário (procuração) **acabou na
migração 023**: só o próprio funcionário bate e corrige o ponto dele (ver
[BATIDA-SO-DO-FUNCIONARIO.md](BATIDA-SO-DO-FUNCIONARIO.md)).

## O que o RH (e o gestor) veem

- **Ponto › Pendências de ponto** (`/attendance/brPunchPendencies`): a fila.
  Cada batida mostra a **foto**, quem bateu e o posto, entrada ou saída e a
  hora, o motivo (Fora da cerca, Sem GPS, GPS suspeito, Ponto em atraso…), a
  distância até a cerca mais próxima, a precisão do GPS, um link "ver no mapa"
  e a justificativa que o funcionário deu.
  - **Aprovar**: observação opcional; quem decide pode escolher a justificativa,
    inclusive **Em serviço** (só quem decide marca; pede observação).
  - **Recusar**: observação obrigatória (é o que o funcionário lê).
  - Ninguém aprova a própria batida. Decidir duas vezes é recusado.
  - **Desde a 024 só o RH e o Admin decidem.** O gestor (perfil Supervisor do
    Orange) vê só a fila da equipe dele, sem decidir; o RH e o Admin veem
    todos. "Em serviço" é a justificativa que só quem decide marca.
  - Se o arquivo da foto foi trocado ou apagado, aparece a tarja "Alterada" ou
    "Sumiu".
- **Ponto › Registros de funcionários** (detalhe do dia): coluna nova
  "Foto / aprovação" com as fotos da entrada e da saída (clique abre grande) e a
  situação da pendência.
- **Ponto › Cercas por pessoa** (`/attendance/brEmployeeGeofence`, Admin e RH):
  - cartão **Regras da batida** (as chaves de ligar e desligar, abaixo);
  - a lista de quem tem cerca extra, com botão para acrescentar (pessoa +
    cerca) e para remover.

## O que foi construído

| Peça | Onde |
|---|---|
| Foto: câmera na página, compressão no aparelho (480 px, JPEG ~30–60 KB) | `PunchCamera.vue`, `usePunchPhoto.js` |
| Foto: guarda no disco do volume, prova no banco | `PunchPhotoService`, `ohrm_br_punch_photo`, pasta `/var/www/html/data/fotos-ponto/AAAA/MM/` |
| Foto: só o dono e quem já enxerga a pessoa abrem | `/attendance/brPunchPhoto/{registro}/{IN\|OUT}` |
| Cerca por pessoa | `ohrm_br_geofence_employee` (+ trilha `ohrm_br_geofence_employee_log`), `GeofenceService::getAllowedLocationsForEmployee` |
| Carga da Sólides | `php bin/console br:cercas:carga` |
| Pendência | `ohrm_br_punch_pendency`, `PunchPendencyRules`, `PunchPendencyService`, API `/api/v2/attendance/br/punch-pendencies` |
| GPS suspeito | `GpsSuspicionRules` |
| Regras (ligar/desligar) | `hs_hr_config`, API `/api/v2/attendance/br/punch-rules` |
| Trilha | `ohrm_attendance_audit_log`, ações `PENDENCY`, `PENDENCY_JUSTIFY`, `PENDENCY_APPROVE`, `PENDENCY_REJECT`, `PHOTO` |

### Por que a foto fica no disco e não no banco

~270 pessoas × ~2,5 batidas × 30 dias × ~40 KB ≈ **800 MB por mês**. No banco,
cada backup de antes de migração (hoje ~370 KB) passaria a ter gigas. A foto
não precisa de transação; o que prova que ela é daquela batida é a assinatura
(SHA-256 do arquivo + HMAC com o segredo da migração 007), e essa fica no banco.
A pasta `data/` já é bloqueada pelo `.htaccess` da raiz e tem um `.htaccess`
próprio negando tudo; a foto só sai pelo controlador, que confere quem pede.

**Consequência: o backup do banco não leva as fotos.** Para guardar as fotos:

```bash
docker exec orangehrm-web tar czf - -C /var/www/html/data fotos-ponto \
  > ~/orangehrm/backups/fotos-ponto_$(date +%Y%m%d).tar.gz
```

### Cerca por pessoa: a regra

- A batida vale **dentro de qualquer cerca do posto da pessoa ou de uma cerca
  extra dela**.
- Quem liga a exigência de cerca continua sendo o posto (Ponto › Locais de
  Ponto, "Exigir geofence nesta empresa"). Cerca extra não liga cerca em quem
  não tem.
- Apagar uma cerca do posto em Locais de Ponto apaga os vínculos de pessoas com
  ela.

### Pendência: quando acontece

| Situação | Modo pendência (padrão) | Modo recusar |
|---|---|---|
| Dentro de uma cerca | grava | grava |
| Fora de todas as cercas | **pendente: Fora da cerca** | recusa (como antes) |
| Sem GPS (negou a localização) | **pendente: Sem GPS** | recusa |
| GPS suspeito | **pendente: GPS suspeito** | recusa |
| Batida offline que chegou mais de 60 min depois | **pendente: Ponto em atraso** | grava (vale a janela de 24 h) |
| Pessoa sem posto na ficha / posto sem cerca | **pendente: Sem posto / Posto sem cerca** | recusa |
| Posto sem exigência de cerca | grava (não olha GPS) | grava |

GPS suspeito é um destes sinais (o navegador não diz se a posição é falsa):
precisão informada menor que 1 m; latitude e longitude com 4 casas decimais ou
menos (coordenada digitada); ou deslocamento de mais de 5 km a mais de 200 km/h
desde a batida anterior.

Uma batida recusada pelo RH derruba o registro inteiro (entrada e saída
ficam de fora do cálculo). Para acertar, o funcionário pede a correção
(migração 023); o RH não lança por ele.

### Para o cálculo de jornada e banco de horas (escala, migração 021)

O registro de ponto (`ohrm_attendance_record`) tem a coluna
`br_pendency_status`:

| Valor | Significa | Entra no cálculo? |
|---|---|---|
| `NULL` | batida normal | sim |
| `PENDING` | alguma batida do registro espera decisão | **não** |
| `APPROVED` | todas as pendências aprovadas | sim |
| `REJECTED` | alguma pendência recusada | **não** |

O cálculo filtra assim (prontos em `PunchPendencyRules`):

```php
// DQL, alias ar = AttendanceRecord
PunchPendencyRules::DQL_COUNTS_FOR_CALCULATION
// "(ar.brPendencyStatus IS NULL OR ar.brPendencyStatus = 'APPROVED')"

// SQL, alias ar = ohrm_attendance_record
PunchPendencyRules::SQL_COUNTS_FOR_CALCULATION

// na entidade
$record->countsForCalculation();
```

O AFD não filtra: ele é o registro de todas as marcações, pendentes inclusive.
O hash do registro (007) não muda com a pendência.

## Como conferir

1. **A fila abre**: entrar como RH › Ponto › Pendências de ponto. Hoje vazia.
2. **As cercas extras**: Ponto › Cercas por pessoa. Foram carregadas da Sólides
   28 cercas extras para 23 pessoas (12 cercas diferentes).
3. **Uma batida de teste** (com um usuário que tenha ficha num posto com cerca):
   abrir `/attendance/mobile` no celular, longe do posto; bater; deve aparecer o
   cartão amarelo. No computador, como RH, a batida aparece na fila com a foto.
   Aprovar. No celular o histórico passa a "Aprovada".
4. **Consultas**:

```sql
-- o que esta esperando decisao
SELECT p.id, p.punch, p.reasons, p.status, p.created_at, e.emp_firstname, e.emp_lastname
  FROM ohrm_br_punch_pendency p JOIN hs_hr_employee e ON e.emp_number = p.employee_id
 WHERE p.status = 'PENDING' ORDER BY p.created_at;

-- registros fora do calculo
SELECT id, employee_id, punch_in_user_time, br_pendency_status
  FROM ohrm_attendance_record WHERE br_pendency_status IN ('PENDING', 'REJECTED');

-- quem tem cerca extra
SELECT e.emp_firstname, e.emp_lastname, gl.name AS cerca, ge.origin
  FROM ohrm_br_geofence_employee ge
  JOIN hs_hr_employee e ON e.emp_number = ge.emp_number
  JOIN ohrm_attendance_geofence_location gl ON gl.id = ge.location_id
 ORDER BY e.emp_firstname;

-- trilha de uma batida
SELECT action, field_name, old_value, new_value, note, changed_by_emp_number, changed_at
  FROM ohrm_attendance_audit_log WHERE attendance_record_id = ? ORDER BY id;

-- as chaves
SELECT name, value FROM hs_hr_config
 WHERE name LIKE 'attendance.br.photo%' OR name LIKE 'attendance.br.geofence.outside%'
    OR name LIKE 'attendance.br.gps%' OR name LIKE 'attendance.br.pendency%'
    OR name = 'attendance.br.punch_rules.ultima_mudanca';
```

## Como ligar e desligar

Pela tela: **Ponto › Cercas por pessoa › Regras da batida** (Admin ou RH),
Salvar. Vale a partir da próxima batida. A última mudança (quem, quando, antes e
depois) fica em `attendance.br.punch_rules.ultima_mudanca`.

Ou pelo banco:

| O quê | Chave | Valores | Padrão |
|---|---|---|---|
| Foto na batida | `attendance.br.photo.mode` | `obrigatoria`, `opcional`, `desligada` | `obrigatoria` |
| Fora da cerca | `attendance.br.geofence.outside_mode` | `pendencia`, `recusar` | `pendencia` |
| GPS suspeito | `attendance.br.gps_suspeito.verificar` | `true`, `false` | `true` |
| Atraso da batida offline | `attendance.br.pendency.late_minutes` | minutos; `0` = nunca | `60` |
| Tamanho máximo da foto | `attendance.br.photo.max_kb` | KB | `400` |
| Pasta das fotos | `attendance.br.photo.dir` | caminho no container | `/var/www/html/data/fotos-ponto` |
| Cerca em geral (já existia) | `attendance.br.geofence.enabled` | `true`, `false` | `true` |

```sql
UPDATE hs_hr_config SET value = 'recusar' WHERE name = 'attendance.br.geofence.outside_mode';
UPDATE hs_hr_config SET value = 'opcional' WHERE name = 'attendance.br.photo.mode';
```

Depois de mudar pelo banco, limpar o cache:
`docker exec orangehrm-web bash -c "rm -rf /var/www/html/src/cache/orangehrm/* && chown -R www-data:www-data /var/www/html/src/cache/"`.

Para **desligar tudo** de uma vez sem perder nada: foto `desligada`, fora da
cerca `recusar`, GPS suspeito `false` — o ponto volta a funcionar como antes da
022. Cercas por pessoa continuam valendo (para tirar, remover na tela).

Desfazer de verdade (apaga pendências, registro das fotos e cercas por pessoa):
`migrations/022_foto_cerca_pendencia_desfaz.sql`, só depois de voltar o código.

## Carga das cercas por pessoa (Sólides)

```bash
# nome;cpf a partir de 01-colaboradores-ativos.xlsx, fora do repositorio
docker cp 07-cercas-colaboradores.csv orangehrm-web:/tmp/carga022/cercas.csv
docker cp nome-cpf.csv orangehrm-web:/tmp/carga022/cpfs.csv
docker exec -u www-data orangehrm-web php /var/www/html/bin/console br:cercas:carga \
  --cercas=/tmp/carga022/cercas.csv --cpfs=/tmp/carga022/cpfs.csv          # simulacao
# ... --aplicar para gravar; depois apagar /tmp/carga022
```

Casa a cerca pelo nome e a pessoa pelo CPF (pela planilha), senão pelo nome
completo. Grava só o que falta: cerca que o posto da pessoa já dá não vira cerca
extra. Pode rodar de novo.

Resultado de 10/12/2026: 237 linhas; 144 já cobertas pelo posto; **28 cercas
extras gravadas para 23 pessoas**; 65 linhas (61 pessoas) sem pessoa no Orange
— 60 dessas pessoas estão **desligadas na Sólides** (o vínculo com a cerca ficou
lá) e 1 não aparece nem nos ativos nem nos desligados (nome diferente). Todas
as 26 cercas casaram.

## O que ficou pendente

- **Ninguém ainda tem usuário no Orange além de 4 pessoas** (2 Admin, 2 RH).
  Os 23 gestores não têm login; enquanto isso, só o RH decide pendências.
- **Página dentro do ERP**: se o Orange for aberto dentro do ERP (iframe), o
  iframe precisa de `allow="camera; geolocation"`, senão a câmera cai no botão
  "Abrir câmera".
- **Retenção das fotos (LGPD)**: foto de rosto é dado pessoal. Falta decidir
  por quanto tempo guardar e quem apaga.
- **Backup das fotos** não é automático (comando acima).
- **Aviso ao gestor**: não há notificação quando chega pendência; ele precisa
  abrir a fila.
- **"Ponto em atraso" da Sólides** foi feito só para a batida offline. A
  edição de ponto pelo próprio colaborador (até 90 dias na Sólides) não existe
  no Orange.
- **Total do dia na tela padrão do Orange** (Registros, "Duração total") ainda
  soma batidas pendentes; o cálculo BR (escala, 021) é quem deve filtrar.
- Teste ponta a ponta com um celular de verdade (iPhone e Android) ainda não
  foi feito.

## Decisão em aberto

**Fora da cerca: pendência (como a Sólides) ou recusar (como o Orange fazia)?**
Está em **pendência**. Com pendência, nenhuma batida se perde e o gestor
decide olhando a foto; o custo é alguém ter de olhar a fila todo dia. Com
recusa, não há fila, mas quem cobre outro posto sem cerca extra, quem nega o
GPS ou quem está com sinal ruim não consegue bater. A troca é uma chave
(acima).

## Perguntas para o RH

1. Quem decide as pendências enquanto os gestores não têm usuário no Orange?
2. Foto obrigatória em todas as batidas, inclusive no Escritório?
3. Por quanto tempo guardar as fotos?
4. A lista de quem cobre outro posto (28 cercas extras) está certa? Falta
   alguém? As 60 pessoas desligadas na Sólides ainda vinculadas a cercas lá
   podem ser ignoradas?
5. Batida recusada: o RH quer ser avisado para lançar a retificação?
