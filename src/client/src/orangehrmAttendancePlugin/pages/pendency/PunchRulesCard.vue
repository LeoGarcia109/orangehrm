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

<!-- BR (022): as chaves que ligam e desligam foto, pendencia e GPS suspeito.
     O HRR ainda vai decidir se trabalha com pendencia ou recusa fora da
     cerca: aqui se muda sem mexer em codigo. -->
<template>
  <div class="orangehrm-card-container">
    <oxd-text tag="h6" class="orangehrm-main-title">
      {{ $t('attendance.fotocerca_rules_title') }}
    </oxd-text>
    <oxd-divider />
    <oxd-form :loading="isLoading" @submit-valid="onSave">
      <oxd-form-row>
        <oxd-grid :cols="2" class="orangehrm-full-width-grid">
          <oxd-grid-item>
            <oxd-input-field
              v-model="photoMode"
              type="select"
              :label="$t('attendance.fotocerca_rules_photo')"
              :options="photoOptions"
              :clear="false"
            />
          </oxd-grid-item>
          <oxd-grid-item>
            <oxd-input-field
              v-model="outsideMode"
              type="select"
              :label="$t('attendance.fotocerca_rules_outside')"
              :options="outsideOptions"
              :clear="false"
            />
          </oxd-grid-item>
          <oxd-grid-item>
            <oxd-input-field
              v-model="lateMinutes"
              :label="$t('attendance.fotocerca_rules_late')"
              :rules="rules.lateMinutes"
            />
          </oxd-grid-item>
          <oxd-grid-item>
            <!-- BR (029): quantas correcoes por mes (0 = sem limite) -->
            <oxd-input-field
              v-model="correctionMaxPerMonth"
              label="Correções por mês por pessoa (0 = sem limite)"
              :rules="rules.correctionMaxPerMonth"
            />
          </oxd-grid-item>
          <oxd-grid-item>
            <!-- BR (024): ate quantos dias para tras o funcionario pede correcao -->
            <oxd-input-field
              v-model="correctionMaxDays"
              label="Pedido de correção: até quantos dias para trás (0 = sem limite)"
              :rules="rules.correctionMaxDays"
            />
          </oxd-grid-item>
          <oxd-grid-item>
            <div class="ohrm-punch-rules__switch">
              <oxd-text tag="p" class="ohrm-punch-rules__label">
                {{ $t('attendance.fotocerca_rules_fake_gps') }}
              </oxd-text>
              <oxd-switch-input v-model="fakeGpsCheck" />
            </div>
          </oxd-grid-item>
        </oxd-grid>
      </oxd-form-row>
      <oxd-text tag="p" class="ohrm-punch-rules__hint">
        {{ $t('attendance.fotocerca_rules_hint') }}
      </oxd-text>
      <oxd-text v-if="lastChange" tag="p" class="ohrm-punch-rules__hint">
        {{ $t('attendance.fotocerca_rules_last_change', {at: lastChange.at}) }}
      </oxd-text>
      <oxd-divider />
      <oxd-form-actions>
        <submit-button />
      </oxd-form-actions>
    </oxd-form>
  </div>
</template>

<script>
import {OxdSwitchInput} from '@ohrm/oxd';
import {APIService} from '@ohrm/core/util/services/api.service';

export default {
  name: 'PunchRulesCard',
  components: {
    'oxd-switch-input': OxdSwitchInput,
  },
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/punch-rules',
    );
    return {http};
  },
  data() {
    return {
      isLoading: true,
      photoMode: null,
      outsideMode: null,
      fakeGpsCheck: true,
      lateMinutes: '60',
      correctionMaxDays: '60',
      correctionMaxPerMonth: '0',
      lastChange: null,
      rules: {
        correctionMaxPerMonth: [
          (v) =>
            (/^\d+$/.test(String(v)) && Number(v) <= 100) ||
            'Use um número de 0 a 100.',
        ],
        correctionMaxDays: [
          (v) =>
            (/^\d+$/.test(String(v)) && Number(v) <= 3650) ||
            'Use um número de 0 a 3650.',
        ],
        lateMinutes: [
          (v) =>
            (/^\d+$/.test(String(v)) && Number(v) <= 1440) ||
            this.$t('attendance.fotocerca_rules_late_invalid'),
        ],
      },
    };
  },
  computed: {
    photoOptions() {
      return ['obrigatoria', 'opcional', 'desligada'].map((id) => ({
        id,
        label: this.$t(`attendance.fotocerca_photo_mode_${id}`),
      }));
    },
    outsideOptions() {
      return ['pendencia', 'recusar'].map((id) => ({
        id,
        label: this.$t(`attendance.fotocerca_outside_mode_${id}`),
      }));
    },
  },
  beforeMount() {
    this.load();
  },
  methods: {
    fill(data) {
      this.photoMode = this.photoOptions.find((o) => o.id === data.photoMode);
      this.outsideMode = this.outsideOptions.find(
        (o) => o.id === data.outsideMode,
      );
      this.fakeGpsCheck = Boolean(data.fakeGpsCheck);
      this.lateMinutes = String(data.lateMinutes);
      this.correctionMaxDays = String(data.correctionMaxDays ?? 60);
      this.correctionMaxPerMonth = String(data.correctionMaxPerMonth ?? 0);
      this.lastChange = data.lastChange;
    },
    load() {
      this.isLoading = true;
      return this.http
        .request({method: 'GET'})
        .then((response) => this.fill(response.data.data))
        .finally(() => {
          this.isLoading = false;
        });
    },
    onSave() {
      this.isLoading = true;
      this.http
        .request({
          method: 'PUT',
          data: {
            photoMode: this.photoMode?.id,
            outsideMode: this.outsideMode?.id,
            fakeGpsCheck: this.fakeGpsCheck,
            lateMinutes: Number(this.lateMinutes),
            correctionMaxDays: Number(this.correctionMaxDays),
            correctionMaxPerMonth: Number(this.correctionMaxPerMonth),
          },
        })
        .then((response) => {
          this.fill(response.data.data);
          return this.$toast.updateSuccess();
        })
        .finally(() => {
          this.isLoading = false;
        });
    },
  },
};
</script>

<style lang="scss" scoped>
.ohrm-punch-rules {
  &__switch {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    min-height: 100%;
  }

  &__label {
    font-size: 0.85rem;
    color: var(--br-texto-2, #64728c);
  }

  &__hint {
    font-size: 0.82rem;
    color: var(--br-texto-2, #6c757c);
  }
}
</style>
