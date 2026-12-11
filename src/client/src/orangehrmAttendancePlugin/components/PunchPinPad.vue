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

<!-- BR (025): o PIN de 6 numeros, pedido em toda batida. -->
<template>
  <div class="ohrm-punch-pin" role="dialog" aria-modal="true">
    <div class="ohrm-punch-pin__sheet">
      <p class="ohrm-punch-pin__title">{{ title || 'Digite o seu PIN' }}</p>
      <div class="ohrm-punch-pin__dots">
        <span
          v-for="i in 6"
          :key="i"
          class="ohrm-punch-pin__dot"
          :class="{'is-on': pin.length >= i}"
        ></span>
      </div>
      <p v-if="error" class="ohrm-punch-pin__error">{{ error }}</p>
      <div class="ohrm-punch-pin__keys">
        <button v-for="d in digits" :key="d" type="button" @click="press(d)">
          {{ d }}
        </button>
        <button type="button" class="is-muted" @click="$emit('cancel')">
          Cancelar
        </button>
        <button type="button" @click="press('0')">0</button>
        <button type="button" class="is-muted" @click="back">⌫</button>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'PunchPinPad',
  props: {
    title: {type: String, default: null},
    error: {type: String, default: null},
  },
  emits: ['entered', 'cancel'],
  data() {
    return {pin: '', digits: ['1', '2', '3', '4', '5', '6', '7', '8', '9']};
  },
  mounted() {
    window.addEventListener('keydown', this.onKey);
  },
  beforeUnmount() {
    window.removeEventListener('keydown', this.onKey);
  },
  methods: {
    press(d) {
      if (this.pin.length >= 6) return;
      this.pin += d;
      if (this.pin.length === 6) {
        const pin = this.pin;
        this.pin = '';
        this.$emit('entered', pin);
      }
    },
    back() {
      this.pin = this.pin.slice(0, -1);
    },
    onKey(e) {
      if (/^\d$/.test(e.key)) this.press(e.key);
      else if (e.key === 'Backspace') this.back();
      else if (e.key === 'Escape') this.$emit('cancel');
    },
  },
};
</script>

<style lang="scss" scoped>
.ohrm-punch-pin {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(0, 0, 0, 0.45);

  &__sheet {
    width: 100%;
    max-width: 420px;
    box-sizing: border-box;
    padding: 1.25rem 1.25rem 1.75rem;
    border-radius: 1.25rem 1.25rem 0 0;
    background: var(--br-mesa, #fff);
    text-align: center;
  }

  &__title {
    margin: 0 0 1rem;
    font-weight: 700;
    font-size: 1.05rem;
  }

  &__dots {
    display: flex;
    justify-content: center;
    gap: 0.7rem;
    margin-bottom: 0.8rem;
  }

  &__dot {
    width: 0.9rem;
    height: 0.9rem;
    border-radius: 50%;
    border: 2px solid var(--br-acc, #ff7b1d);

    &.is-on {
      background: var(--br-acc, #ff7b1d);
    }
  }

  &__error {
    margin: 0 0 0.6rem;
    color: var(--br-vermelho, #c62828);
    font-size: 0.85rem;
  }

  &__keys {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.6rem;

    button {
      padding: 0.9rem 0;
      border: none;
      border-radius: 0.8rem;
      background: var(--br-recuo, #f3f4f7);
      font-size: 1.3rem;
      font-weight: 700;
      cursor: pointer;

      &.is-muted {
        font-size: 0.85rem;
        background: transparent;
        color: var(--br-texto-2, #64728c);
      }
    }
  }
}
</style>
