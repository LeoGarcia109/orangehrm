# O Orange com o visual do ERP

O Orange (rh.seuposto.app) veste o visual do portal do RH do ERP. Tudo mora
em dois arquivos estáticos, sem recompilar o cliente:

- `web/br-tema/tema.css`: os materiais e as sobrescritas dos componentes `oxd`.
- `web/br-tema/no-erp.js`: marca os papéis das células das tabelas e as
  situações, e dentro do ERP conta o nome da página à janela.

Os dois entram por `src/plugins/orangehrmCorePlugin/templates/base.html.twig`
(com a linha que escolhe claro ou escuro antes de pintar, ver "O escuro"),
com a versão `-tN` no link: o Cloudflare guarda o CSS por 4 h, então **a cada
mudança, sobe o `-tN`**. Tirar as duas linhas do `base.html.twig` desfaz tudo.

## De onde vem cada coisa (ERP, `~/ERP/apps/web/src`)

| No ERP | No Orange |
|---|---|
| `rh/paleta-gerir.css` (chão frio, cinza 60,60,67, um laranja, um azul) | tokens `--sp-*` e as variáveis `--oxd-*` |
| `ui/bancada.css` `.bc-btn`, `.bc-btn--pri` | `.oxd-button` (cápsulas) |
| `rh/ficha.css` `.fx-campo` (36 px, raio 10, rótulo 11 px) | `.oxd-input`, `.oxd-select-text`, `.oxd-label` |
| `rh/como-recebem.css` (padrão de lista do GerirSolar, Faturas carteira) | `.oxd-table` e o bloco 11 do tema |
| `styles.css` "O relevo" + `portal/paleta-loja.css` (relevo frio) | o cartão da tabela (`--sp-peca`, `--sp-sobe`) |
| trilho dos portais (pílula azul) | menu lateral, abas da ficha, página atual |

## Tokens

| Token | Valor | Uso |
|---|---|---|
| `--sp-chao` | `#f0f0f5` + luz laranja a 6 % | chão fora do ERP |
| `--sp-janela` | `#fbfbfd` | chão dentro da janela do ERP |
| `--sp-texto` / `-2` / `-3` | `#1d1d1f` / 60,60,67 a 78 % / a 50 % | texto, secundário, rótulo apagado |
| `--sp-fio` / `-2` | 60,60,67 a 10 % / 7 % | separadores; entre linhas da lista |
| `--sp-poco` | 118,118,128 a 10 % + sombra interna | filtro, segmentado, busca |
| `--sp-peca` / `--sp-sobe` | branco → `#fafafc`, sombra dupla curta | o cartão em relevo da lista |
| `--sp-mesa` / `--sp-lamina` | branco quase opaco, brilho em cima | cartão de formulário fora do ERP |
| `--sp-acc` | `#f97316` (gradiente até `#ea580c`) | **só** a ação principal e o foco do campo |
| `--sp-acc-tx` | `#c2410c` | laranja em texto (o `*` de obrigatório) |
| `--sp-azul` / `--sp-pilula` | `#0071e3` / `#3d9dff → #0a6cff` | seleção: menu, aba da ficha, caixa marcada, linha marcada, página atual |
| verde, âmbar, vermelho | `#248a3d`, `#ff9f0a` (texto `#a35200`), `#d70015` | situações e erros |
| Fontes | Instrument Sans (texto), Archivo (títulos) | as do portal |

Raios: campo 10, cartão da lista 16, cartão de formulário e diálogo 18,
filtro 14, botões e etiquetas em cápsula (999).

## Elemento por elemento

| Elemento do Orange | Como fica |
|---|---|
| Tabela (`.oxd-table`) | **Cartão em relevo**, raio 16. Linhas de 54 px separadas por fio, sem a faixa de colunas: o nome em cima (13,5 px, seminegrito) e o resto embaixo (11,5 px, cinza, separado por "·"). Lista de pessoas ganha as iniciais num círculo de 32 px. Caixa de marcar redonda à esquerda, que só acende no hover; com caixa, a faixa de cima vira só "Marcar todos". Ações (lápis, lixeira) à direita, só no hover (sempre no toque). Linha marcada no azul leve. |
| Ações da linha | Lápis e lixeira em botão de 28 px com ícone de 15 px (o Orange usa 36 e 18), centrados na linha; a lixeira fica vermelha no hover. Botões com rótulo (Aprovar, Recusar, Ver) viram cápsulas de 28 px. O lado direito da linha reserva a largura das ações (o `no-erp.js` mede); no celular, ações com rótulo descem para uma linha própria. |
| Celular e janela estreita | O Orange troca a tabela por cartões com rótulo em cada célula (`.--mobile`); o tema desmonta as caixas (`display: contents`), tira os rótulos e monta a mesma linha de duas linhas, uma pessoa por linha. |
| Situação (coluna Status/Situação) | Etiqueta em cápsula com ponto: verde (aprovada, gozada, ativa), âmbar (pendente, aguardando, enviada), azul (agendada), vermelho (recusada, cancelada, vencida), cinza (inativa, encerrada). |
| Contagem "(N) Records Found" | Frase de 12,5 px cinza acima da lista. |
| Filtro (`.oxd-table-filter`) | Poço afundado, raio 14, sem o título grande nem o fio. |
| Paginação | Números em cápsula de 28 px; a página atual no azul leve. |
| Cabeçalho de página e de cartão | Archivo 15 px; a barra do topo em vidro (fora do ERP). |
| Abas do topo | O segmentado do ERP: um poço com a escolhida branca que sobe. |
| Menu lateral | Gaveta de vidro; a página atual na pílula azul. |
| Botões | Cápsulas de 32 px (28 pequeno, 40 só no login), 12,5 px. Principal no laranja cheio com fio de luz; os outros brancos com borda fina; perigo/sucesso/aviso coloridos no texto ou cheios. |
| Seta do seletor e ícone de data | Chevron de 11 px cinza apagado numa área de 20 px, sem a pastilha cinza de 35 px do Orange (que usa o triângulo cheio); aberto, aponta para cima. Calendário: 14 px numa área de 26 px. |
| Campos | 36 px, raio 10, branco com degradê leve; foco com 1 px laranja e halo de 3 px; só leitura em cinza claro; rótulo 11 px seminegrito em cima. |
| Listas que se abrem, calendário | Balão de vidro quase opaco, raio 12; opção de 32 px; escolhida no azul. |
| Marcar, rádio, interruptor | Marcado no azul; interruptor verde ligado. |
| Cartões de formulário | Mesa quase opaca, raio 18 (fora do ERP); dentro do ERP perdem a sombra e se separam por fio. |
| Diálogo | Folha de vidro denso, raio 18, cortina que desfoca. |
| Aviso que sobe (toast) | O balão escuro do ERP, com o ícone na cor do caso. |
| Telas BR escritas à mão (`ohrm-*`) | Só o botão principal (`*btn--primary`) passa para o laranja do ERP. |

## Dentro do ERP × direto

**Dentro da janela do ERP** (`html.sp-no-erp`, posta pelo `<head>` quando a
página está num iframe):
- some a barra do Orange (marca, usuário, rodapé); a janela do ERP já tem
  título, joia e semáforos;
- o menu vira um trilho de 13 rem;
- o chão é a janela branca;
- os cartões de formulário viram fio;
- a ficha do funcionário ganha o Salvar fixo no pé.

**Direto em rh.seuposto.app**, o mesmo material com a barra de vidro, o chão
frio e os cartões de mesa. A lista, o filtro, os botões e os campos são iguais
nos dois.

## O que não vale (e por quê)

- **Ordenar pelo cabeçalho.** A faixa de colunas saiu (o padrão do ERP não
  tem). As listas do Orange ordenam pelo nome por padrão; o filtro continua.
- **Telas BR por dentro** (Escalas, Cercas por pessoa, Pendências, Pedidos de
  correção, formulários, celular): herdam os campos, botões e tabelas `oxd`
  que usarem. O que elas desenham à mão (cartões, chips, forma) só muda
  editando o componente; a cor passa pelos tokens `--br-*` (ver "O escuro").

## O escuro (-t11)

O mesmo material com os valores escuros do portal do RH no ERP, **copiados**,
sem paleta nova: `rh/paleta-gerir.css` (bloco `data-tema="escuro"`),
`ui/bancada.css`, o relevo frio de `portal/paleta-loja.css` e a `.campo` de
`styles.css`. Regras que valem (spec `docs/design/2026-09-26-portais-no-escuro-spec.md`):
vidro só no cromo (topo, menu, balões), lista sólida (o cartão em relevo),
detalhe opaco (a mesa); o controle é **mais claro** que o fundo, com fio
especular no topo; o botão principal segue com gradiente e fio de luz; o
laranja continua escasso (ação principal, foco, não lido); a seleção é azul.

### Quem decide claro ou escuro

| Onde | Como |
|---|---|
| Dentro da janela do ERP (`html.sp-no-erp`) | O `no-erp.js` manda `{tipo: "orange-quer-tema"}` para a janela do ERP e segue o que ela responder: `{tipo: "erp-tema", tema: "claro" \| "escuro"}` (origem conferida nos dois lados). O último tema recebido fica em `localStorage["sp-tema-erp"]`, para a próxima página já nascer certa. Enquanto o ERP nunca respondeu, fica **claro** (o que era antes). |
| Direto em rh.seuposto.app | A preferência do sistema (`prefers-color-scheme`), ao vivo. O botão de lua/sol ao lado do usuário, na barra do topo, troca; a troca fica em `localStorage["sp-tema"]`. Trocar de volta para o que o sistema já mostra apaga a troca e volta a seguir o sistema. O app do celular e o quiosque não têm barra: seguem o sistema (ou a troca feita no computador, no mesmo navegador). |

A escolha vira `data-sp-tema="claro|escuro"` no `<html>`, posta por uma linha
no `<head>` do `base.html.twig` (antes de pintar, sem piscar) e atualizada pelo
`no-erp.js`. Todo `localStorage` está em `try/catch`. O `meta theme-color`
acompanha (`#F2F0EC` / `#0a0a0f`).

Do lado do ERP, a janela que hospeda o Orange (`rh/PontoEPessoas.tsx`) responde
ao pedido e manda de novo quando o tema do ERP muda. Sem essa mudança no ERP, o
Orange dentro dele continua claro.

### Os tokens

`tema.css`, bloco 14, `html:root[data-sp-tema="escuro"]`:

| Token | Claro | Escuro | De onde |
|---|---|---|---|
| `--sp-chao` | `#f0f0f5` | `#0a0a0f` (luz da marca a 8 % e 5 %) | paleta-gerir `fundo-900` |
| `--sp-janela` | `#fbfbfd` | `#141418` | paleta-gerir `--bc-janela` |
| `--sp-texto` / `-2` / `-3` | `#1d1d1f` / 60,60,67 a 78 % / a 50 % | `#fff` / 235,235,245 a 64 % / a 50 % | `--bc-texto`, `--bc-mut`, `--bc-rot` |
| `--sp-fio` / `-2` / `--sp-borda` | 60,60,67 a 10 % / 7 % | branco a 8 % / 5 % / 8 % | `--bc-fio`, `--rl-borda` |
| `--sp-hover` | 118,118,128 a 8 % | branco a 6 % | `.bp-lin:hover` |
| `--sp-mesa` / `--sp-gaveta` | branco quase opaco | `--vd-mesa` / `--vd-gaveta` escuros | paleta-gerir |
| `--sp-poco` | 118,118,128 a 10 % | 118,118,128 a 24 % + sombra interna 35 % | `--bc-poco`, `--bv-poco-sombra` |
| `--sp-balao` | `rgba(252,252,250,.97)` | `rgba(32,32,35,.98)` | `.seletor-busca__lista` |
| `--sp-peca` / `--sp-sobe` | branco → `#fafafc` | `#2c2c30` → `#252529`, sombra 55 % + fio 8 % | `--rl-peca`/`--rl-sobe` (loja gerir) |
| `--sp-campo` / `-borda` | branco com degradê / preto a 10 % | branco a 8 % / a 16 %, fio especular 12 % | `.campo` |
| `--sp-leitura` | `#f2f2f7` | `#2c2c2e` | paleta-gerir `fundo-700` |
| `--sp-btn` / `-borda` | branco / preto a 10 % | branco a 6 % / a 12 % | `--bc-btn` |
| `--sp-acc` (gradiente) | `#f97316 → #ea580c` | igual | `.bc-btn--pri` |
| `--sp-acc-tx` | `#c2410c` | `#f97316` | `--bc-acc-tx` |
| `--sp-azul` | `#0071e3` | `#0a84ff` | `--bc-azul` |
| verde, âmbar (texto), vermelho | `#248a3d`, `#a35200`, `#d70015` | `#30d158`, `#ffb340`, `#ff453a` | `--bc-verde`, `--bc-ambar-tx`, `--bc-vermelho` |

As variáveis `--oxd-*` (cinzas, retorno, azul) também viram as do escuro. A
`--oxd-white-color` **não**: o Orange a usa como fundo e como texto sobre cor
ao mesmo tempo; os fundos que dependem dela foram cobertos um a um.

A marca do HRR (cinza-chumbo com o arco vermelho) inverte só a luz no escuro
(`filter: invert(1) hue-rotate(180deg)`), no login e no menu.

### As telas BR (`src/client/src/orangehrmAttendancePlugin`)

As cores escritas à mão viraram `var(--br-<papel>, <a cor de antes>)`. No
claro **nenhuma** `--br-*` existe, então vale a cor escrita, idêntica à de
antes; só o bloco escuro do `tema.css` as define. Sem o `tema.css` novo, o
build novo fica igual ao antigo.

| Papel | Exemplos do claro | Escuro |
|---|---|---|
| `--br-chao` | `#f7f7f7`, `#f6f7fb` (chão do celular e do quiosque) | `#0a0a0f` (`#141418` dentro do ERP) |
| `--br-mesa` | `#fff` de cartão, folha, barra, dock | `#1c1c1f` (`--bc-mesa`) |
| `--br-campo` | `#fff` de campo | branco a 8 % + fio especular |
| `--br-btn` | `#fff` de botão secundário, chip, opção | branco a 6 % + fio especular |
| `--br-recuo` | `#fafafa`, `#f0f0f0`, `#eef0f3`… (painel, trilho, hover) | branco a 5 % |
| `--br-texto` / `-2` / `-3` | `#2c2c2c`, `#5c5c5c`/`#6c757c`, `#8a8a8a`… | os do `--sp-texto*` |
| `--br-fio` / `--br-fio-forte` | `#e3e3e3`, `#f0f0f0` / `#d6d6d6` | branco a 8 % / a 16 % |
| `--br-acc` / `-2` / `-tx` | `#ff7b1d`, `#f35c17` | `#f97316`, `#ea580c` |
| `--br-acc-tinta` / `-halo` | `#fff4ec`, laranja a 15–22 % | laranja a 14 % / 22 % |
| `--br-verde`, `--br-vermelho`, `--br-ambar(-tx)`, `--br-azul` | `#2e7d32`, `#c62828`, `#8a5300`, `#1f4f8a`… | os da Apple do ERP |
| `-tinta` de cada um | `#e6f4ea`, `#fdecef`, `#fff4e5`, `#eaf1fb` | a cor a 14 % |

433 cores fixas viraram token (o script de troca separa pelo papel: propriedade
+ seletor). Ficaram fixas, de propósito: branco de texto sobre cor (22), sombras
pretas, cortinas, o preto da câmera, cores de marca (WhatsApp, Instagram), os
preenchimentos cheios de verde/vermelho com texto branco, o impresso
(`@media print`) e as cores das séries dos gráficos (`utils/jobFit.js`) e do
círculo do mapa (Leaflet), que funcionam nos dois.

Tela nova: cor só por `var(--br-<papel>, <cor do claro>)` (ou pelos tokens
`--sp-*` / `--oxd-*`), nunca hexadecimal solto.

### Como trocar uma cor do escuro

Só no bloco 14 do `tema.css`. Copiar o valor do ERP (as fontes acima); subir o
`-tN` no `base.html.twig`. Não precisa recompilar o cliente para mudar um
valor; só para uma tela BR passar a usar um papel novo.

### Como conferir

- Claro igual ao de antes: (1) `app.css` novo com cada `var(--br-x, C)`
  trocado por `C` tem, seletor a seletor, as mesmas declarações do `app.css`
  no ar (1.844 seletores, 0 diferenças); (2) Chromium headless, as 27 telas BR
  montadas com o build de verdade e a API simulada, mais a página de teste dos
  `oxd`, foto do claro novo × claro no ar: idênticas, pixel a pixel (a única
  diferença é o botão de lua na barra do topo, fora do ERP).
- Escuro: `document.documentElement.dataset.spTema = "escuro"` no console
  (direto) ou o botão de lua. Dentro do ERP, trocar o tema do ERP.
- Olhar: lista do PIM, filtro, seletor aberto, calendário, relógio, diálogo,
  aviso, ficha (campo, só leitura, erro, interruptor, caixa, rádio, botões),
  login, app do celular (`/attendance/mobile`), quiosque
  (`/attendance/brQuiosque`), construtor de formulário, escalas, admissões.

### O que ficou de fora do escuro

- Os mapas (Leaflet) seguem claros, como as fotos do catálogo no ERP.
- Relatórios com gráfico do Orange (pizza, barras) usam as cores de série do
  Orange: legíveis, mas não foram revistos um a um.
- Telas do Orange que nenhum perfil do HRR usa (Buzz, Recrutamento,
  Desempenho de fábrica, Reivindicações) herdam os tokens e não foram vistas
  uma a uma.

## Medição (-t10)

Página de teste com os componentes `oxd` de verdade (`@ohrm/oxd` 2.0.3 + o CSS
publicado + este tema), medida no Chromium headless por `getBoundingClientRect`:

- Lista do PIM, 1366 e 1000 px (janela do ERP): linha de 55 px; caixa,
  iniciais, bloco de texto e ações no mesmo eixo (diferença ≤ 0,5 px); botões
  28 × 28 com ícone de 15 px; linhas sem sobreposição; com 1 e com 30 linhas.
- 390 e 760 px (cartões `.--mobile`): uma pessoa por linha, nome em cima,
  Id · cargo · situação · unidade embaixo, ações à direita.
- Seletores: campo 36 px; seta 20 × 20 com 11 px, centrada no campo.
- Também verificadas: Usuários, Folgas (Aprovar/Recusar/…) e Ponto (Ver).

## Como conferir

- `curl -s https://rh.seuposto.app/web/index.php/auth/login | grep br-tema`:
  mostra o `-tN` atual.
- Lista de funcionários (PIM): nome com iniciais, cargo · situação · unidade
  embaixo, ações no hover, "Marcar todos" em cima.
- Folgas › Lista: a situação vira etiqueta colorida.
- Qualquer formulário: botões em cápsula, Salvar laranja à direita.
