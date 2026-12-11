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

<!-- BR (023): pedido de correcao de ponto. So' o proprio funcionario mexe na
     batida dele (regra do HRR, 10/12/2026): ele pede aqui -- corrigir uma
     batida ou incluir uma que faltou -- e o RH aprova ou recusa. Aprovar
     aplica o horario que o funcionario pediu; o RH nao escolhe horario. -->
<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">
        Pedidos de correção de ponto
      </oxd-text>
      <p class="br-escala__ajuda">
        Só o próprio funcionário mexe na batida dele. Esqueceu de bater ou bateu
        errado? Peça a correção aqui; o RH aprova ou recusa (e recebe aviso na
        caixa de entrada).
        <template v-if="canDecide">
          Aprovar aplica o horário que o funcionário pediu. Ninguém decide o
          próprio pedido.
        </template>
      </p>

      <div class="br-escala__abas">
        <oxd-button
          :display-type="formOpen ? 'secondary' : 'ghost'"
          label="Pedir correção"
          @click="toggleForm"
        />
      </div>

      <section v-if="formOpen" class="br-correction__form">
        <div class="br-escala__form">
          <label>
            O que aconteceu
            <select v-model="form.kind" class="br-escala__campo">
              <option value="CORRIGIR">Bati, mas o horário está errado</option>
              <option value="INCLUIR">Esqueci de bater (falta a batida)</option>
            </select>
          </label>
          <label>
            Dia
            <input
              v-model="form.day"
              type="date"
              class="br-escala__campo"
              :max="today"
              @change="loadDayRecords"
            />
          </label>
        </div>

        <div v-if="form.kind === 'CORRIGIR' && form.day">
          <p v-if="loadingDay" class="br-escala__muted">
            Buscando suas batidas…
          </p>
          <p v-else-if="!dayRecords.length" class="br-escala__muted">
            Nenhuma batida sua nesse dia. Se esqueceu de bater, escolha "Esqueci
            de bater".
          </p>
          <div v-else class="br-correction__records">
            <label
              v-for="r in dayRecords"
              :key="r.id"
              class="br-correction__record"
              :class="{'is-selected': form.recordId === r.id}"
            >
              <input v-model="form.recordId" type="radio" :value="r.id" />
              Entrada {{ r.inLabel }} · Saída {{ r.outLabel }}
            </label>
          </div>
        </div>

        <div class="br-escala__form">
          <label>
            Entrada certa (dia)
            <input
              v-model="form.inDate"
              type="date"
              class="br-escala__campo"
              :max="today"
            />
          </label>
          <label>
            Entrada certa (hora)
            <input v-model="form.inTime" type="time" class="br-escala__campo" />
          </label>
          <label>
            Saída certa (dia)
            <input
              v-model="form.outDate"
              type="date"
              class="br-escala__campo"
              :max="today"
            />
          </label>
          <label>
            Saída certa (hora)
            <input
              v-model="form.outTime"
              type="time"
              class="br-escala__campo"
            />
          </label>
        </div>
        <p class="br-escala__ajuda">
          Deixe em branco o que estiver certo. Para incluir uma batida que
          faltou, a entrada é obrigatória.
        </p>

        <div class="br-escala__form">
          <label>
            Motivo
            <select v-model="form.motive" class="br-escala__campo">
              <option v-for="m in motives" :key="m" :value="m">{{ m }}</option>
            </select>
          </label>
          <label>
            Explique (obrigatório em "Outro")
            <input
              v-model="form.note"
              type="text"
              maxlength="400"
              class="br-escala__campo"
            />
          </label>
        </div>

        <p v-if="formError" class="ohrm-br-error">{{ formError }}</p>
        <oxd-form-actions>
          <oxd-button
            display-type="ghost"
            label="Cancelar"
            @click="toggleForm"
          />
          <oxd-button
            display-type="secondary"
            label="Enviar pedido"
            :disabled="sending"
            @click="onSend"
          />
        </oxd-form-actions>
      </section>

      <oxd-divider />

      <div class="br-escala__filtros">
        <label>
          Situação
          <select
            v-model="statusFilter"
            class="br-escala__campo"
            @change="load"
          >
            <option value="PENDING">Esperando o RH</option>
            <option value="APPROVED">Aprovados</option>
            <option value="REJECTED">Recusados</option>
            <option value="ALL">Todos</option>
          </select>
        </label>
      </div>

      <p v-if="isLoading" class="br-escala__muted">Carregando…</p>
      <p v-else-if="!items.length" class="br-escala__muted">
        Nenhum pedido nesta situação.
      </p>

      <div v-else class="br-correction__list">
        <article v-for="item in items" :key="item.id" class="br-correction">
          <div class="br-correction__body">
            <div>
              <strong>{{ item.employee.name }}</strong>
              <span class="br-escala__muted">
                · pedido {{ item.id }} em {{ br(item.createdAt) }}
              </span>
            </div>
            <div>
              <template
                v-if="item.kind === 'INCLUIR' && item.status !== 'APPROVED'"
              >
                Batida que faltou
              </template>
              <template v-else-if="item.record">
                Batida: entrada {{ br(item.record.punchIn) }} · saída
                {{ br(item.record.punchOut) }}
              </template>
            </div>
            <div>
              Pedido: entrada
              <strong>{{ br(item.requested.punchIn) }}</strong> · saída
              <strong>{{ br(item.requested.punchOut) }}</strong>
            </div>
            <div class="br-escala__muted">Motivo: {{ item.reason }}</div>
            <div v-if="item.status !== 'PENDING'" class="br-escala__muted">
              {{ item.status === 'APPROVED' ? 'Aprovado' : 'Recusado' }} por
              {{ item.decidedBy }} em {{ br(item.decidedAt) }}
              <template v-if="item.decisionNote"
                >— {{ item.decisionNote }}</template
              >
            </div>
          </div>
          <div class="br-correction__side">
            <span
              class="ohrm-br-status"
              :class="`is-${item.status.toLowerCase()}`"
            >
              {{ statusLabel(item.status) }}
            </span>
            <template v-if="item.status === 'PENDING'">
              <template v-if="canDecide && item.employee.empNumber !== me">
                <oxd-button
                  display-type="success"
                  size="small"
                  label="Aprovar"
                  @click="onOpen(item, 'APPROVE')"
                />
                <oxd-button
                  display-type="danger"
                  size="small"
                  label="Recusar"
                  @click="onOpen(item, 'REJECT')"
                />
              </template>
              <oxd-button
                v-if="item.employee.empNumber === me"
                display-type="ghost"
                size="small"
                label="Desistir"
                @click="onCancel(item)"
              />
            </template>
          </div>
        </article>
      </div>
    </div>

    <oxd-dialog v-if="deciding" @update:show="deciding = null">
      <oxd-text tag="p" class="orangehrm-modal-title">
        {{ action === 'APPROVE' ? 'Aprovar' : 'Recusar' }} — pedido
        {{ deciding.id }} de {{ deciding.employee.name }}
      </oxd-text>
      <p class="br-escala__ajuda">
        <template v-if="action === 'APPROVE'">
          A batida passa a ter o horário que o funcionário pediu: entrada
          {{ br(deciding.requested.punchIn) }}, saída
          {{ br(deciding.requested.punchOut) }}.
        </template>
        <template v-else>
          Escreva o motivo da recusa: é o que o funcionário vai ler.
        </template>
      </p>
      <label class="br-correction__note">
        {{
          action === 'REJECT' ? 'Motivo (obrigatório)' : 'Observação (opcional)'
        }}
        <textarea
          v-model="note"
          rows="3"
          maxlength="255"
          class="br-escala__campo"
        />
      </label>
      <p v-if="error" class="ohrm-br-error">{{ error }}</p>
      <oxd-form-actions>
        <oxd-button
          display-type="ghost"
          label="Cancelar"
          @click="deciding = null"
        />
        <oxd-button
          :display-type="action === 'APPROVE' ? 'success' : 'danger'"
          :label="action === 'APPROVE' ? 'Aprovar' : 'Recusar'"
          @click="onDecide"
        />
      </oxd-form-actions>
    </oxd-dialog>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';

const MOTIVES = [
  'Esquecimento',
  'Sistema indisponível',
  'Celular sem bateria ou sem sinal',
  'Bati no horário errado',
  'Outro',
];

function todayIso() {
  const d = new Date();
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

function emptyForm() {
  return {
    kind: 'CORRIGIR',
    day: '',
    recordId: null,
    inDate: '',
    inTime: '',
    outDate: '',
    outTime: '',
    motive: 'Esquecimento',
    note: '',
  };
}

export default {
  name: 'BrPunchCorrections',
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/retification',
    );
    // As recusas de regra (dono, horario) aparecem na tela, nao no toast
    http.setIgnorePath('/api/v2/attendance/br/retification');
    const records = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/records',
    );
    return {http, records};
  },
  data() {
    return {
      isLoading: false,
      items: [],
      canDecide: false,
      me: null,
      statusFilter: 'PENDING',
      formOpen: false,
      form: emptyForm(),
      formError: null,
      sending: false,
      loadingDay: false,
      dayRecords: [],
      deciding: null,
      action: 'APPROVE',
      note: '',
      error: null,
      motives: MOTIVES,
      today: todayIso(),
    };
  },
  watch: {
    'form.day'(day) {
      // Comeca com o dia escolhido; o funcionario muda se a saida for no dia seguinte.
      if (day) {
        this.form.inDate = this.form.inDate || day;
        this.form.outDate = this.form.outDate || day;
      }
    },
  },
  beforeMount() {
    this.load();
  },
  methods: {
    br(value) {
      if (!value) return '—';
      const [date, time] = value.split(' ');
      const [y, m, d] = date.split('-');
      return time ? `${d}/${m}/${y} ${time}` : `${d}/${m}/${y}`;
    },
    statusLabel(status) {
      return {
        PENDING: 'Esperando o RH',
        APPROVED: 'Aprovado',
        REJECTED: 'Recusado',
      }[status];
    },
    errorMessage(e, fallback) {
      return e?.response?.data?.error?.message || fallback;
    },
    load() {
      this.isLoading = true;
      return this.http
        .request({
          method: 'GET',
          params: {
            status: this.statusFilter === 'ALL' ? null : this.statusFilter,
            limit: 200,
          },
        })
        .then((response) => {
          this.items = response.data.data;
          this.canDecide = !!response.data.meta?.canDecide;
          this.me = response.data.meta?.empNumber ?? null;
        })
        .catch(() => {
          this.items = [];
        })
        .finally(() => {
          this.isLoading = false;
        });
    },
    toggleForm() {
      this.formOpen = !this.formOpen;
      this.form = emptyForm();
      this.formError = null;
      this.dayRecords = [];
    },
    loadDayRecords() {
      this.form.recordId = null;
      this.dayRecords = [];
      if (!this.form.day) return;
      this.loadingDay = true;
      this.records
        .request({method: 'GET', params: {date: this.form.day}})
        .then((response) => {
          this.dayRecords = (response.data.data || []).map((r) => ({
            id: r.id,
            inLabel: r.punchIn?.userTime ? r.punchIn.userTime.slice(0, 5) : '—',
            outLabel: r.punchOut?.userTime
              ? r.punchOut.userTime.slice(0, 5)
              : '—',
          }));
          if (this.dayRecords.length === 1) {
            this.form.recordId = this.dayRecords[0].id;
          }
        })
        .catch(() => {
          this.dayRecords = [];
        })
        .finally(() => {
          this.loadingDay = false;
        });
    },
    onSend() {
      this.formError = null;
      const f = this.form;
      if (f.kind === 'CORRIGIR' && !f.recordId) {
        this.formError = 'Escolha o dia e a batida que está errada.';
        return;
      }
      const hasIn = f.inDate && f.inTime;
      const hasOut = f.outDate && f.outTime;
      if (!hasIn && !hasOut) {
        this.formError = 'Informe o horário certo da entrada ou da saída.';
        return;
      }
      if (f.kind === 'INCLUIR' && !hasIn) {
        this.formError =
          'Para incluir uma batida que faltou, informe a entrada.';
        return;
      }
      if (f.motive === 'Outro' && !f.note.trim()) {
        this.formError = 'Explique o motivo.';
        return;
      }
      const reason = f.note.trim()
        ? `${f.motive} — ${f.note.trim()}`
        : f.motive;
      const offset = -new Date().getTimezoneOffset() / 60;
      this.sending = true;
      this.http
        .request({
          method: 'POST',
          data: {
            recordId: f.kind === 'CORRIGIR' ? f.recordId : null,
            reason,
            punchInDate: hasIn ? f.inDate : null,
            punchInTime: hasIn ? f.inTime : null,
            punchOutDate: hasOut ? f.outDate : null,
            punchOutTime: hasOut ? f.outTime : null,
            timezoneOffset: offset,
            timezoneName: Intl.DateTimeFormat().resolvedOptions().timeZone,
          },
        })
        .then(() => {
          this.formOpen = false;
          this.form = emptyForm();
          this.statusFilter = 'PENDING';
          this.$toast.saveSuccess();
          return this.load();
        })
        .catch((e) => {
          this.formError = this.errorMessage(
            e,
            'Não foi possível enviar o pedido.',
          );
        })
        .finally(() => {
          this.sending = false;
        });
    },
    onOpen(item, action) {
      this.deciding = item;
      this.action = action;
      this.note = '';
      this.error = null;
    },
    onDecide() {
      this.error = null;
      if (this.action === 'REJECT' && !this.note.trim()) {
        this.error = 'Escreva o motivo da recusa.';
        return;
      }
      this.http
        .update(this.deciding.id, {
          retificationAction: this.action,
          note: this.note.trim() || null,
        })
        .then(() => {
          this.deciding = null;
          this.$toast.updateSuccess();
          return this.load();
        })
        .catch((e) => {
          this.error = this.errorMessage(
            e,
            'Não foi possível decidir o pedido.',
          );
        });
    },
    onCancel(item) {
      this.http
        .deleteAll({ids: [item.id]})
        .then(() => this.load())
        .catch(() => this.load());
    },
  },
};
</script>

<style src="../escala/br-escala.scss" lang="scss"></style>
<style lang="scss" scoped>
.br-correction {
  display: flex;
  gap: 1rem;
  justify-content: space-between;
  padding: 0.75rem 0;
  border-bottom: 1px solid #f0f0f0;
  font-size: 0.85rem;

  &__body {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
  }

  &__side {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.4rem;
  }

  &__form {
    margin-bottom: 0.5rem;
  }

  &__records {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    margin-bottom: 0.75rem;
  }

  &__record {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    padding: 0.4rem 0.6rem;
    border: 1px solid #e8eaef;
    border-radius: 0.5rem;
    font-size: 0.85rem;
    cursor: pointer;

    &.is-selected {
      border-color: #ff7b1d;
    }
  }

  &__note {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.75rem;
    font-weight: 600;
    margin-bottom: 0.5rem;
  }
}

@media (max-width: 600px) {
  .br-correction {
    flex-direction: column;

    &__side {
      flex-direction: row;
      flex-wrap: wrap;
      align-items: center;
    }
  }
}
</style>
