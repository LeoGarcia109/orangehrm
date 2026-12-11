<!--
/**
 * OrangeHRM is a comprehensive Human Resource Management (HRM) System that captures
 * all the essential functionalities required for any enterprise.
 * Copyright (C) 2006 OrangeHRM Inc., http://www.orangehrm.com
 *
 * OrangeHRM is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either
 * version 3 of the License, or (at your option) any later version.
 *
 * OrangeHRM is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with OrangeHRM.
 * If not, see <https://www.gnu.org/licenses/>.
 */
 -->

<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">Regra de ponto</oxd-text>
      <p class="br-escala__ajuda">
        Uma regra só, para todos (como na Sólides). Ela diz quando o mês do
        ponto fecha, quanto atraso é perdoado, como conta a hora da noite e por
        quanto tempo o banco de horas vale.
      </p>
      <oxd-divider />

      <oxd-text v-if="!regra" tag="p">Carregando…</oxd-text>
      <template v-else>
        <div class="br-escala__form">
          <label>
            Nome da regra
            <input v-model="regra.nome" class="br-escala__campo" />
          </label>
        </div>

        <div class="br-escala__secao">Mês do ponto</div>
        <div class="br-escala__form">
          <label>
            Fecha no dia
            <input
              v-model.number="regra.diaFechamento"
              type="number"
              min="1"
              max="28"
              class="br-escala__campo"
            />
          </label>
        </div>
        <p class="br-escala__ajuda">
          Fechando no dia {{ regra.diaFechamento }}, o mês do ponto vai do dia
          {{ regra.diaFechamento + 1 }} de um mês ao dia
          {{ regra.diaFechamento }} do seguinte. Atual:
          <b v-if="periodos[0]"
            >{{ dataBr(periodos[0].inicio) }} a {{ dataBr(periodos[0].fim) }}</b
          >. Anteriores:
          {{
            periodos
              .slice(1, 4)
              .map((p) => `${dataBr(p.inicio)}–${dataBr(p.fim)}`)
              .join('; ')
          }}.
        </p>

        <div class="br-escala__secao">Tolerância</div>
        <div class="br-escala__form">
          <label>
            Minutos
            <input
              v-model.number="regra.toleranciaMin"
              type="number"
              min="0"
              max="60"
              class="br-escala__campo"
            />
          </label>
        </div>
        <p class="br-escala__ajuda">
          Se no fim do dia a diferença entre o trabalhado e o previsto, para
          mais ou para menos, não passa de {{ regra.toleranciaMin }} minutos, o
          dia fecha em zero. Passou, conta a diferença inteira (7 minutos de
          atraso descontam 7, não 2). O horário é flexível: o que vale é o total
          do dia, não a hora exata de chegada.
        </p>

        <div class="br-escala__secao">Hora noturna</div>
        <div class="br-escala__form">
          <label>
            Começa
            <input
              v-model="regra.noturnaInicio"
              class="br-escala__campo br-escala__hora"
            />
          </label>
          <label>
            Termina
            <input
              v-model="regra.noturnaFim"
              class="br-escala__campo br-escala__hora"
            />
          </label>
          <label class="br-escala__check">
            <input v-model="regra.noturnaFicta" type="checkbox" />
            Hora ficta (52min30s valem 1h)
          </label>
        </div>
        <p class="br-escala__ajuda">
          Pela CLT a hora da noite é mais curta: 52 minutos e 30 segundos contam
          como uma hora. Na prática, cada 7 minutos trabalhados entre
          {{ regra.noturnaInicio }} e {{ regra.noturnaFim }} rendem 1 minuto a
          mais, que entra no saldo do dia. Quem faz 18:00 às 06:00 trabalha 6h
          na faixa noturna e ganha 51 minutos por plantão.
        </p>

        <div class="br-escala__secao">Jornada</div>
        <div class="br-escala__form">
          <label>
            Máxima no dia
            <input
              v-model="hora.jornadaMaximaMin"
              class="br-escala__campo br-escala__hora"
            />
          </label>
          <label>
            Descanso mínimo entre jornadas
            <input
              v-model="hora.interjornadaMin"
              class="br-escala__campo br-escala__hora"
            />
          </label>
          <label>
            Intervalo mínimo (mais de 6h)
            <input
              v-model="hora.intervaloMinimoMin"
              class="br-escala__campo br-escala__hora"
            />
          </label>
        </div>

        <div class="br-escala__secao">Banco de horas</div>
        <div class="br-escala__form">
          <label>
            Validade (meses)
            <input
              v-model.number="regra.bhValidadeMeses"
              type="number"
              min="1"
              max="24"
              class="br-escala__campo"
            />
          </label>
        </div>
        <p class="br-escala__ajuda">
          O saldo de cada mês civil (1 a 30/31 — não o mês do ponto) vale por
          {{ regra.bhValidadeMeses }} meses: o de novembro vale até o fim de
          {{ validadeExemplo }}. Faltas descontam do banco. Hora extra paga sai
          do banco, e o negativo que sobra no fechamento é descontado na folha
          (Ponto › Frequência › Banco de horas).
        </p>
        <div class="br-escala__form">
          <label>
            Começa no Orange em
            <input
              v-model="regra.bhInicio"
              type="date"
              class="br-escala__campo"
            />
          </label>
          <label>
            Crédito vencido
            <select v-model="regra.bhVencimento" class="br-escala__campo">
              <option value="MANTER">
                Fica no saldo, marcado (é o primeiro a ser usado)
              </option>
              <option value="ZERAR">Sai do saldo (perdido)</option>
            </select>
          </label>
        </div>
        <p class="br-escala__ajuda">
          "Começa no Orange em" é o dia em que o banco passa a contar aqui (a
          troca da Sólides). Sem ele, a tela do banco conta do início do mês do
          ponto atual e o fechamento não pode ser registrado.
        </p>

        <div class="br-escala__secao">Hora extra</div>
        <div class="br-escala__form">
          <label class="br-escala__check">
            <input v-model="regra.heAtiva" type="checkbox" />
            Pagar hora extra (hoje: não, tudo vai para o banco)
          </label>
          <label>
            1ª hora (%)
            <input
              v-model.number="regra.heFase1Pct"
              type="number"
              class="br-escala__campo"
            />
          </label>
          <label>
            2ª hora (%)
            <input
              v-model.number="regra.heFase2Pct"
              type="number"
              class="br-escala__campo"
            />
          </label>
          <label>
            Excedente (%)
            <input
              v-model.number="regra.heExcedentePct"
              type="number"
              class="br-escala__campo"
            />
          </label>
        </div>
        <p class="br-escala__ajuda">
          Guardado como na Sólides, mas desligado: nenhum cálculo do Orange paga
          hora extra enquanto estiver desligado.
        </p>

        <div class="br-escala__secao">Alertas (Inconsistências)</div>
        <div class="br-escala__form">
          <label>
            Extra no dia acima de
            <input
              v-model="hora.alertaHeDiaMin"
              class="br-escala__campo br-escala__hora"
            />
          </label>
          <label>
            Extra na semana acima de
            <input
              v-model="hora.alertaHeSemanaMin"
              class="br-escala__campo br-escala__hora"
            />
          </label>
          <label class="br-escala__check">
            <input v-model="regra.alertaSaldoNegativoAtivo" type="checkbox" />
            Alertar saldo negativo no dia (descartado pelo RH)
          </label>
          <label>
            Saldo negativo no dia acima de
            <input
              v-model="hora.alertaSaldoNegativoMin"
              class="br-escala__campo br-escala__hora"
              :disabled="!regra.alertaSaldoNegativoAtivo"
            />
          </label>
        </div>

        <p v-if="erro" class="ohrm-br-error">{{ erro }}</p>
        <p class="br-escala__muted">
          Vigente desde {{ dataBr(vigenteDesde) }}; última alteração
          {{ atualizadoEm }}.
        </p>
        <oxd-form-actions>
          <oxd-button
            display-type="secondary"
            label="Salvar"
            :disabled="salvando"
            @click="salvar"
          />
        </oxd-form-actions>
      </template>
    </div>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {hm, minutos, dataBr, mensagemDeErro} from './escala-util';

const EM_HORAS = [
  'jornadaMaximaMin',
  'interjornadaMin',
  'intervaloMinimoMin',
  'alertaHeDiaMin',
  'alertaHeSemanaMin',
  'alertaSaldoNegativoMin',
];

export default {
  name: 'BrRegraPonto',
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/regra-ponto',
    );
    http.setIgnorePath('/api/v2/attendance/br/regra-ponto');
    return {http};
  },
  data() {
    return {
      regra: null,
      hora: {},
      periodos: [],
      vigenteDesde: null,
      atualizadoEm: null,
      salvando: false,
      erro: null,
    };
  },
  computed: {
    validadeExemplo() {
      const meses = [
        'janeiro',
        'fevereiro',
        'março',
        'abril',
        'maio',
        'junho',
        'julho',
        'agosto',
        'setembro',
        'outubro',
        'novembro',
        'dezembro',
      ];
      return meses[(10 + (this.regra?.bhValidadeMeses ?? 6)) % 12];
    },
  },
  beforeMount() {
    this.carregar();
  },
  methods: {
    dataBr,
    aplicar(r) {
      const {data, meta} = r.data;
      this.vigenteDesde = data.vigenteDesde;
      this.atualizadoEm = data.atualizadoEm;
      this.periodos = meta.periodos ?? [];
      this.regra = data;
      this.hora = Object.fromEntries(EM_HORAS.map((c) => [c, hm(data[c])]));
    },
    carregar() {
      return this.http.request({method: 'GET'}).then(this.aplicar);
    },
    salvar() {
      const corpo = {...this.regra};
      corpo.bhInicio = corpo.bhInicio || null;
      delete corpo.vigenteDesde;
      delete corpo.atualizadoEm;
      for (const c of EM_HORAS) {
        const v = minutos(this.hora[c]);
        if (v === null) {
          this.erro = 'Use o formato 00:00 nos campos de horas.';
          return;
        }
        corpo[c] = v;
      }
      this.salvando = true;
      this.erro = null;
      this.http
        .request({method: 'PUT', data: corpo})
        .then((r) => {
          this.aplicar(r);
          this.$toast.updateSuccess();
        })
        .catch((e) => {
          this.erro = mensagemDeErro(e, 'Não foi possível salvar.');
        })
        .finally(() => {
          this.salvando = false;
        });
    },
  },
};
</script>

<style src="./br-escala.scss" lang="scss"></style>
