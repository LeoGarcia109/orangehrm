# Modalidade e banco de horas (migração 030)

Construído em 11/12/2026 com as regras que o Leandro aprovou a partir das
respostas do Ruan (RH). Duas coisas:

1. **Modalidade** na ficha: *Integral* (padrão) ou *Horista*, no lugar dos
   cargos duplicados "... HORISTA".
2. **Banco de horas** do RH: saldo por pessoa e por período, hora extra paga
   (sai do banco), estorno e o fechamento do dia 19, com o negativo a
   descontar na folha.

O Orange é dono da vida do funcionário (cadastro, ponto). O desconto e o
pagamento em si são feitos na folha, fora do Orange.

---

## 1. As regras

| Regra | Como ficou |
|---|---|
| Modalidade | Campo **Modalidade** em PIM › (pessoa) › Trabalho, ao lado de "Situação do emprego": Integral ou Horista. Pessoa nova nasce Integral. |
| Cargo "X HORISTA" | Vira cargo "X" + modalidade Horista. O cargo antigo é desativado (o "excluir" do Orange, que mantém a linha) só se nada mais aponta para ele. |
| Validade do banco | 6 meses por competência (mês civil), como já estava na 021. |
| Crédito vencido | **Configurável** (Regra de ponto › Crédito vencido): *fica no saldo, marcado* (padrão) ou *sai do saldo* (perdido). Decisão de negócio em aberto (ver 7). |
| Hora extra paga | O RH lança em Banco de horas › "Lançar hora extra paga": as horas **saem do banco**, do crédito mais antigo primeiro. Não dá para pagar mais que o crédito. |
| Saldo negativo | No fechamento do dia 19, o negativo que sobrou é **descontado do salário**. "Registrar fechamento" lança o desconto no banco, que zera o negativo. |
| Alerta "negativo > 2h no dia" | **Descartado**: desligado na Regra de ponto (pode ser religado lá). |
| Abono | Justificativa **aprovada** na caixa de faltas abona o dia, qualquer motivo (atestado, declaração, falta justificada, outro). Pendente ou recusada = falta (desconta do banco e, no fim, do salário). |
| 12x36 no feriado | Trabalha normal e não recebe por feriado: o feriado não muda o previsto do 12x36 (já era assim na 021); nada no Orange paga feriado. |
| Batida | **O RH nunca altera a batida.** Tudo do banco é movimento novo; estorno é outro movimento, de sinal contrário. |

## 2. O que tem que ser verdade

1. Ninguém tem cargo "... HORISTA" ativo: quem era horista está no cargo base
   com modalidade Horista.
2. Todo movimento do banco tem pessoa, tipo, minutos com o sinal do tipo,
   competência, período, quem lançou e quando. Nenhum movimento é alterado
   nem apagado (gatilhos no banco recusam `UPDATE` e `DELETE`).
3. Cada movimento é estornado no máximo uma vez, e estorno não se estorna.
4. Saldo de uma pessoa = saldo apurado pelas batidas (desde o início do banco)
   + soma dos movimentos − crédito perdido por vencimento (só no modo "sai do
   saldo"). A ordem só decide **de qual competência** sai cada débito (o mais
   antigo primeiro), não o total.
5. Depois de registrar o fechamento de um período, o negativo daquele período
   é zero. Registrar de novo não lança nada, a não ser que uma batida do
   período tenha mudado depois (aí entra só a diferença).
6. Hora extra paga nunca deixa o banco negativo.
7. Toda troca de modalidade tem uma linha em `ohrm_br_modalidade_historico`;
   todo movimento e toda mudança da regra têm uma linha em
   `ohrm_br_escala_auditoria`.

## 3. Como o saldo é calculado

- **Início do banco** (Regra de ponto › "Começa no Orange em"): o dia em que
  o banco passa a contar no Orange, isto é, a troca da Sólides. Antes dele,
  nada é apurado (senão todo dia sem batida no Orange viraria falta). **Sem o
  início definido**, a tela conta do início do mês do ponto atual e avisa; o
  fechamento não pode ser registrado. O saldo de antes, da Sólides, entra
  como movimento *Saldo trazido da Sólides* (tipo `SALDO_INICIAL`) quando a
  importação for feita (pendente).
- **Apurado**: o saldo de cada dia, como na 021 (tolerância de 5 min, ficta
  noturna, faltas), somado por competência (mês civil). Vai até a **véspera**
  (hoje ainda não acabou) ou até o fim do período, se já acabou.
- **Movimentos** do RH:

  | Tipo | Sinal | Quando |
  |---|---|---|
  | `HE_PAGA` — Hora extra paga | − | O RH pagou horas na folha de um período |
  | `DESCONTO_FOLHA` — Negativo descontado na folha | + | Registrar fechamento |
  | `SALDO_INICIAL` — Saldo trazido da Sólides | ± | Importação (pendente; sem tela) |
  | `ESTORNO` | contrário do original | Desfaz um lançamento errado, com motivo |

- **Combinação (PEPS)**: as competências vão em ordem; em cada uma entra
  primeiro o apurado do mês e depois os movimentos daquela competência. Um
  crédito primeiro cobre o negativo acumulado; o que sobra vira crédito
  daquela competência. Um débito (mês negativo, hora extra paga) consome o
  crédito mais antigo primeiro; o que não tem crédito vira negativo.
- **A hora extra paga** conta no último dia do período a que se refere (ou
  hoje, se o período ainda corre), na competência desse dia. O estorno entra
  na mesma competência e no mesmo período do original, com a data do dia do
  estorno.
- **Vencimento**: a competência de novembro/2026 vale até maio/2027 (6
  meses). Em junho/2027 ela está vencida. Com *fica no saldo*, ela continua
  somando, marcada em vermelho, e por ser a mais antiga é a primeira a ser
  usada por um negativo ou por hora extra paga (que é o jeito de pagar o
  vencido). Com *sai do saldo*, ela sai no primeiro mês depois da validade e
  aparece como "perdido".

O cálculo está em `Service/Escala/BancoDeHoras.php` (sem banco de dados,
testado em `test/Service/Escala/BancoDeHorasTest.php`); quem lê o banco e
grava os movimentos é `BancoHorasService.php` e `BancoHorasRepositorio.php`.

## 4. Telas

**PIM › (pessoa) › Trabalho › Modalidade**: Integral ou Horista. Salvar a
ficha com a modalidade trocada grava o histórico (quem, de que para que,
quando) e avisa o ERP como qualquer outra mudança da ficha.

**Ponto › Frequência › Banco de horas** (Admin e RH), três abas, com o mês do
ponto e a busca por nome:

- **Saldo** — por pessoa: o que vinha de antes do período, o apurado no
  período, os lançamentos do RH, o saldo e o vencido. Clicar abre o crédito
  por competência com a validade, o negativo e o que foi perdido. "Pagar HE"
  em quem tem crédito. Horista aparece marcado. Por padrão, só quem já bate
  ponto no Orange (ou tem lançamento).
- **Fechamento do dia 19** — o banco no último dia do período: negativo a
  descontar, já descontado, hora extra paga e vencido; total a descontar;
  **Baixar CSV** (para a contabilidade); **Registrar fechamento** (só depois
  do dia 19 e com o início do banco definido).
- **Lançamentos** — todos os movimentos do período com quem lançou e quando;
  **Estornar** pede o motivo.

**Ponto › Frequência › Regra de ponto** ganhou: "Começa no Orange em",
"Crédito vencido" e o interruptor do alerta de negativo no dia (desligado).

APIs (Admin e RH):

```
GET  /api/v2/attendance/br/banco-horas?dia=AAAA-MM-DD&comBatidas=true&empNumber=
GET  /api/v2/attendance/br/banco-horas/movimentos?periodoFim=&empNumber=&tipo=
POST /api/v2/attendance/br/banco-horas/movimentos
     {"tipo":"HE_PAGA","empNumber":1,"minutos":120,"dia":"2026-12-19","observacao":"..."}
     {"tipo":"ESTORNO","estornoDe":10,"observacao":"motivo"}
GET  /api/v2/attendance/br/banco-horas/fechamento?dia=
POST /api/v2/attendance/br/banco-horas/fechamento {"dia":"2026-12-19"}
PUT  /api/v2/pim/employees/{empNumber}/job-details  (+ "modalidade": "INTEGRAL"|"HORISTA"; sem ele, não muda)
```

`GET /br/erp/pessoas` (leitura assinada do ERP) passou a trazer `modalidade`
em cada pessoa. O ERP de hoje ignora o campo.

## 5. A conversão dos cargos (feita pela migração)

Levantamento no banco de produção em 11/12/2026 (antes da migração):

| Cargo | Pessoas | Ativos | Outras referências |
|---|---|---|---|
| FRENTISTA HORISTA (id 71) | 3 | 3 | nenhuma (vagas, KPI, avaliação, perfil do cargo, anexos: 0) |

Foi o único cargo "... HORISTA" dos 22. As 3 pessoas (emp_number 325, 507 e
509) passam para **FRENTISTA** (id 64) com modalidade Horista, e o cargo 71
fica desativado. O backup de cada uma (cargo e modalidade de antes) fica em
`ohrm_br_030_cargo_horista_backup`, e o histórico em
`ohrm_br_modalidade_historico` (origem `MIGRACAO_030`).

Para o RH conferir: a pessoa 509 tinha cargo de horista mas está na escala
"ESCALA 12X36 06:00 ÀS 18:00"; as outras duas estão em escalas HORISTA. Das
12 pessoas em escalas HORISTA, só 2 tinham o cargo de horista: a modalidade
das outras 10 fica Integral até o RH mudar na ficha.

O ERP recebe o cargo novo ("FRENTISTA") na conferência diária (a migração
mexe direto no banco e não dispara o aviso imediato).

## 6. Como conferir

### No banco

```sql
-- 1. ninguem em cargo "... HORISTA" ativo; horistas por cargo
SELECT j.job_title, j.is_deleted, e.modalidade, COUNT(*) FROM hs_hr_employee e
  JOIN ohrm_job_title j ON j.id = e.job_title_code
 WHERE e.termination_id IS NULL GROUP BY 1, 2, 3 ORDER BY 1;
SELECT * FROM ohrm_br_030_cargo_horista_backup;

-- 2. movimentos com o sinal certo e estorno no maximo uma vez (deve voltar vazio)
SELECT * FROM ohrm_br_banco_horas_movimento
 WHERE (tipo = 'HE_PAGA' AND minutos >= 0) OR (tipo = 'DESCONTO_FOLHA' AND minutos <= 0);
SELECT estorno_de, COUNT(*) FROM ohrm_br_banco_horas_movimento
 WHERE estorno_de IS NOT NULL GROUP BY 1 HAVING COUNT(*) > 1;

-- 3. o que foi lancado num periodo, por tipo
SELECT tipo, COUNT(*), SUM(minutos) / 60 horas FROM ohrm_br_banco_horas_movimento
 WHERE periodo_fim = '2026-12-19' GROUP BY tipo;

-- 4. os gatilhos estao la (2 no movimento, 2 no historico da modalidade)
SHOW TRIGGERS WHERE `Table` IN ('ohrm_br_banco_horas_movimento', 'ohrm_br_modalidade_historico');

-- 5. a regra
SELECT bh_inicio, bh_vencimento, bh_validade_meses, alerta_saldo_negativo_ativo FROM ohrm_br_regra_ponto WHERE ativa = 1;

-- 6. quem mexeu
SELECT * FROM ohrm_br_escala_auditoria WHERE acao LIKE 'BH_%' ORDER BY em DESC LIMIT 20;
SELECT * FROM ohrm_br_modalidade_historico ORDER BY em DESC LIMIT 20;
```

### Na tela

1. Ficha de uma das 3 pessoas convertidas › Trabalho: cargo Frentista,
   Modalidade Horista.
2. Admin › Cargos: "FRENTISTA HORISTA" não aparece na lista.
3. Ponto › Frequência › Regra de ponto: "Crédito vencido" = fica no saldo;
   alerta de negativo desligado; "Começa no Orange em" vazio até o RH definir.
4. Ponto › Frequência › Inconsistências: não aparece mais "Saldo negativo
   acima do limite no dia".
5. Banco de horas › Saldo: para cada pessoa, *Vinha de antes* + *Apurado* +
   *Lançamentos* = *Saldo* (menos o perdido, no modo "sai do saldo").

### Testes

```bash
# sem banco (inclui BancoDeHorasTest e as inconsistencias)
docker run --rm -v $PWD:/app -v ~/orangehrm-repo/src/vendor:/app/src/vendor:ro -w /app orangehrm/orangehrm:latest \
  php /app/src/vendor/bin/phpunit -c /app/br-customizations/tests/phpunit-nodb.xml
cd src/client && npx jest src/orangehrmAttendancePlugin/pages/escala

# com banco DESCARTAVEL (copia do de producao num container a parte; nunca o orangehrm-db)
docker run -d --name ohrm-teste-030 -e MYSQL_ROOT_PASSWORD=teste030 -e MYSQL_DATABASE=orangehrm mysql:8.0
docker exec orangehrm-db mysqldump -uroot -p"$SENHA" --single-transaction --routines --triggers --set-gtid-purged=OFF orangehrm \
  | docker exec -i ohrm-teste-030 mysql -uroot -pteste030 orangehrm
docker exec -i ohrm-teste-030 mysql -uroot -pteste030 orangehrm < br-customizations/attendance-br/migrations/030_modalidade_banco_horas.sql
docker network create ohrm-teste-net; docker network connect ohrm-teste-net ohrm-teste-030
docker run --rm --network ohrm-teste-net -v $PWD:/app -v ~/orangehrm-repo/src/vendor:/app/src/vendor:ro \
  -e DB_HOST=ohrm-teste-030 -e DB_PASS=teste030 -e BR_TESTE_DESCARTAVEL=1 orangehrm/orangehrm:latest \
  php /app/br-customizations/tests/integracao/banco_horas_030.php
docker rm -f ohrm-teste-030; docker network rm ohrm-teste-net
```

Resultado em 11/12/2026: 603 testes sem banco ok; jest ok; o teste com banco
(27 conferências: saldo, hora extra paga, limite do crédito, estorno com e
sem motivo, estorno em dobro, gatilho que impede apagar, fechamento antes do
fim do período, fechamento do período 20/10–19/11 com o desconto, fechar de
novo sem lançar nada, fechamento sem início do banco) **tudo certo**. A
migração foi aplicada duas vezes seguidas (não duplica nada), desfeita e
aplicada de novo na cópia. Nenhum usuário foi criado e nenhuma tela foi
aberta com usuário de pessoa real.

## 7. O que fazer quando quebra

| Sintoma | Causa provável | O que fazer |
|---|---|---|
| Ficha do funcionário dá erro 500 depois da publicação | Código publicado antes da migração (a entidade lê `modalidade`) | Aplicar a 030; limpar `src/cache/doctrine_metadata` |
| Modalidade salva mas volta "Integral" | Cache de metadados do Doctrine | Limpar `doctrine_metadata`, `doctrine_queries` e `orangehrm` (README, "Coluna nova numa entidade") |
| Saldo enorme negativo para todo mundo | Início do banco vazio ou antes da troca da Sólides: dias sem batida no Orange viram falta | Definir "Começa no Orange em" com o dia da troca; usar o filtro "Só quem já bate ponto no Orange" |
| Lançou hora extra errada | — | Lançamentos › Estornar (com motivo) e lançar de novo. Nunca apagar no banco: o gatilho recusa e a trilha se perde |
| Fechamento registrado errado | Ex.: registrado antes de o RH conferir | Estornar cada desconto em Lançamentos; o fechamento pode ser registrado de novo |
| Uma batida do período fechado mudou depois do fechamento | Correção do funcionário (entra na hora, 029) | A aba Fechamento volta a mostrar a diferença; registrar de novo lança só a diferença (ou, se ficou positivo, estornar o desconto e lançar de novo) |
| "Movimento nao se altera (estorne)" num script | Gatilho da 030 | É de propósito. Estorno é movimento novo |
| ERP ainda mostra "FRENTISTA HORISTA" | A migração não dispara o aviso | Esperar a conferência diária ou salvar a ficha da pessoa no Orange (dispara o aviso) |

**Desfazer**: voltar o código e rodar `030_modalidade_banco_horas_desfaz.sql`
(apaga os movimentos e o histórico: backup antes). Quem ainda está no cargo
que a 030 deu volta ao "X HORISTA", que é reativado.

## 8. Decisões tomadas aqui (para o Leandro confirmar)

1. **Crédito vencido**: configurável; padrão *fica no saldo, marcado*. Ele
   é o primeiro a ser usado por negativo ou hora extra paga. Pela CLT (art.
   59 §5), o banco por acordo individual tem que compensar em até 6 meses, e
   a leitura comum é que o que não foi compensado se paga como hora extra: o
   jeito de fazer isso aqui é o RH lançar a hora extra paga, que consome o
   vencido primeiro. A outra opção (*sai do saldo*) faz a pessoa perder as
   horas — vale confirmar com a contabilidade.
2. **Início do banco**: o banco só conta a partir de um dia definido na regra
   (a troca da Sólides). Sem ele, o fechamento fica travado.
3. **Hora extra paga** não pode passar do crédito (pagar mais deixaria o banco
   negativo, e o negativo seria descontado do salário).
4. **Abono**: toda justificativa aprovada abona, inclusive "falta
   justificada" e "outro" (até a 029, só atestado e declaração).
5. **Horista no banco**: o horista continua com banco de horas pela escala
   dele (como na Sólides). Se o horista deve receber exatamente as horas
   trabalhadas, sem banco, é decisão do RH.
6. **Desligados** não entram na tela do banco (o acerto é na rescisão).
7. A data em que a hora extra paga conta é o último dia do período a que se
   refere (ou hoje, se o período ainda corre).

## 9. Pendências

- Importar o saldo da Sólides por competência (`SALDO_INICIAL`) na véspera da
  troca e definir "Começa no Orange em".
- O ERP receber a modalidade e o fechamento (ver o relatório da 030).
- Travar o mês depois do fechamento (hoje a correção do funcionário ainda
  muda o passado; a tela mostra a diferença).

## 10. Publicar (passo a passo, com backup)

Quem publica faz o merge de `br-modalidade-bh` em `seu-posto-tema` antes (um
branch de cada vez). A ordem importa: **migração antes do código**.

```bash
cd ~/orangehrm-repo            # ja' com o merge feito em seu-posto-tema
QUANDO=$(date +%Y%m%d_%H%M%S); B=~/orangehrm/backups

# 1. Backup: banco inteiro, plugins de Ponto e PIM, e o frontend publicado
docker exec orangehrm-db mysqldump -uroot -p'<senha root>' --single-transaction --routines --triggers \
  --set-gtid-purged=OFF orangehrm | gzip > $B/orangehrm_antes_030_$QUANDO.sql.gz
docker exec orangehrm-web tar czf - -C /var/www/html/src/plugins orangehrmAttendancePlugin > $B/attendance_plugin_antes_030_$QUANDO.tar.gz
docker exec orangehrm-web tar czf - -C /var/www/html/src/plugins orangehrmPimPlugin > $B/pim_plugin_antes_030_$QUANDO.tar.gz
docker exec orangehrm-web tar czf - -C /var/www/html/web dist > $B/web_dist_antes_030_$QUANDO.tar.gz
ls -la $B/*antes_030_$QUANDO*        # conferir que nao estao vazios

# 2. Migracao (como root: cria gatilhos, e o binlog esta ligado)
docker exec -i orangehrm-db mysql -uroot -p'<senha root>' --default-character-set=utf8mb4 orangehrm \
  < br-customizations/attendance-br/migrations/030_modalidade_banco_horas.sql
docker exec orangehrm-db mysql -uroot -p'<senha root>' orangehrm -e "
  SELECT * FROM ohrm_br_030_cargo_horista_backup;
  SELECT id, job_title, is_deleted FROM ohrm_job_title WHERE id IN (64, 71);
  SHOW TRIGGERS WHERE \`Table\` LIKE 'ohrm_br_%';"
# esperado: 3 pessoas (325, 507, 509) de 71 para 64; 71 com is_deleted = 1; 4 gatilhos

# 3. Frontend (do branch ja' mesclado, para levar o tema escuro junto) e PHP
cd src/client && yarn build && cd ../..
docker cp web/dist/. orangehrm-web:/var/www/html/web/dist/
docker cp src/plugins/orangehrmAttendancePlugin/. orangehrm-web:/var/www/html/src/plugins/orangehrmAttendancePlugin/
docker cp src/plugins/orangehrmPimPlugin/. orangehrm-web:/var/www/html/src/plugins/orangehrmPimPlugin/

# 4. Proxies do Doctrine (a entidade Employee ganhou um metodo), autoload, permissoes e caches
docker exec orangehrm-web bash -c "
  chown -R www-data:www-data /var/www/html/web/dist/ /var/www/html/src/plugins/ &&
  chmod -R 755 /var/www/html/web/dist/ &&
  cd /var/www/html/src && php composer.phar dump-autoload &&
  rm -rf /var/www/html/src/cache/orangehrm/* /var/www/html/src/cache/doctrine_metadata/* /var/www/html/src/cache/doctrine_queries/* &&
  chown -R www-data:www-data /var/www/html/src/cache/"
docker exec -u www-data orangehrm-web sh -c "cd /var/www/html && php bin/console orm:generate-proxies"

# 5. Conferir (sem login): as telas respondem (302 para o login, nao 500)
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8090/web/index.php/attendance/brBancoHoras
docker logs --since 5m orangehrm-web 2>&1 | grep -i "fatal\|exception" | tail
```

Depois, na tela (Leandro ou RH, com o próprio usuário): seção 6 "Na tela".
O RH define "Começa no Orange em" quando a Sólides for desligada.

**Voltar** (se der errado): restaurar os tar.gz dos plugins e do dist com
`docker exec -i orangehrm-web tar xzf - -C <pasta> < arquivo`, limpar os
caches como no passo 4 e rodar `030_modalidade_banco_horas_desfaz.sql` (ou
restaurar o `orangehrm_antes_030_*.sql.gz`).
