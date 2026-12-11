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

<!-- BR (022): a camera que abre ao bater o ponto. A foto e' tirada na hora,
     dentro da pagina (sem escolher da galeria), e sai comprimida. -->
<template>
  <div class="ohrm-punch-camera" role="dialog" aria-modal="true">
    <div class="ohrm-punch-camera__sheet">
      <p class="ohrm-punch-camera__title">
        {{ $t('attendance.fotocerca_photo_title') }}
      </p>
      <p class="ohrm-punch-camera__hint">
        {{
          optional
            ? $t('attendance.fotocerca_photo_optional_hint')
            : $t('attendance.fotocerca_photo_required_hint')
        }}
      </p>

      <div class="ohrm-punch-camera__frame">
        <video
          v-show="streaming"
          ref="video"
          class="ohrm-punch-camera__video"
          autoplay
          playsinline
          muted
        ></video>
        <p v-if="!streaming && !fallback" class="ohrm-punch-camera__wait">
          {{ $t('attendance.fotocerca_photo_opening') }}
        </p>
        <label v-if="fallback" class="ohrm-punch-camera__file">
          <i class="oxd-icon bi-camera-fill"></i>
          <span>{{ $t('attendance.fotocerca_photo_open_camera') }}</span>
          <input
            type="file"
            accept="image/*"
            capture="user"
            :disabled="busy"
            @change="onFile"
          />
        </label>
      </div>

      <p v-if="error" class="ohrm-punch-camera__error">{{ error }}</p>

      <div class="ohrm-punch-camera__actions">
        <button
          type="button"
          class="ohrm-punch-camera__button"
          :disabled="busy"
          @click="close('cancel')"
        >
          {{ $t('general.cancel') }}
        </button>
        <button
          v-if="optional"
          type="button"
          class="ohrm-punch-camera__button"
          :disabled="busy"
          @click="close('skip')"
        >
          {{ $t('attendance.fotocerca_photo_skip') }}
        </button>
        <button
          v-if="streaming"
          type="button"
          class="ohrm-punch-camera__button ohrm-punch-camera__button--primary"
          :disabled="busy"
          @click="onShoot"
        >
          <i class="oxd-icon bi-camera-fill"></i>
          {{ actionLabel || $t('attendance.fotocerca_photo_shoot') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script>
import {
  canUseCamera,
  drawToDataUrl,
  fileToCompressedDataUrl,
} from '@/orangehrmAttendancePlugin/composables/usePunchPhoto';

export default {
  name: 'PunchCamera',
  props: {
    optional: {
      type: Boolean,
      default: false,
    },
    actionLabel: {
      type: String,
      default: null,
    },
  },
  emits: ['captured', 'skip', 'cancel'],
  data() {
    return {
      stream: null,
      streaming: false,
      fallback: false,
      busy: false,
      error: null,
    };
  },
  mounted() {
    this.start();
  },
  beforeUnmount() {
    this.stop();
  },
  methods: {
    async start() {
      if (!canUseCamera()) {
        this.fallback = true;
        return;
      }
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({
          video: {
            facingMode: 'user',
            width: {ideal: 640},
            height: {ideal: 640},
          },
          audio: false,
        });
        const video = this.$refs.video;
        if (!video) {
          this.stop();
          return;
        }
        video.srcObject = this.stream;
        await video.play().catch(() => null);
        this.streaming = true;
      } catch (e) {
        // Permissao negada, sem camera ou pagina dentro de iframe sem
        // allow="camera": o campo de arquivo com capture abre a camera do
        // aparelho como alternativa.
        this.fallback = true;
        this.error = this.$t('attendance.fotocerca_photo_blocked');
      }
    },
    stop() {
      if (this.stream) {
        this.stream.getTracks().forEach((track) => track.stop());
      }
      this.stream = null;
      this.streaming = false;
    },
    onShoot() {
      const video = this.$refs.video;
      const dataUrl = video
        ? drawToDataUrl(video, video.videoWidth, video.videoHeight)
        : null;
      if (!dataUrl) {
        this.error = this.$t('attendance.fotocerca_photo_failed');
        return;
      }
      this.stop();
      this.$emit('captured', dataUrl);
    },
    async onFile(event) {
      const file = event.target.files?.[0];
      if (!file) return;
      this.busy = true;
      const dataUrl = await fileToCompressedDataUrl(file);
      this.busy = false;
      if (!dataUrl) {
        this.error = this.$t('attendance.fotocerca_photo_failed');
        return;
      }
      this.$emit('captured', dataUrl);
    },
    close(event) {
      this.stop();
      this.$emit(event);
    },
  },
};
</script>

<style lang="scss" scoped>
.ohrm-punch-camera {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(0, 0, 0, 0.55);

  @media (min-width: 600px) {
    align-items: center;
  }

  &__sheet {
    box-sizing: border-box;
    width: 100%;
    max-width: 26rem;
    padding: 1.25rem 1rem calc(1rem + env(safe-area-inset-bottom));
    border-radius: 1.25rem 1.25rem 0 0;
    background: var(--br-mesa, #fff);
    display: flex;
    flex-direction: column;
    gap: 0.75rem;

    @media (min-width: 600px) {
      border-radius: 1.25rem;
    }
  }

  &__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--br-texto, #333);
  }

  &__hint {
    margin: 0;
    font-size: 0.85rem;
    color: var(--br-texto-2, #6c757c);
  }

  &__frame {
    position: relative;
    aspect-ratio: 1 / 1;
    width: 100%;
    border-radius: 1rem;
    overflow: hidden;
    background: #1f1f1f;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__video {
    width: 100%;
    height: 100%;
    object-fit: cover;
    // Espelho so' na previa: e' como o celular mostra a camera da frente.
    transform: scaleX(-1);
  }

  &__wait {
    color: var(--br-texto-3, #ddd);
    font-size: 0.9rem;
  }

  &__file {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
    color: #fff;
    font-weight: 600;
    cursor: pointer;

    .oxd-icon {
      font-size: 2.5rem;
    }

    input {
      position: absolute;
      inset: 0;
      opacity: 0;
      cursor: pointer;
    }
  }

  &__error {
    margin: 0;
    font-size: 0.85rem;
    color: var(--br-vermelho, #d0453d);
  }

  &__actions {
    display: flex;
    gap: 0.5rem;
    justify-content: flex-end;
    flex-wrap: wrap;
  }

  &__button {
    min-height: 2.75rem;
    padding: 0 1rem;
    border: 1px solid var(--br-fio-forte, #d9d9d9);
    border-radius: 1.5rem;
    background: var(--br-btn, #fff);
    color: var(--br-texto, #333);
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;

    &--primary {
      flex: 1;
      border-color: var(--br-acc, #ff7b1d);
      background: var(--br-acc, #ff7b1d);
      color: #fff;
    }

    &:disabled {
      opacity: 0.6;
    }
  }
}
</style>
