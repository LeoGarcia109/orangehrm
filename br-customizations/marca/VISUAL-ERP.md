# O Orange com o visual do ERP

O Orange (rh.seuposto.app) veste o visual do portal do RH do ERP. Tudo mora
em dois arquivos estáticos, sem recompilar o cliente:

- `web/br-tema/tema.css`: os materiais e as sobrescritas dos componentes `oxd`.
- `web/br-tema/no-erp.js`: marca os papéis das células das tabelas e as
  situações, e dentro do ERP conta o nome da página à janela.

Os dois entram por `src/plugins/orangehrmCorePlugin/templates/base.html.twig`,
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

- **Tema escuro.** O ERP tem; o Orange fica claro mesmo com o ERP escuro. As
  telas BR do Orange (formulários, avaliações, celular, cercas, escalas) têm
  cores escritas à mão no componente: cerca de 130 fundos `#fff` e 128
  laranjas `#ff7b1d` em `app.css`. Um escuro por cima deixaria painéis brancos
  soltos. Para ligar, essas telas precisam passar a usar variáveis primeiro.
- **Ordenar pelo cabeçalho.** A faixa de colunas saiu (o padrão do ERP não
  tem). As listas do Orange ordenam pelo nome por padrão; o filtro continua.
- **Telas BR por dentro** (Escalas, Cercas por pessoa, Pendências, Pedidos de
  correção, formulários, celular): herdam os campos, botões e tabelas `oxd`
  que usarem. O que elas desenham à mão (cartões, chips, cores) só muda
  editando o componente.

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
