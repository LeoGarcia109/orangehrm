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

<!-- BR (022): na lista de registros, as fotos da entrada e da saida e a
     situacao da pendencia (pendente nao entra no calculo). -->
<template>
  <div class="ohrm-punch-evidence">
    <a
      v-for="punch in photos"
      :key="punch"
      class="ohrm-punch-evidence__photo"
      :href="photoUrl(recordId, punch)"
      target="_blank"
      rel="noopener"
      :title="
        punch === 'IN'
          ? $t('attendance.fotocerca_punch_in')
          : $t('attendance.fotocerca_punch_out')
      "
    >
      <img :src="photoUrl(recordId, punch)" alt="" loading="lazy" />
    </a>
    <a
      v-if="status"
      class="ohrm-br-status"
      :class="`is-${status.toLowerCase()}`"
      :href="pendenciesUrl"
    >
      {{ $t(statusLabelKey(status)) }}
    </a>
    <span v-if="!photos.length && !status">—</span>
  </div>
</template>

<script>
import {
  photoUrl,
  statusLabelKey,
} from '@/orangehrmAttendancePlugin/utils/punchPendency';

export default {
  name: 'PunchEvidenceCell',
  props: {
    recordId: {
      type: Number,
      required: true,
    },
    photos: {
      type: Array,
      default: () => [],
    },
    status: {
      type: String,
      default: null,
    },
  },
  computed: {
    pendenciesUrl() {
      return `${window.appGlobal.baseUrl}/attendance/brPunchPendencies`;
    },
  },
  methods: {
    photoUrl,
    statusLabelKey,
  },
};
</script>

<style lang="scss" scoped>
.ohrm-punch-evidence {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  flex-wrap: wrap;

  &__photo {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 50%;
    overflow: hidden;
    background: var(--br-recuo, #f2f2f2);

    img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
  }

  .ohrm-br-status {
    display: inline-block;
    padding: 0.1rem 0.55rem;
    border-radius: 1rem;
    font-size: 0.75rem;
    font-weight: 600;
    text-decoration: none;

    &.is-pending {
      background: var(--br-ambar-tinta, #fff1dc);
      color: var(--br-ambar-tx, #8a5a00);
    }

    &.is-approved {
      background: var(--br-verde-tinta, #e3f4ec);
      color: var(--br-verde, #2e7d57);
    }

    &.is-rejected {
      background: var(--br-vermelho-tinta, #fbe3e1);
      color: var(--br-vermelho, #a12f28);
    }
  }
}
</style>
