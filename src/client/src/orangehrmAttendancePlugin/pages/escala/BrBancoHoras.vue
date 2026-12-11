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
      <oxd-text tag="h6" class="orangehrm-main-title">Banco de horas</oxd-text>
      <p class="br-escala__ajuda">
        O saldo de cada pessoa no mês do ponto, apurado até a véspera. Hora
        extra paga sai do banco; o negativo que sobra no dia
        {{ diaFechamento }} é descontado na folha. Nada aqui muda batida: cada
        lançamento é um movimento novo, e o estorno também.
      </p>
      <p
        v-if="meta.inicioBanco && !meta.inicioBancoDefinido"
        class="ohrm-br-error"
      >
        O dia em que o banco começa no Orange ainda não foi definido (Regra de
        ponto). Por enquanto, a conta começa em {{ dataBr(meta.inicioBanco) }}
        e o fechamento não pode ser registrado.
      </p>
      <oxd-divider />

      <div class="br-escala__abas">
        <oxd-button
          :display-type="aba === 'saldo' ? 'secondary' : 'ghost'"
          label="Saldo"
          @click="trocarAba('saldo')"
        />
        <oxd-button
          :display-type="aba === 'fechamento' ? 'secondary' : 'ghost'"
          :label="`Fechamento do dia ${diaFechamento}`"
          @click="trocarAba('fechamento')"
        />
        <oxd-button
          :display-type="aba === 'movimentos' ? 'secondary' : 'ghost'"
          label="Lançamentos"
          @click="trocarAba('movimentos')"
        />
      </div>

      <div class="br-escala__filtros">
        <label>
          Mês do ponto
          <select v-model="dia" class="br-escala__campo" @change="carregar">
            <option v-for="p in periodos" :key="p.inicio" :value="p.fim">
              {{ dataBr(p.inicio) }} a {{ dataBr(p.fim) }}
              {{ p.atual ? '(atual)' : '' }}
            </option>
          </select>
        </label>
        <label v-if="aba === 'saldo'" class="br-escala__check">
          <input v-model="comBatidas" type="checkbox" @change="carregar" />
          Só quem já bate ponto no Orange
        </label>
        <label>
          Pessoa
          <input v-model="busca" class="br-escala__campo" placeholder="Nome" />
        </label>
        <oxd-button
          display-type="secondary"
          label="Lançar hora extra paga"
          @click="abrirHe(null)"
        />
      </div>

      <oxd-text v-if="carregando" tag="p">Calculando…</oxd-text>

      <!-- SALDO -->
      <template v-else-if="aba === 'saldo'">
        <p class="br-escala__muted">
          Apurado até {{ dataBr(meta.ate) }}. Crédito vale
          {{ meta.validadeMeses }} meses (mês civil);
          {{
            meta.vencimento === 'ZERAR'
              ? 'o vencido sai do saldo.'
              : 'o vencido fica no saldo, marcado, e é o primeiro a ser usado.'
          }}
        </p>
        <oxd-text v-if="!saldosFiltrados.length" tag="p">
          Ninguém com banco neste período.
        </oxd-text>
        <table v-else class="ohrm-br-table">
          <thead>
            <tr>
              <th>Pessoa</th>
              <th>Vinha de antes</th>
              <th>Apurado no período</th>
              <th>Lançamentos do RH</th>
              <th>Saldo</th>
              <th>Vencido</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <template v-for="p in saldosFiltrados" :key="p.empNumber">
              <tr class="br-escala__linha-click" @click="alternar(p)">
                <td>
                  {{ p.nome }}
                  <span
                    v-if="p.modalidade === 'HORISTA'"
                    class="ohrm-br-status is-pending"
                    >Horista</span
                  >
                  <div class="br-escala__muted">
                    {{ p.unidade }} · {{ p.escala || 'sem escala' }}
                  </div>
                </td>
                <td>{{ hm(p.saldoAnteriorMin) }}</td>
                <td :class="classe(p.apuradoMin)">{{ hm(p.apuradoMin) }}</td>
                <td>{{ p.movimentosMin ? hm(p.movimentosMin) : '' }}</td>
                <td :class="classe(p.saldoMin)">
                  <b>{{ hm(p.saldoMin) }}</b>
                </td>
                <td>
                  <span v-if="p.vencidoMin" class="br-escala__negativo">{{
                    hm(p.vencidoMin)
                  }}</span>
                  <span v-if="p.perdidoMin" class="br-escala__muted">
                    perdido {{ hm(p.perdidoMin) }}</span
                  >
                </td>
                <td>
                  <oxd-button
                    v-if="p.creditoMin > 0"
                    display-type="ghost"
                    size="small"
                    label="Pagar HE"
                    @click.stop="abrirHe(p)"
                  />
                </td>
              </tr>
              <tr v-if="aberto === p.empNumber">
                <td colspan="7">
                  <table class="br-escala__grade">
                    <tr>
                      <th>Competência</th>
                      <th>Vale até</th>
                      <th>Crédito</th>
                    </tr>
                    <tr v-for="l in p.lotes" :key="l.competencia">
                      <td>{{ mesBr(l.competencia) }}</td>
                      <td>{{ mesBr(l.validade) }}</td>
                      <td>
                        {{ hm(l.saldoMin) }}
                        <span v-if="l.vencida" class="br-escala__negativo">
                          vencido</span
                        >
                      </td>
                    </tr>
                    <tr v-if="p.negativoMin < 0">
                      <td colspan="2">Negativo (descontado no fechamento)</td>
                      <td class="br-escala__negativo">
                        {{ hm(p.negativoMin) }}
                      </td>
                    </tr>
                    <tr v-for="l in p.perdidos" :key="'p' + l.competencia">
                      <td>{{ mesBr(l.competencia) }}</td>
                      <td>{{ mesBr(l.validade) }}</td>
                      <td class="br-escala__muted">
                        {{ hm(l.saldoMin) }} perdido (venceu)
                      </td>
                    </tr>
                  </table>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </template>

      <!-- FECHAMENTO -->
      <template v-else-if="aba === 'fechamento'">
        <p class="br-escala__ajuda">
          O banco no dia {{ dataBr(meta.fim) }}. O negativo é o que a folha
          desconta (o desconto é feito na folha, fora do Orange). Registrar o
          fechamento lança um "negativo descontado na folha" para cada pessoa,
          que zera o negativo no banco. Pode registrar de novo: só entra a
          diferença, se alguma batida mudou depois.
        </p>
        <oxd-text v-if="!fechamentoFiltrado.length" tag="p">
          Nada a descontar nem a pagar neste período.
        </oxd-text>
        <table v-else class="ohrm-br-table">
          <thead>
            <tr>
              <th>Pessoa</th>
              <th>Negativo a descontar</th>
              <th>Já descontado</th>
              <th>Hora extra paga</th>
              <th>Saldo positivo</th>
              <th>Vencido</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in fechamentoFiltrado" :key="p.empNumber">
              <td>
                {{ p.nome }}
                <span
                  v-if="p.modalidade === 'HORISTA'"
                  class="ohrm-br-status is-pending"
                  >Horista</span
                >
                <div class="br-escala__muted">{{ p.unidade }}</div>
              </td>
              <td class="br-escala__negativo">
                {{ p.negativoMin < 0 ? hm(-p.negativoMin) : '' }}
              </td>
              <td>{{ p.descontoMin ? hm(p.descontoMin) : '' }}</td>
              <td>{{ p.hePagaMin ? hm(p.hePagaMin) : '' }}</td>
              <td>{{ p.creditoMin ? hm(p.creditoMin) : '' }}</td>
              <td>{{ p.vencidoMin ? hm(p.vencidoMin) : '' }}</td>
            </tr>
          </tbody>
        </table>
        <p class="br-escala__muted">
          Total a descontar: <b>{{ hm(meta.aDescontarMin || 0) }}</b>
        </p>
        <p v-if="erro" class="ohrm-br-error">{{ erro }}</p>
        <oxd-form-actions>
          <oxd-button
            display-type="ghost"
            label="Baixar CSV"
            @click="baixarCsv"
          />
          <oxd-button
            display-type="secondary"
            label="Registrar fechamento"
            :disabled="!meta.podeRegistrar || salvando"
            @click="registrarFechamento"
          />
        </oxd-form-actions>
        <p v-if="!meta.periodoAcabou" class="br-escala__muted">
          O período ainda não acabou: o fechamento só pode ser registrado depois
          do dia {{ dataBr(meta.fim) }}.
        </p>
      </template>

      <!-- LANCAMENTOS -->
      <template v-else>
        <oxd-text v-if="!movimentosFiltrados.length" tag="p">
          Nenhum lançamento neste período.
        </oxd-text>
        <table v-else class="ohrm-br-table">
          <thead>
            <tr>
              <th>Pessoa</th>
              <th>O quê</th>
              <th>Horas</th>
              <th>Período</th>
              <th>Quem lançou</th>
              <th>Observação</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in movimentosFiltrados" :key="m.id">
              <td>{{ m.nome }}</td>
              <td>
                {{ tipos[m.tipo] || m.tipo }}
                <div v-if="m.estornoDe" class="br-escala__muted">
                  do lançamento nº {{ m.estornoDe }}
                </div>
                <div v-if="m.estornadoPor" class="br-escala__muted">
                  estornado (nº {{ m.estornadoPor }})
                </div>
              </td>
              <td :class="classe(m.minutos)">{{ hm(m.minutos) }}</td>
              <td>
                {{
                  m.periodoFim
                    ? `${dataBr(m.periodoInicio)} a ${dataBr(m.periodoFim)}`
                    : ''
                }}
              </td>
              <td>
                {{ m.criadoPorNome || '—' }}
                <div class="br-escala__muted">{{ m.criadoEm }}</div>
              </td>
              <td>{{ m.observacao }}</td>
              <td>
                <oxd-button
                  v-if="m.tipo !== 'ESTORNO' && !m.estornadoPor"
                  display-type="ghost"
                  size="small"
                  label="Estornar"
                  @click="abrirEstorno(m)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </template>
    </div>

    <!-- HORA EXTRA PAGA -->
    <oxd-dialog v-if="he" @update:show="he = null">
      <div class="br-escala__dialogo">
        <oxd-text tag="p" class="orangehrm-modal-title">
          Hora extra paga na folha
        </oxd-text>
        <p class="br-escala__ajuda">
          As horas pagas saem do banco (do crédito mais antigo primeiro). Não dá
          para pagar mais do que o crédito. A batida não muda.
        </p>
        <div class="br-escala__form">
          <label>
            Pessoa
            <select v-model="he.empNumber" class="br-escala__campo">
              <option
                v-for="p in comCredito"
                :key="p.empNumber"
                :value="p.empNumber"
              >
                {{ p.nome }} (crédito {{ hm(p.creditoMin) }})
              </option>
            </select>
          </label>
          <label>
            Horas pagas
            <input
              v-model="he.horas"
              class="br-escala__campo br-escala__hora"
              placeholder="00:00"
            />
          </label>
          <label>
            Folha do período
            <select v-model="he.dia" class="br-escala__campo">
              <option v-for="p in periodos" :key="p.inicio" :value="p.fim">
                {{ dataBr(p.inicio) }} a {{ dataBr(p.fim) }}
              </option>
            </select>
          </label>
          <label>
            Observação
            <input v-model="he.observacao" class="br-escala__campo" />
          </label>
        </div>
        <p v-if="erroDialogo" class="ohrm-br-error">{{ erroDialogo }}</p>
        <oxd-form-actions>
          <oxd-button
            display-type="ghost"
            label="Cancelar"
            @click="he = null"
          />
          <oxd-button
            display-type="secondary"
            label="Lançar"
            :disabled="salvando"
            @click="lancarHe"
          />
        </oxd-form-actions>
      </div>
    </oxd-dialog>

    <!-- ESTORNO -->
    <oxd-dialog v-if="estorno" @update:show="estorno = null">
      <div class="br-escala__dialogo">
        <oxd-text tag="p" class="orangehrm-modal-title">
          Estornar lançamento nº {{ estorno.id }}
        </oxd-text>
        <p class="br-escala__ajuda">
          {{ tipos[estorno.tipo] }} de {{ hm(estorno.minutos) }} para
          {{ estorno.nome }}. O lançamento continua na lista; entra um novo, de
          sinal contrário, com o motivo.
        </p>
        <div class="br-escala__form">
          <label>
            Motivo
            <input v-model="estorno.motivo" class="br-escala__campo" />
          </label>
        </div>
        <p v-if="erroDialogo" class="ohrm-br-error">{{ erroDialogo }}</p>
        <oxd-form-actions>
          <oxd-button
            display-type="ghost"
            label="Cancelar"
            @click="estorno = null"
          />
          <oxd-button
            display-type="secondary"
            label="Estornar"
            :disabled="salvando"
            @click="estornar"
          />
        </oxd-form-actions>
      </div>
    </oxd-dialog>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {hm, minutos, dataBr, mensagemDeErro} from './escala-util';
import {csvDoFechamento, mesBr} from './banco-horas-util';

export default {
  name: 'BrBancoHoras',
  setup() {
    const base = window.appGlobal.baseUrl;
    const http = new APIService(base, '/api/v2/attendance/br/banco-horas');
    const httpMov = new APIService(
      base,
      '/api/v2/attendance/br/banco-horas/movimentos',
    );
    const httpFech = new APIService(
      base,
      '/api/v2/attendance/br/banco-horas/fechamento',
    );
    httpMov.setIgnorePath('/api/v2/attendance/br/banco-horas/movimentos');
    httpFech.setIgnorePath('/api/v2/attendance/br/banco-horas/fechamento');
    return {
      http,
      httpMov,
      httpFech,
      httpRegra: new APIService(base, '/api/v2/attendance/br/regra-ponto'),
    };
  },
  data() {
    return {
      aba: 'saldo',
      carregando: false,
      salvando: false,
      periodos: [],
      diaFechamento: 19,
      dia: null,
      comBatidas: true,
      busca: '',
      saldos: [],
      fechamento: [],
      movimentos: [],
      meta: {},
      tipos: {},
      aberto: null,
      he: null,
      estorno: null,
      erro: null,
      erroDialogo: null,
    };
  },
  computed: {
    saldosFiltrados() {
      return this.filtrar(this.saldos);
    },
    fechamentoFiltrado() {
      return this.filtrar(this.fechamento);
    },
    movimentosFiltrados() {
      return this.filtrar(this.movimentos);
    },
    comCredito() {
      return this.saldos.filter((p) => p.creditoMin > 0);
    },
  },
  beforeMount() {
    this.httpRegra.request({method: 'GET'}).then((r) => {
      this.periodos = r.data.meta.periodos ?? [];
      this.diaFechamento = r.data.data.diaFechamento;
      this.dia = this.periodos[0]?.fim ?? null;
      this.carregar();
    });
  },
  methods: {
    hm,
    dataBr,
    mesBr,
    classe(v) {
      if (!v) return '';
      return v < 0 ? 'br-escala__negativo' : 'br-escala__positivo';
    },
    filtrar(lista) {
      const b = this.busca.trim().toLocaleLowerCase('pt-BR');
      if (!b) return lista;
      return lista.filter((p) =>
        (p.nome || '').toLocaleLowerCase('pt-BR').includes(b),
      );
    },
    trocarAba(aba) {
      this.aba = aba;
      this.erro = null;
      this.carregar();
    },
    alternar(p) {
      this.aberto = this.aberto === p.empNumber ? null : p.empNumber;
    },
    carregar() {
      this.carregando = true;
      this.aberto = null;
      let pedido;
      if (this.aba === 'saldo') {
        pedido = this.http
          .getAll({dia: this.dia, comBatidas: this.comBatidas})
          .then((r) => {
            this.saldos = r.data.data;
            this.meta = r.data.meta;
            this.tipos = r.data.meta.tipos;
          });
      } else if (this.aba === 'fechamento') {
        pedido = this.httpFech.getAll({dia: this.dia}).then((r) => {
          this.fechamento = r.data.data;
          this.meta = r.data.meta;
        });
      } else {
        pedido = this.httpMov.getAll({periodoFim: this.dia}).then((r) => {
          this.movimentos = r.data.data;
          this.tipos = r.data.meta.tipos;
        });
      }
      return pedido.finally(() => {
        this.carregando = false;
      });
    },
    abrirHe(p) {
      this.erroDialogo = null;
      const abrir = () => {
        this.he = {
          empNumber: p?.empNumber ?? null,
          horas: '',
          dia: this.dia,
          observacao: '',
        };
      };
      if (this.aba !== 'saldo' && !this.saldos.length) {
        this.http
          .getAll({dia: this.dia, comBatidas: false})
          .then((r) => {
            this.saldos = r.data.data;
          })
          .then(abrir);
      } else {
        abrir();
      }
    },
    lancarHe() {
      const m = minutos(this.he.horas);
      if (!this.he.empNumber || !m) {
        this.erroDialogo = 'Escolha a pessoa e as horas (00:00).';
        return;
      }
      this.salvando = true;
      this.erroDialogo = null;
      this.httpMov
        .request({
          method: 'POST',
          data: {
            tipo: 'HE_PAGA',
            empNumber: this.he.empNumber,
            minutos: m,
            dia: this.he.dia,
            observacao: this.he.observacao || null,
          },
        })
        .then(() => {
          this.he = null;
          this.$toast.saveSuccess();
          return this.carregar();
        })
        .catch((e) => {
          this.erroDialogo = mensagemDeErro(e, 'Não foi possível lançar.');
        })
        .finally(() => {
          this.salvando = false;
        });
    },
    abrirEstorno(m) {
      this.erroDialogo = null;
      this.estorno = {...m, motivo: ''};
    },
    estornar() {
      if (!this.estorno.motivo.trim()) {
        this.erroDialogo = 'Escreva o motivo.';
        return;
      }
      this.salvando = true;
      this.erroDialogo = null;
      this.httpMov
        .request({
          method: 'POST',
          data: {
            tipo: 'ESTORNO',
            estornoDe: this.estorno.id,
            observacao: this.estorno.motivo,
          },
        })
        .then(() => {
          this.estorno = null;
          this.$toast.saveSuccess();
          return this.carregar();
        })
        .catch((e) => {
          this.erroDialogo = mensagemDeErro(e, 'Não foi possível estornar.');
        })
        .finally(() => {
          this.salvando = false;
        });
    },
    registrarFechamento() {
      this.salvando = true;
      this.erro = null;
      this.httpFech
        .request({method: 'POST', data: {dia: this.dia}})
        .then((r) => {
          this.$toast.success({
            title: 'Fechamento',
            message: `${r.data.meta.total} desconto(s) lançado(s)`,
          });
          return this.carregar();
        })
        .catch((e) => {
          this.erro = mensagemDeErro(e, 'Não foi possível registrar.');
        })
        .finally(() => {
          this.salvando = false;
        });
    },
    baixarCsv() {
      const blob = new Blob(['﻿' + csvDoFechamento(this.fechamento)], {
        type: 'text/csv;charset=utf-8',
      });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `banco-de-horas-fechamento-${this.meta.fim}.csv`;
      a.click();
      URL.revokeObjectURL(a.href);
    },
  },
};
</script>

<style src="./br-escala.scss" lang="scss"></style>
