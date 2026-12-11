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

<!-- BR (022): o RH liga uma pessoa a cercas de outros postos (quem cobre
     folga em outro posto). A cerca do posto da pessoa continua valendo. -->
<template>
  <div class="orangehrm-background-container">
    <punch-rules-card />
    <br />
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">
        {{ $t('attendance.fotocerca_people_title') }}
      </oxd-text>
      <oxd-text tag="p" class="ohrm-people-fence__intro">
        {{ $t('attendance.fotocerca_people_intro') }}
      </oxd-text>
      <oxd-divider />

      <oxd-form :loading="isSaving" @submit-valid="onAdd">
        <oxd-form-row>
          <oxd-grid :cols="3" class="orangehrm-full-width-grid">
            <oxd-grid-item>
              <employee-autocomplete
                v-model="employee"
                :rules="rules.employee"
                required
              />
            </oxd-grid-item>
            <oxd-grid-item>
              <oxd-input-field
                v-model="location"
                type="select"
                :label="$t('attendance.fotocerca_fence')"
                :options="locationOptions"
                :rules="rules.location"
                required
              />
            </oxd-grid-item>
            <oxd-grid-item class="ohrm-people-fence__add">
              <oxd-button
                type="submit"
                display-type="secondary"
                icon-name="plus"
                :label="$t('general.add')"
              />
            </oxd-grid-item>
          </oxd-grid>
        </oxd-form-row>
      </oxd-form>

      <oxd-divider />

      <oxd-form-row>
        <oxd-grid :cols="3" class="orangehrm-full-width-grid">
          <oxd-grid-item>
            <oxd-input-field
              v-model="search"
              :label="$t('attendance.fotocerca_search')"
            />
          </oxd-grid-item>
        </oxd-grid>
      </oxd-form-row>

      <oxd-text v-if="isLoading" tag="p">
        {{ $t('attendance.history_loading') }}
      </oxd-text>
      <oxd-text v-else-if="!filtered.length" tag="p">
        {{ $t('attendance.fotocerca_people_empty') }}
      </oxd-text>
      <table v-else class="ohrm-br-table">
        <thead>
          <tr>
            <th>{{ $t('general.employee') }}</th>
            <th>{{ $t('attendance.fotocerca_home_unit') }}</th>
            <th>{{ $t('attendance.fotocerca_fence') }}</th>
            <th>{{ $t('attendance.fotocerca_origin') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in filtered" :key="item.id">
            <td>{{ item.employeeName }}</td>
            <td>{{ item.homeUnit || '—' }}</td>
            <td>
              {{ item.locationName }}
              <span class="ohrm-people-fence__muted">
                ({{ item.radius }} m)
              </span>
            </td>
            <td>
              {{
                item.origin === 'SOLIDES'
                  ? $t('attendance.fotocerca_origin_solides')
                  : $t('attendance.fotocerca_origin_rh')
              }}
              <span class="ohrm-people-fence__muted">
                {{ item.createdAt }}
              </span>
            </td>
            <td>
              <oxd-icon-button
                name="trash"
                :title="$t('attendance.fotocerca_remove')"
                @click="onRemove(item)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script>
import {OxdIconButton} from '@ohrm/oxd';
import {APIService} from '@ohrm/core/util/services/api.service';
import {required, validSelection} from '@/core/util/validation/rules';
import EmployeeAutocomplete from '@/core/components/inputs/EmployeeAutocomplete';
import PunchRulesCard from './PunchRulesCard.vue';

function normalize(text) {
  return String(text || '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase();
}

export default {
  name: 'BrEmployeeGeofence',
  components: {
    'employee-autocomplete': EmployeeAutocomplete,
    'punch-rules-card': PunchRulesCard,
    'oxd-icon-button': OxdIconButton,
  },
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/employee-geofences',
    );
    return {http};
  },
  data() {
    return {
      isLoading: true,
      isSaving: false,
      items: [],
      locations: [],
      employee: null,
      location: null,
      search: '',
      rules: {
        employee: [required, validSelection],
        location: [required],
      },
    };
  },
  computed: {
    locationOptions() {
      return this.locations.map((l) => ({
        id: l.id,
        label:
          l.unitName && l.unitName !== l.name
            ? `${l.name} — ${l.unitName}`
            : l.name,
      }));
    },
    filtered() {
      const term = normalize(this.search);
      if (!term) return this.items;
      return this.items.filter((i) =>
        normalize(`${i.employeeName} ${i.locationName} ${i.homeUnit}`).includes(
          term,
        ),
      );
    },
  },
  beforeMount() {
    this.load();
  },
  methods: {
    load() {
      this.isLoading = true;
      return this.http
        .request({method: 'GET'})
        .then((response) => {
          this.items = response.data.data;
          this.locations = response.data.meta?.locations ?? [];
        })
        .finally(() => {
          this.isLoading = false;
        });
    },
    onAdd() {
      this.isSaving = true;
      this.http
        .request({
          method: 'POST',
          data: {
            empNumber: this.employee?.id,
            locationId: this.location?.id,
          },
        })
        .then(() => {
          this.employee = null;
          this.location = null;
          return this.$toast.saveSuccess();
        })
        .then(() => this.load())
        .finally(() => {
          this.isSaving = false;
        });
    },
    onRemove(item) {
      this.http
        .request({method: 'DELETE', data: {ids: [item.id]}})
        .then(() => this.$toast.deleteSuccess())
        .then(() => this.load());
    },
  },
};
</script>

<style src="../inbox/br-inbox.scss" lang="scss"></style>
<style lang="scss" scoped>
.ohrm-people-fence {
  &__intro {
    color: var(--br-texto-2, #6c757c);
    font-size: 0.9rem;
  }

  &__add {
    display: flex;
    align-items: flex-end;
  }

  &__muted {
    color: var(--br-texto-2, #6c757c);
    font-size: 0.82rem;
  }
}
</style>
