<!--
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
-->

<!-- BR (026): registrar este computador como ponto do posto e revogar
     aparelhos. O token fica no navegador deste computador. -->
<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">Ponto do posto</oxd-text>
      <p class="br-escala__ajuda">
        Faça isto <strong>no computador do posto</strong>: escolha o posto e
        registre. A partir daí este navegador abre o ponto do posto (CPF + PIN +
        foto pela webcam). Depois de registrar, <strong>saia do Orange</strong>
        neste computador. A batida no computador conta como dentro da cerca do
        posto.
      </p>

      <div v-if="thisDevice" class="ohrm-br-alert br-kiosk-dev__ok">
        Este computador já é o ponto do posto.
        <a :href="kioskUrl">Abrir o ponto do posto</a> ·
        <a href="#" @click.prevent="forget">Esquecer neste navegador</a>
      </div>

      <div class="br-escala__filtros">
        <label>
          Posto
          <select v-model="subunitId" class="br-escala__campo">
            <option :value="null">Escolha</option>
            <option v-for="u in units" :key="u.id" :value="u.id">
              {{ u.name }}
            </option>
          </select>
        </label>
        <label>
          Nome do aparelho
          <input
            v-model="name"
            class="br-escala__campo"
            placeholder="Computador do caixa"
          />
        </label>
        <oxd-button
          display-type="secondary"
          label="Registrar este computador"
          :disabled="!subunitId"
          @click="register"
        />
      </div>
      <p v-if="error" class="ohrm-br-error">{{ error }}</p>

      <table class="ohrm-br-table">
        <thead>
          <tr>
            <th>Posto</th>
            <th>Aparelho</th>
            <th>Registrado</th>
            <th>Último uso</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="d in devices" :key="d.id">
            <td>{{ d.unit }}</td>
            <td>{{ d.name }}</td>
            <td>
              {{ d.createdAt }}
              <div class="br-escala__muted">{{ d.createdBy }}</div>
            </td>
            <td>{{ d.lastSeenAt || '—' }}</td>
            <td>
              <span v-if="d.revokedAt" class="br-escala__muted"
                >revogado {{ d.revokedAt }}</span
              >
              <oxd-button
                v-else
                size="small"
                display-type="ghost"
                label="Revogar"
                @click="revoke(d)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {KIOSK_TOKEN_KEY} from '@/orangehrmAttendancePlugin/utils/kiosk';

export default {
  name: 'BrKioskDevices',
  setup() {
    const base = window.appGlobal.baseUrl;
    const http = new APIService(base, '/api/v2/attendance/br/kiosk-devices');
    http.setIgnorePath('/api/v2/attendance/br/kiosk-devices');
    return {http, unitsHttp: new APIService(base, '/api/v2/admin/subunits')};
  },
  data() {
    return {
      devices: [],
      units: [],
      subunitId: null,
      name: '',
      error: null,
      thisDevice: false,
    };
  },
  computed: {
    kioskUrl() {
      return `${window.appGlobal.baseUrl}/attendance/brQuiosque`;
    },
  },
  beforeMount() {
    try {
      this.thisDevice = !!window.localStorage.getItem(KIOSK_TOKEN_KEY);
    } catch (e) {
      this.thisDevice = false;
    }
    this.unitsHttp
      .getAll({limit: 0})
      .then((r) => {
        this.units = r.data.data.filter((u) => u.level > 0);
      })
      .catch(() => {
        this.units = [];
      });
    this.load();
  },
  methods: {
    load() {
      this.http.request({method: 'GET'}).then((r) => {
        this.devices = r.data.data;
      });
    },
    register() {
      this.error = null;
      this.http
        .request({
          method: 'POST',
          data: {subunitId: this.subunitId, name: this.name},
        })
        .then((r) => {
          try {
            window.localStorage.setItem(KIOSK_TOKEN_KEY, r.data.data.token);
            this.thisDevice = true;
          } catch (e) {
            this.error =
              'O navegador não deixou guardar o registro. Use outro navegador.';
          }
          this.load();
        })
        .catch((e) => {
          this.error =
            e?.response?.data?.error?.message || 'Não foi possível registrar.';
        });
    },
    revoke(d) {
      this.http
        .request({method: 'DELETE', data: {ids: [d.id]}})
        .then(() => this.load());
    },
    forget() {
      try {
        window.localStorage.removeItem(KIOSK_TOKEN_KEY);
      } catch (e) {
        // nada a fazer
      }
      this.thisDevice = false;
    },
  },
};
</script>

<style src="../escala/br-escala.scss" lang="scss"></style>
<style lang="scss" scoped>
.br-kiosk-dev__ok {
  background: var(--br-verde-tinta, #e6f4ea);
  color: var(--br-verde, #2e7d32);
}
</style>
