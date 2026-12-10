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
      <oxd-text tag="h6" class="orangehrm-main-title">Inconsistências</oxd-text>
      <p class="br-escala__ajuda">
        O que a regra de ponto manda conferir, pessoa por pessoa, no mês do
        ponto: faltas, intervalo, hora extra demais, saldo negativo e descanso
        curto entre jornadas. O previsto vem da escala de cada um.
      </p>
      <oxd-divider />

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
        <label class="br-escala__check">
          <input v-model="comBatidas" type="checkbox" @change="carregar" />
          Só quem já bate ponto no Orange
        </label>
      </div>

      <div class="br-escala__chips">
        <button
          type="button"
          class="br-escala__chip"
          :class="{'is-ativo': !filtroTipo}"
          @click="filtroTipo = null"
        >
          Todas<b>{{ itens.length }}</b>
        </button>
        <button
          v-for="(titulo, tipo) in tipos"
          v-show="resumo[tipo]"
          :key="tipo"
          type="button"
          class="br-escala__chip"
          :class="{'is-ativo': filtroTipo === tipo}"
          @click="filtroTipo = tipo"
        >
          {{ titulo }}<b>{{ resumo[tipo] }}</b>
        </button>
      </div>

      <oxd-text v-if="carregando" tag="p">Conferindo…</oxd-text>
      <oxd-text v-else-if="!filtrados.length" tag="p">
        Nada a conferir neste período.
      </oxd-text>
      <table v-else class="ohrm-br-table">
        <thead>
          <tr>
            <th>Pessoa</th>
            <th>Escala</th>
            <th>Saldo do período</th>
            <th>O que apareceu</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="p in filtrados" :key="p.empNumber">
            <tr class="br-escala__linha-click" @click="alternar(p)">
              <td>
                {{ p.nome }}
                <div class="br-escala__muted">{{ p.unidade }}</div>
              </td>
              <td>{{ p.escala }}</td>
              <td
                :class="
                  p.saldoMin < 0 ? 'br-escala__negativo' : 'br-escala__positivo'
                "
              >
                {{ hm(p.saldoMin) }}
              </td>
              <td>
                <span
                  v-for="(n, tipo) in p.contagem"
                  :key="tipo"
                  class="ohrm-br-status is-pending"
                  style="margin: 0 0.25rem 0.25rem 0"
                  >{{ tipos[tipo] }}: {{ n }}</span
                >
              </td>
            </tr>
            <tr v-if="aberto === p.empNumber">
              <td colspan="4">
                <table class="br-escala__grade">
                  <tr v-for="(i, k) in itensDe(p)" :key="k">
                    <td style="width: 7rem">{{ dataBr(i.data) }}</td>
                    <td style="width: 18rem">{{ i.titulo }}</td>
                    <td class="br-escala__muted">{{ i.detalhe }}</td>
                  </tr>
                </table>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
      <p class="br-escala__ajuda" style="margin-top: 1rem">
        O alerta diário por e-mail aos gestores (como a Sólides manda) ainda não
        existe no Orange: por enquanto, a conferência é nesta tela.
      </p>
    </div>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {hm, dataBr} from './escala-util';

export default {
  name: 'BrInconsistencias',
  setup() {
    const base = window.appGlobal.baseUrl;
    return {
      http: new APIService(base, '/api/v2/attendance/br/inconsistencias'),
      httpRegra: new APIService(base, '/api/v2/attendance/br/regra-ponto'),
    };
  },
  data() {
    return {
      carregando: false,
      periodos: [],
      dia: null,
      comBatidas: true,
      itens: [],
      tipos: {},
      resumo: {},
      filtroTipo: null,
      aberto: null,
    };
  },
  computed: {
    filtrados() {
      if (!this.filtroTipo) return this.itens;
      return this.itens.filter((p) => p.contagem[this.filtroTipo]);
    },
  },
  beforeMount() {
    this.httpRegra.request({method: 'GET'}).then((r) => {
      this.periodos = r.data.meta.periodos ?? [];
      this.dia = this.periodos[0]?.fim ?? null;
      this.carregar();
    });
  },
  methods: {
    hm,
    dataBr,
    carregar() {
      this.carregando = true;
      this.aberto = null;
      return this.http
        .getAll({dia: this.dia, comBatidas: this.comBatidas})
        .then((r) => {
          this.itens = r.data.data;
          this.tipos = r.data.meta.tipos;
          this.resumo = r.data.meta.resumo;
        })
        .finally(() => {
          this.carregando = false;
        });
    },
    alternar(p) {
      this.aberto = this.aberto === p.empNumber ? null : p.empNumber;
    },
    itensDe(p) {
      return this.filtroTipo
        ? p.itens.filter((i) => i.tipo === this.filtroTipo)
        : p.itens;
    },
  },
};
</script>

<style src="./br-escala.scss" lang="scss"></style>
