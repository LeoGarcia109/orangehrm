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

<!-- BR (022): fila do gestor e do RH. Cada batida que foi para aprovacao,
     com a foto, o motivo, a distancia da cerca e a justificativa de quem
     bateu. Aprovar faz a batida entrar no calculo; recusar exige observacao. -->
<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">
        {{ $t('attendance.fotocerca_queue_title') }}
      </oxd-text>
      <oxd-text tag="p" class="ohrm-pendency__intro">
        {{ $t('attendance.fotocerca_queue_intro') }}
      </oxd-text>
      <oxd-divider />

      <oxd-form-row>
        <oxd-grid :cols="3" class="orangehrm-full-width-grid">
          <oxd-grid-item>
            <oxd-input-field
              v-model="statusFilter"
              type="select"
              :label="$t('general.status')"
              :options="statusOptions"
              :clear="false"
              @update:model-value="load"
            />
          </oxd-grid-item>
        </oxd-grid>
      </oxd-form-row>

      <oxd-divider />

      <oxd-text v-if="isLoading" tag="p">
        {{ $t('attendance.history_loading') }}
      </oxd-text>
      <oxd-text v-else-if="!items.length" tag="p">
        {{ $t('attendance.fotocerca_queue_empty') }}
      </oxd-text>

      <div v-else class="ohrm-pendency__list">
        <article v-for="item in items" :key="item.id" class="ohrm-pendency">
          <a
            v-if="item.hasPhoto"
            class="ohrm-pendency__photo"
            :href="photoUrl(item.recordId, item.punch)"
            target="_blank"
            rel="noopener"
          >
            <img
              :src="photoUrl(item.recordId, item.punch)"
              :alt="$t('attendance.fotocerca_photo_alt')"
              loading="lazy"
            />
            <span
              v-if="item.photoIntegrity && item.photoIntegrity !== 'integra'"
              class="ohrm-pendency__tamper"
            >
              {{ $t(`attendance.fotocerca_photo_${item.photoIntegrity}`) }}
            </span>
          </a>
          <div v-else class="ohrm-pendency__photo ohrm-pendency__photo--none">
            <i class="oxd-icon bi-camera-video-off"></i>
            <span>{{ $t('attendance.fotocerca_no_photo') }}</span>
          </div>

          <div class="ohrm-pendency__body">
            <div class="ohrm-pendency__line">
              <strong>{{ item.employeeName }}</strong>
              <span v-if="item.unitName" class="ohrm-pendency__muted">
                · {{ item.unitName }}
              </span>
            </div>
            <div class="ohrm-pendency__line">
              {{
                item.punch === 'IN'
                  ? $t('attendance.fotocerca_punch_in')
                  : $t('attendance.fotocerca_punch_out')
              }}
              <strong>{{ formatPunch(item.punchTime) }}</strong>
            </div>
            <div class="ohrm-pendency__reasons">
              <span
                v-for="reason in item.reasons"
                :key="reason"
                class="ohrm-pendency__reason"
              >
                {{ $t(reasonLabelKey(reason)) }}
              </span>
            </div>
            <div class="ohrm-pendency__muted">
              <template v-if="item.detail.distanciaMetros !== undefined">
                {{
                  $t('attendance.fotocerca_distance', {
                    meters: item.detail.distanciaMetros,
                    fence: item.detail.cercaMaisProxima || '—',
                  })
                }}
              </template>
              <template v-if="item.detail.sinaisGps">
                ·
                {{
                  item.detail.sinaisGps
                    .map((s) => $t(gpsSignalLabelKey(s)))
                    .join(', ')
                }}
              </template>
              <template v-if="item.detail.atrasoMinutos">
                ·
                {{
                  $t('attendance.fotocerca_late_minutes', {
                    minutes: item.detail.atrasoMinutos,
                  })
                }}
              </template>
              <template v-if="item.accuracy !== null">
                ·
                {{
                  $t('attendance.fotocerca_accuracy', {
                    meters: Math.round(item.accuracy),
                  })
                }}
              </template>
              <a
                v-if="mapUrl(item.latitude, item.longitude)"
                :href="mapUrl(item.latitude, item.longitude)"
                target="_blank"
                rel="noopener"
              >
                · {{ $t('attendance.fotocerca_see_map') }}
              </a>
            </div>
            <div v-if="item.justification" class="ohrm-pendency__line">
              <i class="oxd-icon bi-chat-left-text"></i>
              {{ $t(justificationLabelKey(item.justification)) }}
              <template v-if="item.justificationNote">
                — {{ item.justificationNote }}
              </template>
            </div>
            <div v-if="item.status !== 'PENDING'" class="ohrm-pendency__muted">
              {{ item.decidedBy }} · {{ item.decidedAt }}
              <template v-if="item.decisionNote">
                — {{ item.decisionNote }}
              </template>
            </div>
          </div>

          <div class="ohrm-pendency__side">
            <span
              class="ohrm-br-status"
              :class="`is-${item.status.toLowerCase()}`"
            >
              {{ $t(statusLabelKey(item.status)) }}
            </span>
            <template v-if="item.canDecide">
              <oxd-button
                display-type="success"
                size="small"
                :label="$t('attendance.fotocerca_approve')"
                @click="onOpen(item, 'approve')"
              />
              <oxd-button
                display-type="danger"
                size="small"
                :label="$t('attendance.fotocerca_reject')"
                @click="onOpen(item, 'reject')"
              />
            </template>
          </div>
        </article>
      </div>
    </div>

    <oxd-dialog v-if="deciding" @update:show="deciding = null">
      <oxd-text tag="p" class="orangehrm-modal-title">
        {{
          action === 'approve'
            ? $t('attendance.fotocerca_approve')
            : $t('attendance.fotocerca_reject')
        }}
        — {{ deciding.employeeName }}
      </oxd-text>
      <oxd-input-field
        v-model="justification"
        type="select"
        :label="$t('attendance.fotocerca_justification')"
        :options="justificationOptions"
      />
      <oxd-input-field
        v-model="note"
        type="textarea"
        :label="
          action === 'reject' || needsNote
            ? $t('attendance.fotocerca_note_required')
            : $t('attendance.fotocerca_note_optional')
        "
      />
      <p v-if="error" class="ohrm-br-error">{{ error }}</p>
      <oxd-form-actions>
        <oxd-button
          display-type="ghost"
          :label="$t('general.cancel')"
          @click="deciding = null"
        />
        <oxd-button
          :display-type="action === 'approve' ? 'success' : 'danger'"
          :label="
            action === 'approve'
              ? $t('attendance.fotocerca_approve')
              : $t('attendance.fotocerca_reject')
          "
          @click="onDecide"
        />
      </oxd-form-actions>
    </oxd-dialog>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {
  JUSTIFICATIONS,
  reasonLabelKey,
  justificationLabelKey,
  gpsSignalLabelKey,
  statusLabelKey,
  photoUrl,
  mapUrl,
} from '@/orangehrmAttendancePlugin/utils/punchPendency';

const NOTE_REQUIRED = ['EM_SERVICO', 'TROCA_DE_PLANTAO'];

export default {
  name: 'BrPunchPendencies',
  setup() {
    const http = new APIService(
      window.appGlobal.baseUrl,
      '/api/v2/attendance/br/punch-pendencies',
    );
    // Recusas de regra (ja' decidida, sem observacao) aparecem no dialogo
    http.setIgnorePath('/api/v2/attendance/br/punch-pendencies');
    return {http};
  },
  data() {
    return {
      isLoading: false,
      items: [],
      statusFilter: {id: 'PENDING', label: ''},
      deciding: null,
      action: 'approve',
      justification: null,
      note: '',
      error: null,
    };
  },
  computed: {
    statusOptions() {
      return [
        {id: 'PENDING', label: this.$t('attendance.fotocerca_status_pending')},
        {
          id: 'APPROVED',
          label: this.$t('attendance.fotocerca_status_approved'),
        },
        {
          id: 'REJECTED',
          label: this.$t('attendance.fotocerca_status_rejected'),
        },
        {id: 'ALL', label: this.$t('attendance.fotocerca_status_all')},
      ];
    },
    justificationOptions() {
      return JUSTIFICATIONS.map((code) => ({
        id: code,
        label: this.$t(justificationLabelKey(code)),
      }));
    },
    needsNote() {
      return NOTE_REQUIRED.includes(this.justification?.id);
    },
  },
  beforeMount() {
    this.load();
  },
  methods: {
    reasonLabelKey,
    justificationLabelKey,
    gpsSignalLabelKey,
    statusLabelKey,
    photoUrl,
    mapUrl,
    formatPunch(value) {
      if (!value) return '—';
      const [date, time] = value.split(' ');
      const [y, m, d] = date.split('-');
      return `${d}/${m}/${y} ${time}`;
    },
    load() {
      this.isLoading = true;
      const status = this.statusFilter?.id ?? 'PENDING';
      return this.http
        .request({
          method: 'GET',
          params: {queue: true, status: status === 'ALL' ? null : status},
        })
        .then((response) => {
          this.items = response.data.data;
        })
        .catch(() => {
          this.items = [];
        })
        .finally(() => {
          this.isLoading = false;
        });
    },
    onOpen(item, action) {
      this.deciding = item;
      this.action = action;
      this.note = '';
      this.error = null;
      const current = item.justification
        ? this.justificationOptions.find((o) => o.id === item.justification)
        : null;
      this.justification = current ?? null;
    },
    onDecide() {
      this.error = null;
      if ((this.action === 'reject' || this.needsNote) && !this.note.trim()) {
        this.error = this.$t('attendance.fotocerca_note_required');
        return;
      }
      const item = this.deciding;
      this.http
        .request({
          method: 'PUT',
          data: {
            id: item.id,
            action: this.action,
            note: this.note.trim() || null,
            justification:
              this.justification && this.justification.id !== item.justification
                ? this.justification.id
                : null,
            justificationNote: this.note.trim() || null,
          },
        })
        .then(() => {
          this.deciding = null;
          return this.$toast.updateSuccess();
        })
        .then(() => this.load())
        .catch((e) => {
          this.error =
            e?.data?.error?.message ??
            e?.response?.data?.error?.message ??
            this.$t('general.error');
        });
    },
  },
};
</script>

<style src="../inbox/br-inbox.scss" lang="scss"></style>
<style lang="scss" scoped>
.ohrm-pendency {
  display: grid;
  grid-template-columns: 6rem 1fr auto;
  gap: 1rem;
  padding: 1rem 0;
  border-bottom: 1px solid var(--br-fio, #ececec);

  @media (max-width: 640px) {
    grid-template-columns: 5rem 1fr;

    &__side {
      grid-column: 1 / -1;
    }
  }

  &__intro {
    color: var(--br-texto-2, #6c757c);
    font-size: 0.9rem;
  }

  &__list {
    display: flex;
    flex-direction: column;
  }

  &__photo {
    position: relative;
    width: 100%;
    aspect-ratio: 1 / 1;
    border-radius: 0.75rem;
    overflow: hidden;
    background: var(--br-recuo, #f2f2f2);

    img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }

    &--none {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.25rem;
      color: var(--br-texto-3, #8a8a8a);
      font-size: 0.75rem;
      text-align: center;
    }
  }

  &__tamper {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    padding: 0.15rem;
    background: #d0453d;
    color: #fff;
    font-size: 0.7rem;
    font-weight: 700;
    text-align: center;
  }

  &__body {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    min-width: 0;
    font-size: 0.9rem;
  }

  &__line {
    color: var(--br-texto, #333);
  }

  &__muted {
    color: var(--br-texto-2, #6c757c);
    font-size: 0.82rem;
  }

  &__reasons {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
  }

  &__reason {
    padding: 0.1rem 0.55rem;
    border-radius: 1rem;
    background: var(--br-ambar-tinta, #fff1dc);
    color: var(--br-ambar-tx, #8a5a00);
    font-size: 0.78rem;
    font-weight: 600;
  }

  &__side {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;

    @media (max-width: 640px) {
      flex-direction: row;
      justify-content: flex-end;
      align-items: center;
    }
  }
}
</style>
