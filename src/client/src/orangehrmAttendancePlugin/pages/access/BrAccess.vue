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

<!-- BR (025): acesso ao app. O RH gera o link de cadastro (um por pessoa ou
     o posto inteiro) e manda pelo WhatsApp, e-mail ou copiando. O link so'
     aparece na hora em que e' gerado; para mandar de novo, gera outro (o
     anterior deixa de valer). O RH nunca ve senha nem PIN. -->
<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">Acesso ao app</oxd-text>
      <p class="br-escala__ajuda">
        Gere o link de cadastro e mande para a pessoa. Pelo link ela confirma
        CPF e nascimento, cria a senha e o PIN de 6 números e tira a selfie. O
        link vale {{ linkDays }} dias e serve uma vez; gerar outro invalida o
        anterior. Esqueceu a senha ou o PIN? Gere um link novo. O RH nunca vê
        nem digita senha ou PIN.
      </p>

      <div class="br-escala__filtros">
        <label>
          Posto
          <select v-model="subunitId" class="br-escala__campo" @change="load">
            <option :value="null">Todos</option>
            <option v-for="u in units" :key="u.id" :value="u.id">
              {{ u.name }}
            </option>
          </select>
        </label>
        <label>
          Nome
          <input
            v-model="search"
            class="br-escala__campo"
            placeholder="Buscar"
            @keyup.enter="load"
          />
        </label>
        <label>
          Situação
          <select v-model="statusFilter" class="br-escala__campo">
            <option :value="null">Todas</option>
            <option
              v-for="(label, key) in statusLabels"
              :key="key"
              :value="key"
            >
              {{ label }}
            </option>
          </select>
        </label>
        <oxd-button display-type="ghost" label="Buscar" @click="load" />
        <oxd-button
          v-if="subunitId"
          display-type="secondary"
          label="Gerar links do posto (quem ainda não tem acesso)"
          @click="generateUnit"
        />
      </div>

      <div class="br-escala__chips">
        <span v-for="(n, key) in counts" :key="key" class="br-escala__chip">
          {{ statusLabels[key] }} <b>{{ n }}</b>
        </span>
      </div>

      <section v-if="generated.length" class="br-access-gen">
        <oxd-text tag="p" class="orangehrm-main-title">
          Links gerados agora — mande antes de sair desta tela
        </oxd-text>
        <p class="br-escala__ajuda">
          O link só aparece aqui. Se fechar a tela sem mandar, gere de novo.
        </p>
        <table class="ohrm-br-table">
          <tbody>
            <tr v-for="g in generated" :key="g.empNumber">
              <td>
                <strong>{{ g.name }}</strong>
                <div v-if="g.error" class="br-escala__negativo">
                  {{ g.error }}
                </div>
                <div v-else class="br-escala__muted">
                  vale até {{ g.expiresAt }}
                </div>
              </td>
              <td class="br-access-gen__actions">
                <template v-if="g.url">
                  <oxd-button
                    size="small"
                    display-type="ghost"
                    :label="
                      copiedId === g.empNumber ? 'Copiado' : 'Copiar link'
                    "
                    @click="copy(g)"
                  />
                  <a
                    v-if="g.whatsapp"
                    class="br-access-gen__link"
                    :href="whatsappUrl(g)"
                    target="_blank"
                    rel="noopener"
                    >WhatsApp</a
                  >
                  <span v-else class="br-escala__muted"
                    >sem celular na ficha</span
                  >
                  <a
                    v-if="g.email"
                    class="br-access-gen__link"
                    :href="mailUrl(g)"
                    >E-mail</a
                  >
                </template>
              </td>
            </tr>
          </tbody>
        </table>
        <oxd-divider />
      </section>

      <p v-if="isLoading" class="br-escala__muted">Carregando…</p>
      <table v-else class="ohrm-br-table">
        <thead>
          <tr>
            <th>Pessoa</th>
            <th>Posto</th>
            <th>Situação</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in visible" :key="p.empNumber">
            <td>
              {{ p.name }}
              <div v-if="p.username" class="br-escala__muted">
                usuário {{ p.username }}
              </div>
            </td>
            <td>{{ p.unit || '—' }}</td>
            <td>
              <span class="ohrm-br-status" :class="statusClass(p.status)">
                {{ statusLabels[p.status] }}
              </span>
              <div v-if="p.linkExpiresAt" class="br-escala__muted">
                expira em {{ p.linkExpiresAt }}
              </div>
              <div v-if="p.lockedUntil" class="br-escala__muted">
                travado até {{ p.lockedUntil }}
              </div>
              <div v-if="p.missing" class="br-escala__muted">
                falta {{ p.missing }} na ficha
              </div>
            </td>
            <td class="br-access-gen__actions">
              <oxd-button
                v-if="!p.missing"
                size="small"
                display-type="ghost"
                :label="
                  p.status === 'CADASTRADO' || p.status === 'TRAVADO'
                    ? 'Link para refazer'
                    : 'Gerar link'
                "
                @click="generate([p.empNumber])"
              />
              <oxd-button
                v-if="p.missing !== 'CPF' && p.status !== 'CADASTRADO'"
                size="small"
                display-type="ghost"
                label="Link de admissão"
                @click="generate([p.empNumber], true)"
              />
              <oxd-button
                v-if="p.status === 'LINK_ENVIADO'"
                size="small"
                display-type="ghost"
                label="Cancelar link"
                @click="revoke(p)"
              />
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="!isLoading && total > items.length" class="br-escala__muted">
        Mostrando {{ items.length }} de {{ total }}. Filtre por posto ou nome.
      </p>
      <p v-if="error" class="ohrm-br-error">{{ error }}</p>
    </div>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';

const STATUS_LABELS = {
  SEM_LINK: 'Sem link',
  LINK_ENVIADO: 'Link enviado',
  LINK_VENCIDO: 'Link vencido',
  CADASTRADO: 'Cadastrado',
  TRAVADO: 'Travado',
  FICHA_INCOMPLETA: 'Ficha incompleta',
};

export default {
  name: 'BrAccess',
  setup() {
    const base = window.appGlobal.baseUrl;
    const http = new APIService(base, '/api/v2/attendance/br/access-links');
    http.setIgnorePath('/api/v2/attendance/br/access-links');
    const unitsHttp = new APIService(base, '/api/v2/admin/subunits');
    return {http, unitsHttp};
  },
  data() {
    return {
      isLoading: false,
      items: [],
      total: 0,
      counts: {},
      units: [],
      subunitId: null,
      search: '',
      statusFilter: null,
      generated: [],
      copiedId: null,
      error: null,
      linkDays: 7,
      statusLabels: STATUS_LABELS,
    };
  },
  computed: {
    visible() {
      return this.statusFilter
        ? this.items.filter((p) => p.status === this.statusFilter)
        : this.items;
    },
  },
  beforeMount() {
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
    statusClass(status) {
      return {
        CADASTRADO: 'is-approved',
        LINK_ENVIADO: 'is-pending',
        TRAVADO: 'is-rejected',
        FICHA_INCOMPLETA: 'is-rejected',
      }[status];
    },
    load() {
      this.isLoading = true;
      this.error = null;
      this.http
        .request({
          method: 'GET',
          params: {
            subunitId: this.subunitId || null,
            nameOrId: this.search || null,
            limit: 500,
          },
        })
        .then((r) => {
          this.items = r.data.data;
          this.total = r.data.meta.total;
          this.counts = r.data.meta.statusCounts || {};
        })
        .catch(() => {
          this.items = [];
        })
        .finally(() => {
          this.isLoading = false;
        });
    },
    generate(empNumbers, onboarding = false) {
      this.error = null;
      return this.http
        .request({method: 'POST', data: {empNumbers, onboarding}})
        .then((r) => {
          this.generated = [...r.data.data, ...this.generated];
          return this.load();
        })
        .catch((e) => {
          this.error =
            e?.response?.data?.error?.message || 'Não foi possível gerar.';
        });
    },
    generateUnit() {
      this.error = null;
      return this.http
        .request({
          method: 'POST',
          data: {subunitId: this.subunitId, onlyWithoutAccess: true},
        })
        .then((r) => {
          this.generated = [...r.data.data, ...this.generated];
          if (!r.data.data.length) {
            this.error = 'Todos deste posto já têm acesso ou link ativo.';
          }
          return this.load();
        })
        .catch(() => {
          this.error = 'Não foi possível gerar.';
        });
    },
    revoke(p) {
      this.http
        .request({method: 'DELETE', data: {empNumbers: [p.empNumber]}})
        .then(() => this.load());
    },
    whatsappUrl(g) {
      return `https://wa.me/${g.whatsapp}?text=${encodeURIComponent(
        g.message,
      )}`;
    },
    mailUrl(g) {
      return `mailto:${g.email}?subject=${encodeURIComponent(
        'Seu acesso ao app de ponto',
      )}&body=${encodeURIComponent(g.message)}`;
    },
    copy(g) {
      const done = () => {
        this.copiedId = g.empNumber;
      };
      if (navigator.clipboard) {
        navigator.clipboard.writeText(g.url).then(done, () => {
          window.prompt('Copie o link:', g.url);
        });
      } else {
        window.prompt('Copie o link:', g.url);
      }
    },
  },
};
</script>

<style src="../escala/br-escala.scss" lang="scss"></style>
<style lang="scss" scoped>
.br-access-gen {
  &__actions {
    white-space: nowrap;

    > * {
      margin-right: 0.4rem;
    }
  }

  &__link {
    display: inline-block;
    padding: 0.3rem 0.7rem;
    border: 1px solid var(--br-acc, #ff7b1d);
    border-radius: 1rem;
    color: var(--br-acc-tx, #ff7b1d);
    font-size: 0.78rem;
    font-weight: 700;
    text-decoration: none;
  }
}
</style>
