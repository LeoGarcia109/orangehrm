# Escalas e regra de ponto no Orange (migração 021)

Construído em 10/12/2026 para que a Sólides Ponto possa ser desligada depois.
Até aqui o Orange supunha 8 horas de segunda a sexta para todo mundo; agora
cada pessoa tem a sua escala, e o ponto é apurado do mesmo jeito que a
Sólides apura. Este documento explica como as escalas do Grupo HRR
funcionam, o que foi construído, como conferir e o que falta.

---

## 1. O que é uma escala

A escala diz **o que cada pessoa deve trabalhar em cada dia**: se é dia de
trabalho ou de folga e, se for de trabalho, de que horas a que horas, com o
intervalo. O ponto compara as batidas com a escala. O que a pessoa trabalha
a mais vira saldo positivo no banco de horas; o que falta vira saldo negativo.

Há três jeitos de uma escala funcionar:

| Jeito | Como decide o dia | Exemplo no HRR |
|---|---|---|
| **Ciclo (12x36)** | Trabalha um dia, folga o outro, sem olhar o dia da semana | Frentista 06:00 às 18:00 |
| **Por dia da semana** | Cada dia da semana tem o seu horário; dia sem horário é folga | Comercial: seg–sex 8h, sábado 4h, domingo folga |
| **Não registra ponto** | Nada é esperado | Sócios, gerentes dispensados do ponto |

## 2. As escalas do HRR (as 50 da Sólides, em 09/12/2026)

| Grupo | Escalas | Ativos na Sólides | Como é |
|---|---|---|---|
| 12x36 | 12 | 165 | Plantão de 12 horas com 1 hora de intervalo (11h trabalhadas), dia sim, dia não. Horários de entrada das 04:00 às 19:00; quatro delas atravessam a meia-noite (12:00–00:00, 13:00–01:00, 18:00–06:00, 19:00–07:00). |
| Comercial | 18 | 69 | Segunda a sexta 8h (com 1 a 2h de almoço) e sábado 4h = 44h por semana. Variações: 7h20 por dia de segunda a sábado; 7h30 + sábado 4h; 8h48 de segunda a sexta sem sábado. |
| Horista | 10 | 12 | Janela curta de 3 a 5 horas, segunda a sábado (uma é só sábado e domingo). |
| Não registra ponto | 1 | 9 | Ninguém espera batida. |
| Sono | 5 | 7 | Escalas do pessoal "Sono" (adm e recepção): segunda a sexta, 9h por dia com um dia de 8h, sem sábado. |
| Estágio | 1 | 4 | Segunda a sexta, 08:00 às 14:00 (6h, sem intervalo). |
| 5 dias (Coaraci) | 1 | 3 | Terça a sábado 05:00–09:00 e 11:00–15:48 (8h48), folga domingo e segunda. |
| Noturna (comercial) | 2 | 2 | 22:00 às 06:20 e 23:50 às 05:50, segunda a sábado. |

As escalas estão em **Ponto › Frequência › Escalas**, com os horários de cada
dia, as horas por semana e quantas pessoas estão em cada uma. Os nomes são os
mesmos da Sólides, com os erros de digitação dela ("7:20- 12:400 as 21;00"),
para casar uma coisa com a outra. **Alguns nomes não dizem o horário real**:
"COMERCIAL 07:00 AS 11:00" é 07:00–11:00 e 12:00–15:30 de segunda a sexta,
e 07:00–11:00 no sábado. O horário certo foi tirado do espelho de ponto, não
do nome.

### Como funciona o 12x36

O 12x36 não olha o dia da semana: é **dia sim, dia não**. Duas pessoas da
mesma escala podem trabalhar em dias trocados — é assim que o posto fica
coberto todo dia. Hoje, na escala 06:00 às 18:00, 21 das 46 pessoas
trabalham num dia e as outras 25 no dia seguinte.

Por isso a escala sozinha não basta: é preciso saber **a fase** de cada
pessoa, isto é, em que dia ela trabalha. No Orange isso é a **data de
referência**: qualquer dia em que a pessoa trabalhou ou vai trabalhar. Dali
o sistema conta dia sim, dia não, para a frente e para trás. Exemplo: com
referência em 02/12, ela trabalha 02, 04, 06… e folga 01, 03, 05… Como
dezembro tem 31 dias, ela folga no dia 31 e trabalha em 01/01 — o ciclo
não "pula" na virada do mês.

Quando há **troca de plantão** (a pessoa passa a trabalhar nos dias da
outra turma), a fase muda. No Orange isso é uma troca de escala com uma data
de referência nova, a partir do dia da troca (ver 4.2).

O plantão que atravessa a meia-noite (18:00 às 06:00) pertence ao dia em que
**começou**: as batidas de 23:35 e de 06:08 da manhã seguinte contam no
mesmo dia. Se a pessoa sai para o intervalo à meia-noite e volta à 01:00, a
volta também é do plantão da véspera.

**No feriado, o 12x36 trabalha normalmente** (o feriado não muda o dia de
plantão nem o previsto). Quem trabalha por dia da semana folga no feriado.

## 3. A regra de ponto

Uma regra só, para todos — a "Regra de Ponto – 2023" da Sólides, que vale
desde 23/02/2026. Está em **Ponto › Frequência › Regra de ponto**.

### O mês do ponto fecha no dia 19

O período do ponto vai do **dia 20 de um mês ao dia 19 do seguinte**. Quem
bate ponto em 20/11 já está no período que fecha em 19/12. É assim que a
folha (espelho) é gerada.

### Tolerância de 5 minutos

No fim do dia, o sistema compara o total trabalhado com o previsto. Se a
diferença, **para mais ou para menos, não passa de 5 minutos, o dia fecha em
zero**. Se passar, conta a diferença **inteira**: 7 minutos de atraso
descontam 7, e não 2. O horário é **flexível**: o que vale é o total do dia,
não a hora exata em que a pessoa chegou. Quem chega 10 minutos atrasado e
sai 10 minutos depois fecha o dia em zero.

### Hora noturna ficta

Pela CLT, a hora da noite (22:00 às 05:00) é mais curta: **52 minutos e 30
segundos valem uma hora**. Na prática, cada 7 minutos trabalhados nessa
faixa rendem 1 minuto a mais. O plantão das 18:00 às 06:00 tem 6 horas na
faixa noturna e ganha 51 minutos por plantão; o das 12:00 à meia-noite tem
2 horas na faixa e ganha 17 minutos. Esses minutos **entram no saldo do
banco de horas** (conferido no espelho: o saldo da Sólides é a diferença do
dia mais a ficta).

### Jornada máxima e descansos

- Jornada máxima: 12 horas no dia.
- Descanso entre jornadas (interjornada): 11 horas.
- Intervalo: 1 hora para quem trabalha mais de 6 horas; 15 minutos de 4 a 6 horas (CLT).

### Banco de horas e validade

Tudo o que sobra ou falta vai para o banco de horas — a hora extra existe na
regra (1ª e 2ª hora a 50%, excedente a 100%), mas está **desligada**: nada é
pago como extra. **Faltas descontam do banco** (um plantão faltado tira 11
horas).

O saldo é guardado por **competência, que é o mês civil** (1 a 30/31), e não
o mês do ponto. Conferido: o saldo de outubro/2026 de uma pessoa na Sólides é
exatamente a soma de 01/10 a 31/10. Cada competência **vale 6 meses**: o
saldo de novembro/2026 vale até maio/2027. O relatório de jornada mostra o
saldo de cada competência do período e marca a vencida.

## 4. O que foi construído

### 4.1 Tabelas (migração 021)

| Tabela | O que guarda |
|---|---|
| `ohrm_br_escala` | A escala: nome (igual ao da Sólides), jeito (CICLO, SEMANAL, NAO_REGISTRA), grupo, dias de trabalho e de folga do ciclo, se trabalha no feriado, ativa |
| `ohrm_br_escala_jornada` | Os horários: um por dia da semana (1 = segunda … 7 = domingo) ou um só para o dia de plantão do ciclo (0); até dois períodos de entrada e saída |
| `ohrm_br_escala_pessoa` | A escala de cada pessoa **a partir de uma data**, com a data de referência do 12x36. Trocar de escala é uma linha nova: o passado continua calculado pela escala antiga |
| `ohrm_br_escala_auditoria` | Quem trocou a escala de alguém, mudou uma escala ou a regra, e quando (antes e depois) |
| `ohrm_br_regra_ponto` | A regra vigente |

A migração também lança os **feriados nacionais de 2026 e 2027** no
calendário do Orange (Folgas › Configurar › Feriados): os 12 do "Calendário
Padrão" da Sólides. Feriados estaduais e municipais (2 de Julho, São João,
padroeiros) o RH lança lá.

### 4.2 Telas (Admin e RH)

Em **Ponto › Frequência**:

- **Escalas** — duas abas.
  - *Escalas*: a lista com horários, horas por semana e pessoas; **Editar**
    abre os horários de cada dia; **Nova escala** cria. Escala não se apaga
    (quem esteve nela no passado continua apontando para ela): fica inativa.
  - *Pessoas*: cada ativo com a escala de hoje, desde quando, de onde veio
    (carga da Sólides ou tela) e, no 12x36, o próximo plantão. **Trocar
    escala** escolhe a escala nova, a data em que começa e, no 12x36, um dia
    de plantão; mostra os próximos plantões que essa fase dá e o histórico,
    onde dá para apagar uma troca lançada errado.
- **Inconsistências** — o mês do ponto, as verificações por pessoa (ver 5),
  com um contador por tipo para filtrar e o detalhe dia a dia.
- **Regra de ponto** — os parâmetros, cada um com a explicação, e os períodos
  (atual e anteriores).
- **Relatório de Jornada** (já existia) — agora abre no mês do ponto atual e,
  para quem tem escala, mostra o dia a dia (previsto, batidas, trabalhado,
  ficta, saldo, situação), o saldo por competência e a validade.

### 4.3 O cálculo

O cálculo fica em `src/plugins/orangehrmAttendancePlugin/Service/Escala/`,
sem banco nem framework (testável sozinho):

- `Jornada` — os horários de um dia, inclusive os que viram a meia-noite.
- `Escala` — o que a pessoa deve em cada dia (ciclo com fase, semana, não registra).
- `RegraPonto` — o mês do ponto (20 a 19), competência e validade do banco.
- `ApuracaoDia` — tolerância, ficta, saldo, intervalo, jornada máxima.
- `ApuracaoPeriodo` — a escala vigente de cada dia, as batidas no dia certo, os totais e o banco por competência.
- `Inconsistencias` — as verificações.
- `EscalaRepositorio` / `ApuracaoService` — leem o banco (batidas, feriados, atestados, férias) e juntam tudo.

O `TimeBankService` (banco de horas) e o relatório de jornada usam esse
cálculo para quem tem escala; quem ainda não tem cai no cálculo antigo (8h
de segunda a sexta).

Não se cobra:
- dia que ainda não chegou (e hoje, antes da primeira batida) — fica "a apurar";
- justificativa **aprovada** na caixa de faltas (até a 029 só atestado e declaração; desde a 030, qualquer motivo);
- férias e folgas agendadas ou gozadas no módulo de Folgas do Orange;
- feriado, para quem trabalha por dia da semana.

Batida **pendente** (fora da cerca, sem foto — migração 022) ou recusada pelo
gestor não entra no cálculo até ser aprovada.

### 4.4 A carga (10/12/2026)

`carga/carga_escalas.py` leu a exportação da Sólides (fora do git) e gravou
a escala de **258 das 271** pessoas ativas, casando por CPF. A fase do 12x36
saiu do relatório "Escala de Trabalho" de dezembro (dias com plantão); para
13 pessoas de férias em dezembro, saiu do espelho de 20/10 a 19/11. O
"Início Vigência" da ficha da Sólides virou a data de início. Pode rodar de
novo: só preenche quem ainda não tem escala. Sem `--aplicar`, só simula.

| Resultado | Pessoas |
|---|---|
| Gravadas | 258 (163 em 12x36 com fase, 95 nas outras) |
| CPF da Sólides que não existe entre os ativos do Orange | 13 |
| Ativos no Orange sem CPF | 3 |
| Ativos no Orange com CPF que não está na Sólides | 3 |
| 12x36 com a fase tirada do espelho (férias em dezembro) | 13 |
| 12x36 com plantões fora do dia-sim-dia-não no espelho (troca de plantão; ficou a fase da maioria) | 7 |
| No relatório de dezembro aparecem como "Sem Escala" (mas a ficha tem escala) | 6 |

O relatório com os nomes fica em
`~/solides-exportacao/carga-escalas-relatorio.txt` (fora do git).

## 5. As inconsistências

As seis verificações da Sólides, com os limites da regra, mais três que o
Orange precisa:

| Verificação | O que quer dizer |
|---|---|
| **Falta** | Dia de trabalho na escala, nenhuma batida, sem atestado nem férias |
| **Falta de intervalo** | Trabalhou mais de 6h e o maior intervalo foi menor que 1h (ou mais de 4h sem 15 min) |
| **Hora extra acima de 2h no dia** | Trabalhou mais de 2h além do previsto no dia (fora a ficta) |
| **Hora extra acima de 10h na semana** | A soma do que passou do previsto, de segunda a domingo, passou de 10h |
| ~~Saldo negativo acima de 2h no dia~~ | **Descartado pelo RH em 11/12/2026 (030)**: desligado na Regra de ponto; o negativo é descontado na folha no fechamento |
| **Interjornada menor que 11h** | Da última saída de um dia à primeira entrada do dia seguinte, menos de 11h de descanso |
| Jornada acima de 12h *(Orange)* | Trabalhou mais que a jornada máxima |
| Entrada sem saída *(Orange)* | Ficou uma batida sem par |
| 12x36 sem fase *(Orange)* | A pessoa está numa escala 12x36 sem data de referência |

Enquanto a Sólides estiver no ar quase ninguém bate ponto no Orange, então a
tela mostra, por padrão, **só quem já bate ponto no Orange** no período.
Desmarcando, aparecem todos — e todo dia de trabalho vira falta.

## 6. Como conferir

### Na tela

1. **Ponto › Frequência › Escalas**, aba *Escalas*: devem aparecer 50, e
   a soma da coluna Pessoas, 258. A "ESCALA 12X36 06:00 ÀS 18:00" tem 46.
2. Aba *Pessoas*, filtro *Sem escala*: 6 pessoas (as 3 sem CPF e as 3 que não
   estão na Sólides). Escolha uma pessoa do 12x36 e confira o **Próximo
   plantão** com o relatório "Escala de Trabalho" de dezembro da Sólides.
3. **Relatório de Jornada**: escolha uma pessoa com escala; o período já vem
   20/11 a 19/12; o dia a dia mostra o previsto de cada dia e "a apurar" do
   dia de hoje em diante.
4. **Regra de ponto**: tolerância 5, fecha no dia 19, noturna 22:00–05:00 com
   ficta, validade 6 meses, hora extra desligada.

### No banco

```sql
-- escalas e pessoas
SELECT e.categoria, COUNT(DISTINCT e.id) escalas, COUNT(p.id) pessoas
  FROM ohrm_br_escala e LEFT JOIN ohrm_br_escala_pessoa p ON p.escala_id = e.id
 GROUP BY e.categoria;

-- quem trabalha amanha no 12x36 (dia sim, dia nao a partir da referencia)
SELECT e.nome, COUNT(*) pessoas,
       SUM(MOD(DATEDIFF(CURDATE() + INTERVAL 1 DAY, p.data_referencia), 2) = 0) trabalham_amanha
  FROM ohrm_br_escala_pessoa p JOIN ohrm_br_escala e ON e.id = p.escala_id
 WHERE e.tipo = 'CICLO' GROUP BY e.nome;

-- ativos sem escala
SELECT emp_number FROM hs_hr_employee h
 WHERE termination_id IS NULL AND purged_at IS NULL
   AND NOT EXISTS (SELECT 1 FROM ohrm_br_escala_pessoa p WHERE p.emp_number = h.emp_number);

-- quem mexeu
SELECT * FROM ohrm_br_escala_auditoria ORDER BY em DESC LIMIT 20;
```

### Contra o espelho da Sólides

`carga/confere_espelho.py` pega uma pessoa de cada escala pedida no espelho
da Sólides, passa as batidas dela pelo cálculo do Orange (com a escala e a
fase gravadas no Orange) e compara o saldo dia a dia. Não grava nada e não
mostra nome nem CPF:

```bash
cd br-customizations/attendance-br/carga
python3 confere_espelho.py ~/solides-exportacao/16-espelhos/16-espelho-2026-10-20_a_2026-11-19.pdf \
  ~/solides-exportacao/01-colaboradores-ativos.xlsx \
  "ESCALA 12X36 06:00 ÀS 18:00" "ESCALA 18:00 ÁS 06:00" "COMERCIAL 08:00 ÁS 18:00"
```

Resultado em 10/12/2026, período 20/10 a 19/11/2026, uma pessoa por escala:

| Escala | Dias iguais | Saldo Sólides | Saldo Orange |
|---|---|---|---|
| 12x36 18:00 às 06:00 (noturna) | 31 de 31 | 14:25 | 14:25 |
| 12x36 07:00 às 19:00 | 31 de 31 | 06:27 | 06:27 |
| 12x36 19:00 às 07:00 | 31 de 31 | -01:25 | -01:25 |
| 12x36 12:00 às 00:00 | 31 de 31 | 00:16 | 00:16 |
| 12x36 09:00 às 21:00 | 31 de 31 | 01:08 | 01:08 |
| Comercial 08:00 às 18:00 | 31 de 31 | 53:18 | 53:18 |
| Comercial 06:00 às 16:00 | 31 de 31 | 01:34 | 01:34 |
| Horista 16:00 às 20:00 | 31 de 31 | 18:01 | 18:01 |
| Sono ADM | 31 de 31 | 00:00 | 00:00 |
| 12x36 06:00 às 18:00 | 28 de 31 | 05:22 | 16:22 |
| 12x36 13:00 às 01:00 | 30 de 31 | 20:46 | 09:46 |
| 5 dias (Coaraci) | 17 de 31 | 02:24 | -09:20 |

As três diferenças não são do cálculo:
- **12x36 06:00 às 18:00**: a pessoa trocou de plantão em 17/11. O Orange usa
  a fase de dezembro para todo o passado; os 3 dias depois da troca mudam.
- **12x36 13:00 às 01:00**: no feriado de Finados a Sólides não previu o
  plantão (o trabalho virou crédito inteiro). No 12x36 em geral a Sólides
  prevê o plantão no feriado, como o Orange: foram 225 de 229 plantões em
  feriado nos espelhos de 20/09 a 19/11.
- **Coaraci**: a pessoa estava em outra escala em outubro e novembro (7h20 de
  segunda a sábado) e passou aos 5 dias em dezembro.

Antes disso, a regra de cálculo foi conferida em **4.010 dias** do espelho de
20/10 a 19/11 (todos os dias com batidas e sem ajuste): em todos, o saldo da
Sólides é exatamente *diferença com tolerância de 5 min + minutos noturnos ÷ 7*.

## 7. Diferenças entre a Sólides e o Orange

| Assunto | Sólides | Orange |
|---|---|---|
| Ajustes (atestado, abono, folga, compensação, falta justificada) | 11 motivos de ajuste, cada um abona ou não | Desde a 030, **toda justificativa aprovada** na caixa de faltas abona (abono aprovado = abono; não aprovado = falta); férias e folgas do módulo Folgas também |
| Feriado municipal/estadual | Ajuste "FERIADO" lançado à mão | Lançar o feriado em Folgas › Feriados |
| Horário por pessoa | A escala é por pessoa (o espelho mostra o quadro de cada um) | A escala é compartilhada; horário diferente = outra escala |
| Troca de plantão | Ajuste no dia | Troca de escala com nova data de referência |
| Saldo vencido | Some do saldo "não vencido" | Configurável desde a 030: fica no saldo marcado (padrão) ou sai do saldo. Ver MODALIDADE-E-BANCO-DE-HORAS.md |
| Fechamento automático a cada 90 dias | Existe | Não existe |
| Alerta diário por e-mail | Existe | **Pendente** — por enquanto, a tela Inconsistências |
| Saldos anteriores do banco | Desde o início da vigência | **Não importados** (decisão: entram na véspera da troca) |

## 8. Pendente

- **Alerta diário por e-mail** das inconsistências a gestores e RH.
- **Importar os saldos** do banco de horas por competência na véspera da troca
  (`11-banco-de-horas-por-competencia.csv`).
- **Motivos de ajuste** da Sólides (abono, folga, compensação, falta
  justificada abonada ou não, licença gala, suspensão…).
- O que fazer com o **saldo vencido** (pagar, zerar, compensar).
- Fechamento do período (travar o mês depois de assinado).
- A tela padrão do Orange (Ponto › Registros) ainda soma batidas pendentes no total do dia.
- As 13 pessoas da Sólides que não casaram por CPF e as 6 do Orange sem escala.

## 9. Perguntas que só o RH responde

> **Respondidas em 11/12/2026 (migração 030, ver `MODALIDADE-E-BANCO-DE-HORAS.md`):**
> 1 (vencido: configurável, padrão fica no saldo marcado — decisão final em aberto),
> 2 (alerta de negativo > 2h no dia: **descartado**), 3 (abono aprovado = abono,
> não aprovado = falta), 4 (12x36 trabalha normal no feriado e não recebe por feriado).

1. **Saldo vencido**: quando uma competência passa de 6 meses, o saldo é pago
   como hora extra, zerado ou compensado? E o negativo vencido?
2. **Saldo negativo acima de 2h**: na Sólides esse alerta é por dia (como
   ficou no Orange) ou pelo saldo acumulado?
3. **Falta justificada** e **"Outro"** aprovados na caixa de faltas devem abonar
   o dia? (Hoje só atestado e declaração abonam.)
4. **12x36 no feriado**: a regra é trabalhar normalmente (como em 225 de 229
   plantões em feriado na Sólides)? A "ESCALA 12X36 13:00 AS 01:00" não previu o plantão
   em Finados — é de propósito?
5. As **7 pessoas do 12x36 com troca de plantão** no espelho e as **6 que
   aparecem "Sem Escala"** no relatório de dezembro: a escala e a fase
   gravadas estão certas? (lista em `carga-escalas-relatorio.txt`)
6. **Horário por pessoa**: alguém tem horário diferente do da escala dele? No
   Orange isso pede uma escala própria.
7. Quais **feriados municipais e estaduais** valem para cada posto (2 de
   Julho, São João, padroeiros de Ilhéus, Itabuna, Uruçuca, Coaraci…)?
