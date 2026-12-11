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

<!-- BR (022): batidas do proprio funcionario que foram para aprovacao. Ele ve
     o motivo e pode justificar (Esquecimento, Sistema indisponivel, Troca de
     plantao). "Em servico" e' so' do gestor. -->
<template>
  <section v-if="items.length" class="ohrm-mobile-pendency">
    <article
      v-for="item in items"
      :key="item.id"
      class="ohrm-mobile-pendency__card"
    >
      <header class="ohrm-mobile-pendency__head">
        <i class="oxd-icon bi-hourglass-split"></i>
        <span>
          {{
            item.punch === 'IN'
              ? $t('attendance.fotocerca_pending_in')
              : $t('attendance.fotocerca_pending_out')
          }}
          {{ item.punchTime ? item.punchTime.slice(11, 16) : '' }}
        </span>
      </header>
      <p class="ohrm-mobile-pendency__reasons">
        {{ reasonsLabel(item.reasons) }}
      </p>
      <p class="ohrm-mobile-pendency__hint">
        {{ $t('attendance.fotocerca_pending_hint') }}
      </p>

      <p v-if="item.justification" class="ohrm-mobile-pendency__done">
        <i class="oxd-icon bi-check2"></i>
        {{ justificationLabel(item.justification) }}
        <template v-if="item.justificationNote">
          — {{ item.justificationNote }}
        </template>
      </p>

      <div v-else class="ohrm-mobile-pendency__form">
        <label class="ohrm-mobile-pendency__label" :for="`just-${item.id}`">
          {{ $t('attendance.fotocerca_justification') }}
        </label>
        <select
          :id="`just-${item.id}`"
          v-model="forms[item.id].justification"
          class="ohrm-mobile-pendency__input"
        >
          <option value="">—</option>
          <option v-for="code in employeeCodes" :key="code" :value="code">
            {{ justificationLabel(code) }}
          </option>
        </select>
        <textarea
          v-model="forms[item.id].note"
          class="ohrm-mobile-pendency__input"
          rows="2"
          :placeholder="
            needsNote(forms[item.id].justification)
              ? $t('attendance.fotocerca_note_required')
              : $t('attendance.fotocerca_note_optional')
          "
        ></textarea>
        <p v-if="forms[item.id].error" class="ohrm-mobile-pendency__error">
          {{ forms[item.id].error }}
        </p>
        <button
          type="button"
          class="ohrm-mobile-pendency__send"
          :disabled="!forms[item.id].justification || forms[item.id].saving"
          @click="onJustify(item)"
        >
          {{ $t('attendance.fotocerca_send_justification') }}
        </button>
      </div>
    </article>
  </section>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {
  reasonLabelKey,
  justificationLabelKey,
} from '@/orangehrmAttendancePlugin/utils/punchPendency';

export default {
  name: 'MobilePunchPendencies',
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/punch-pendencies',
    );
    http.setIgnorePath('/api/v2/attendance/br/punch-pendencies');
    return {http};
  },
  data() {
    return {
      items: [],
      justifications: [],
      forms: {},
    };
  },
  computed: {
    employeeCodes() {
      return this.justifications
        .filter((j) => !j.managerOnly)
        .map((j) => j.code);
    },
  },
  beforeMount() {
    this.load();
  },
  methods: {
    load() {
      return this.http
        .request({method: 'GET'})
        .then((response) => {
          this.justifications = response.data.meta?.justifications ?? [];
          // So' o que ainda espera decisao aparece na tela de bater
          this.items = response.data.data.filter((i) => i.status === 'PENDING');
          const forms = {};
          this.items.forEach((i) => {
            forms[i.id] = this.forms[i.id] ?? {
              justification: '',
              note: '',
              error: null,
              saving: false,
            };
          });
          this.forms = forms;
        })
        .catch(() => {
          this.items = [];
        });
    },
    needsNote(code) {
      return Boolean(
        this.justifications.find((j) => j.code === code)?.needsNote,
      );
    },
    reasonsLabel(reasons) {
      return reasons.map((r) => this.$t(reasonLabelKey(r))).join(' · ');
    },
    justificationLabel(code) {
      return this.$t(justificationLabelKey(code));
    },
    onJustify(item) {
      const form = this.forms[item.id];
      form.error = null;
      if (this.needsNote(form.justification) && !form.note.trim()) {
        form.error = this.$t('attendance.fotocerca_note_required');
        return;
      }
      form.saving = true;
      this.http
        .request({
          method: 'PUT',
          data: {
            id: item.id,
            action: 'justify',
            justification: form.justification,
            justificationNote: form.note.trim() || null,
          },
        })
        .then(() => this.load())
        .catch((error) => {
          form.error =
            error?.data?.error?.message ??
            error?.response?.data?.error?.message ??
            this.$t('general.error');
        })
        .finally(() => {
          form.saving = false;
        });
    },
  },
};
</script>

<style lang="scss" scoped>
@import './mobile-tokens';

.ohrm-mobile-pendency {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;

  &__card {
    box-sizing: border-box;
    padding: 1rem;
    border-radius: 1rem;
    border: 1px solid var(--br-ambar, #f4d4a8);
    background: var(--br-ambar-tinta, #fff8ef);
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  &__head {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 700;
    color: var(--br-ambar-tx, #8a5a00);
  }

  &__reasons {
    margin: 0;
    font-weight: 600;
    color: var(--br-texto, #333);
  }

  &__hint {
    margin: 0;
    font-size: 0.85rem;
    color: $ohrm-mobile-gray;
  }

  &__done {
    margin: 0;
    font-size: 0.9rem;
    color: $ohrm-mobile-green;
  }

  &__form {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  &__label {
    font-size: 0.8rem;
    font-weight: 600;
    color: $ohrm-mobile-gray;
  }

  &__input {
    box-sizing: border-box;
    width: 100%;
    padding: 0.6rem 0.75rem;
    border: 1px solid var(--br-fio-forte, #d9d9d9);
    border-radius: 0.6rem;
    background: var(--br-campo, #fff);
    // 16px: abaixo disso o iPhone da' zoom ao tocar
    font-size: 16px;
    font-family: inherit;
  }

  &__error {
    margin: 0;
    font-size: 0.85rem;
    color: $ohrm-mobile-red;
  }

  &__send {
    min-height: 2.75rem;
    border: none;
    border-radius: 1.5rem;
    background: $ohrm-mobile-orange;
    color: #fff;
    font-size: 1rem;
    font-weight: 600;

    &:disabled {
      opacity: 0.5;
    }
  }
}
</style>
