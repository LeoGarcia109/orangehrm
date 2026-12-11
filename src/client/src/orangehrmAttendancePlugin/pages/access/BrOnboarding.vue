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

<!-- BR (027): admissoes. O RH confere a ficha e cada documento que o
     admitido mandou pelo link; aprova ou recusa com motivo. So' a ficha
     aprovada vai para o cadastro. -->
<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">Admissões</oxd-text>
      <p class="br-escala__ajuda">
        O link de admissão é gerado em Ponto › Acesso ao app (botão "Link de
        admissão"). A pessoa preenche a ficha, manda os documentos e cria a
        senha e o PIN; aqui o RH aprova ou recusa cada documento e aprova ou
        devolve a ficha.
      </p>
      <div class="br-escala__abas">
        <oxd-button
          :display-type="tab === 'list' ? 'secondary' : 'ghost'"
          label="Admissões"
          @click="tab = 'list'"
        />
        <oxd-button
          :display-type="tab === 'config' ? 'secondary' : 'ghost'"
          label="Documentos e textos"
          @click="openConfig"
        />
      </div>

      <template v-if="tab === 'list'">
        <div class="br-escala__filtros">
          <label>
            Situação
            <select v-model="status" class="br-escala__campo" @change="load">
              <option value="">Todas</option>
              <option value="ENVIADO">Para conferir</option>
              <option value="DEVOLVIDO">Devolvidas</option>
              <option value="RASCUNHO">Preenchendo</option>
              <option value="APROVADO">Aprovadas</option>
            </select>
          </label>
        </div>
        <table class="ohrm-br-table">
          <thead>
            <tr>
              <th>Pessoa</th>
              <th>Posto</th>
              <th>Situação</th>
              <th>Enviada</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="o in items" :key="o.id">
              <td>{{ o.name }}</td>
              <td>{{ o.unit || '—' }}</td>
              <td>
                {{ statusLabel[o.status] }}
                <div v-if="o.docsWaiting" class="br-escala__muted">
                  {{ o.docsWaiting }} documento(s) para conferir
                </div>
              </td>
              <td>{{ o.submittedAt || '—' }}</td>
              <td>
                <oxd-button
                  size="small"
                  display-type="ghost"
                  label="Abrir"
                  @click="open(o.id)"
                />
              </td>
            </tr>
          </tbody>
        </table>
        <p v-if="!items.length" class="br-escala__muted">Nenhuma admissão.</p>
      </template>

      <template v-if="tab === 'config' && config">
        <table class="ohrm-br-table">
          <thead>
            <tr>
              <th>Documento</th>
              <th>Obrigatório</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(d, i) in config.docs" :key="i">
              <td>
                <input
                  v-model="d.label"
                  class="br-escala__campo br-onb-rh__wide"
                />
                <input
                  v-model="d.description"
                  class="br-escala__campo br-onb-rh__wide br-onb-rh__desc"
                  placeholder="Descrição curta (o que mandar, onde tirar)"
                />
              </td>
              <td><input v-model="d.required" type="checkbox" /></td>
              <td>
                <oxd-button
                  size="small"
                  display-type="ghost"
                  label="Tirar"
                  @click="config.docs.splice(i, 1)"
                />
              </td>
            </tr>
          </tbody>
        </table>
        <oxd-button
          size="small"
          display-type="ghost"
          label="Mais um documento"
          @click="addDoc"
        />
        <label class="br-onb-rh__text">
          Texto de boas-vindas
          <textarea
            v-model="config.welcome"
            rows="10"
            class="br-escala__campo"
          ></textarea>
        </label>
        <label class="br-onb-rh__text">
          Texto final (depois de enviar)
          <textarea
            v-model="config.farewell"
            rows="3"
            class="br-escala__campo"
          ></textarea>
        </label>
        <label class="br-onb-rh__text">
          Termo de privacidade (a pessoa marca "Aceito" antes de enviar)
          <textarea
            v-model="config.privacy"
            rows="6"
            class="br-escala__campo"
          ></textarea>
        </label>
        <p v-if="error" class="ohrm-br-error">{{ error }}</p>
        <oxd-button
          display-type="secondary"
          label="Salvar"
          @click="saveConfig"
        />
      </template>
    </div>

    <oxd-dialog
      v-if="detail"
      class="br-onb-rh__dialog"
      @update:show="detail = null"
    >
      <oxd-text tag="p" class="orangehrm-modal-title">
        {{ detail.name }} — {{ statusLabel[detail.status] }}
      </oxd-text>
      <p v-if="detail.decisionNote" class="br-escala__muted">
        Última decisão: {{ detail.decisionNote }}
      </p>

      <p v-if="detail.privacyAcceptedAt" class="br-escala__muted">
        Termo de privacidade aceito em {{ detail.privacyAcceptedAt }}
      </p>
      <p class="br-onb-rh__h">Documentos</p>
      <table class="ohrm-br-table">
        <tbody>
          <tr v-for="d in detail.docs" :key="d.code">
            <td>
              {{ d.label }}<span v-if="d.required"> *</span>
              <div class="br-escala__muted">
                <template v-if="!d.status">não mandou</template>
                <template v-else
                  >{{ docLabel[d.status] }} {{ d.uploadedAt }}</template
                >
                <template v-if="d.note"> — {{ d.note }}</template>
              </div>
            </td>
            <td class="br-onb-rh__actions">
              <a
                v-if="d.url"
                :href="baseUrl + d.url"
                target="_blank"
                rel="noopener"
                >Ver</a
              >
              <template v-if="d.status === 'ENVIADO' && canDecide">
                <oxd-button
                  size="small"
                  display-type="success"
                  label="Aprovar"
                  @click="decideDoc(d, true)"
                />
                <oxd-button
                  size="small"
                  display-type="danger"
                  label="Recusar"
                  @click="decideDoc(d, false)"
                />
              </template>
            </td>
          </tr>
        </tbody>
      </table>

      <p class="br-onb-rh__h">Ficha</p>
      <p v-if="detail.missingFields.length" class="ohrm-br-error">
        Falta: {{ detail.missingFields.join(', ') }}
      </p>
      <div class="br-onb-rh__fields">
        <div v-for="f in detail.fields" :key="f.key">
          <span class="br-escala__muted">{{ f.label }}</span>
          <div>{{ f.value || '—' }}</div>
        </div>
      </div>

      <label class="br-onb-rh__text">
        Observação / motivo (obrigatório para recusar ou devolver)
        <textarea v-model="note" rows="2" class="br-escala__campo"></textarea>
      </label>
      <p v-if="error" class="ohrm-br-error">{{ error }}</p>
      <p
        v-if="detail.status === 'ENVIADO' && detail.pendingForApproval.length"
        class="br-escala__muted"
      >
        Para aprovar a ficha, aprove antes:
        {{ detail.pendingForApproval.join(', ') }}.
      </p>
      <oxd-form-actions v-if="detail.status === 'ENVIADO' && canDecide">
        <oxd-button
          display-type="ghost"
          label="Devolver para corrigir"
          @click="act('return')"
        />
        <oxd-button
          display-type="success"
          label="Aprovar a ficha"
          :disabled="detail.pendingForApproval.length > 0"
          @click="act('approve')"
        />
      </oxd-form-actions>
    </oxd-dialog>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';

export default {
  name: 'BrOnboarding',
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/onboardings',
    );
    http.setIgnorePath('/api/v2/attendance/br/onboardings');
    return {http};
  },
  data() {
    return {
      tab: 'list',
      status: 'ENVIADO',
      items: [],
      detail: null,
      config: null,
      note: '',
      error: null,
      canDecide: true,
      baseUrl: window.appGlobal.baseUrl,
      statusLabel: {
        RASCUNHO: 'Preenchendo',
        ENVIADO: 'Para conferir',
        DEVOLVIDO: 'Devolvida',
        APROVADO: 'Aprovada',
      },
      docLabel: {
        ENVIADO: 'enviado',
        APROVADO: 'aprovado',
        RECUSADO: 'recusado',
      },
    };
  },
  beforeMount() {
    this.load();
  },
  methods: {
    msg(e, fallback) {
      return e?.response?.data?.error?.message || fallback;
    },
    load() {
      this.http
        .request({method: 'GET', params: {status: this.status || null}})
        .then((r) => {
          this.items = r.data.data;
        })
        .catch(() => {
          this.items = [];
        });
    },
    open(id) {
      this.error = null;
      this.note = '';
      return this.http
        .request({method: 'GET', params: {onboardingId: id}})
        .then((r) => {
          this.detail = r.data.data;
        });
    },
    put(data) {
      this.error = null;
      return this.http.request({method: 'PUT', data});
    },
    decideDoc(d, approve) {
      if (!approve && !this.note.trim()) {
        this.error = 'Escreva o motivo da recusa no campo de observação.';
        return;
      }
      this.put({
        action: approve ? 'doc_approve' : 'doc_reject',
        docId: d.docId,
        note: approve ? null : this.note.trim(),
      })
        .then(() => {
          this.note = '';
          return this.open(this.detail.id);
        })
        .catch((e) => {
          this.error = this.msg(e, 'Não foi possível decidir.');
        });
    },
    act(action) {
      this.put({action, id: this.detail.id, note: this.note.trim() || null})
        .then(() => {
          this.detail = null;
          this.$toast.updateSuccess();
          this.load();
        })
        .catch((e) => {
          this.error = this.msg(e, 'Não foi possível concluir.');
        });
    },
    openConfig() {
      this.tab = 'config';
      this.http.request({method: 'GET', params: {config: 'true'}}).then((r) => {
        this.config = r.data.data;
      });
    },
    addDoc() {
      this.config.docs.push({
        description: '',
        code: `doc${Date.now() % 100000}`,
        label: '',
        required: false,
      });
    },
    saveConfig() {
      const docs = this.config.docs.filter((d) => d.label.trim());
      this.put({
        action: 'config',
        docs,
        welcome: this.config.welcome,
        farewell: this.config.farewell,
        privacy: this.config.privacy,
      })
        .then((r) => {
          this.config = r.data.data;
          this.$toast.updateSuccess();
        })
        .catch((e) => {
          this.error = this.msg(e, 'Não foi possível salvar.');
        });
    },
  },
};
</script>

<style src="../escala/br-escala.scss" lang="scss"></style>
<style lang="scss" scoped>
.br-onb-rh {
  &__h {
    margin: 1rem 0 0.4rem;
    font-weight: 800;
  }

  &__desc {
    margin-top: 0.3rem;
    font-size: 0.78rem;
  }

  &__wide {
    width: 100%;
    box-sizing: border-box;
  }

  &__text {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    margin: 0.8rem 0;
    font-size: 0.75rem;
    font-weight: 600;
  }

  &__actions {
    white-space: nowrap;

    > * {
      margin-left: 0.4rem;
    }
  }

  &__fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
    gap: 0.5rem 1rem;
    font-size: 0.85rem;
  }
}
</style>
