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

<!-- BR (026): o ponto do posto. CPF + PIN + foto pela webcam; ninguem fica
     logado e a tela volta sozinha ao inicio. -->
<template>
  <div class="br-kiosk" @click="touch" @keydown="touch">
    <img v-if="bannerSrc" class="br-kiosk__banner" :src="bannerSrc" alt="" />

    <div v-if="view === 'loading'" class="br-kiosk__card">…</div>

    <div v-else-if="view === 'unregistered'" class="br-kiosk__card">
      <p class="br-kiosk__big">
        Este computador não está registrado como ponto do posto.
      </p>
      <p class="br-kiosk__muted">
        O RH registra em Ponto › Ponto do posto, entrando no Orange neste
        computador.
      </p>
    </div>

    <div v-else-if="view === 'home'" class="br-kiosk__card">
      <p class="br-kiosk__unit">{{ device.unit }}</p>
      <p class="br-kiosk__clock">{{ clock }}</p>
      <p class="br-kiosk__muted">{{ today }}</p>
      <button class="br-kiosk__button" @click="start('punch')">
        Bater ponto
      </button>
      <button
        class="br-kiosk__button br-kiosk__button--ghost"
        @click="start('correction')"
      >
        Pedir correção do ponto
      </button>
    </div>

    <div v-else-if="view === 'cpf'" class="br-kiosk__card">
      <p class="br-kiosk__big">Digite o seu CPF</p>
      <input
        ref="cpfInput"
        v-model="cpf"
        class="br-kiosk__input"
        inputmode="numeric"
        maxlength="14"
        autocomplete="off"
        @keyup.enter="askPin"
      />
      <p v-if="error" class="br-kiosk__error">{{ error }}</p>
      <button class="br-kiosk__button" @click="askPin">Continuar</button>
      <button class="br-kiosk__button br-kiosk__button--ghost" @click="reset">
        Cancelar
      </button>
    </div>

    <div v-else-if="view === 'sending'" class="br-kiosk__card">
      <p class="br-kiosk__big">Registrando…</p>
    </div>

    <div v-else-if="view === 'done'" class="br-kiosk__card">
      <i class="oxd-icon bi-check-circle-fill br-kiosk__ok"></i>
      <p class="br-kiosk__big">{{ doneText }}</p>
      <p v-if="doneNote" class="br-kiosk__muted">{{ doneNote }}</p>
    </div>

    <div
      v-else-if="view === 'correction'"
      class="br-kiosk__card br-kiosk__card--wide"
    >
      <p class="br-kiosk__big">{{ firstName }}, o que aconteceu?</p>
      <label class="br-kiosk__field">
        <select v-model="form.recordId">
          <option :value="null">Esqueci de bater (falta a batida)</option>
          <option v-for="r in records" :key="r.id" :value="r.id">
            Corrigir: entrada {{ br(r.punchIn) }} · saída {{ br(r.punchOut) }}
          </option>
        </select>
      </label>
      <div class="br-kiosk__grid">
        <label class="br-kiosk__field">
          Entrada certa (dia)
          <input v-model="form.inDate" type="date" />
        </label>
        <label class="br-kiosk__field">
          Entrada certa (hora)
          <input v-model="form.inTime" type="time" />
        </label>
        <label class="br-kiosk__field">
          Saída certa (dia)
          <input v-model="form.outDate" type="date" />
        </label>
        <label class="br-kiosk__field">
          Saída certa (hora)
          <input v-model="form.outTime" type="time" />
        </label>
      </div>
      <label class="br-kiosk__field">
        Motivo
        <select v-model="form.motive">
          <option v-for="m in motives" :key="m" :value="m">{{ m }}</option>
        </select>
      </label>
      <label class="br-kiosk__field">
        Explique (obrigatório em "Outro")
        <input v-model="form.note" maxlength="300" />
      </label>
      <p v-if="error" class="br-kiosk__error">{{ error }}</p>
      <button class="br-kiosk__button" @click="sendCorrection">
        Enviar pedido
      </button>
      <button class="br-kiosk__button br-kiosk__button--ghost" @click="reset">
        Cancelar
      </button>
    </div>

    <punch-pin-pad
      v-if="view === 'pin'"
      :error="error"
      @entered="onPin"
      @cancel="reset"
    />
    <punch-camera
      v-if="view === 'camera'"
      :optional="false"
      action-label="Tirar a foto e bater"
      @captured="onPhoto"
      @cancel="reset"
    />
  </div>
</template>

<script>
import PunchCamera from '@/orangehrmAttendancePlugin/components/PunchCamera.vue';
import PunchPinPad from '@/orangehrmAttendancePlugin/components/PunchPinPad.vue';

import {KIOSK_TOKEN_KEY} from '@/orangehrmAttendancePlugin/utils/kiosk';
const IDLE_MS = 45000;
const DONE_MS = 6000;
const MOTIVES = [
  'Esquecimento',
  'Sistema indisponível',
  'Bati no horário errado',
  'Outro',
];

function emptyForm() {
  return {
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
  name: 'BrKiosk',
  components: {'punch-camera': PunchCamera, 'punch-pin-pad': PunchPinPad},
  props: {
    bannerSrc: {type: String, default: null},
  },
  data() {
    return {
      view: 'loading',
      device: null,
      mode: 'punch',
      cpf: '',
      pin: '',
      firstName: '',
      records: [],
      form: emptyForm(),
      error: null,
      doneText: '',
      doneNote: '',
      clock: '',
      today: '',
      motives: MOTIVES,
      idleTimer: null,
      tick: null,
    };
  },
  computed: {
    url() {
      return `${window.appGlobal.baseUrl}/attendance/brQuiosque/api`;
    },
    token() {
      try {
        return window.localStorage.getItem(KIOSK_TOKEN_KEY);
      } catch (e) {
        return null;
      }
    },
  },
  beforeMount() {
    this.updateClock();
    this.tick = setInterval(this.updateClock, 1000);
    if (!this.token) {
      this.view = 'unregistered';
      return;
    }
    this.call('GET')
      .then((device) => {
        this.device = device;
        this.view = 'home';
      })
      .catch(() => {
        this.view = 'unregistered';
      });
  },
  beforeUnmount() {
    clearInterval(this.tick);
    clearTimeout(this.idleTimer);
  },
  methods: {
    call(method, body = null) {
      return fetch(this.url, {
        method,
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Br-Kiosk': this.token || '',
        },
        body: body === null ? undefined : JSON.stringify(body),
        credentials: 'omit',
      }).then((response) =>
        response.json().then((json) => {
          if (!response.ok) {
            return Promise.reject({status: response.status, data: json});
          }
          return json.data;
        }),
      );
    },
    updateClock() {
      const now = new Date();
      this.clock = now.toLocaleTimeString('pt-BR', {
        hour: '2-digit',
        minute: '2-digit',
      });
      this.today = now.toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: '2-digit',
        month: 'long',
      });
    },
    br(value) {
      if (!value) return '—';
      const [date, time] = value.split(' ');
      const [y, m, d] = date.split('-');
      return `${d}/${m}/${y.slice(2)} ${time}`;
    },
    touch() {
      clearTimeout(this.idleTimer);
      if (
        this.view !== 'home' &&
        this.view !== 'unregistered' &&
        this.view !== 'loading'
      ) {
        this.idleTimer = setTimeout(this.reset, IDLE_MS);
      }
    },
    reset() {
      clearTimeout(this.idleTimer);
      this.cpf = '';
      this.pin = '';
      this.firstName = '';
      this.records = [];
      this.form = emptyForm();
      this.error = null;
      this.view = this.device ? 'home' : 'unregistered';
    },
    start(mode) {
      this.mode = mode;
      this.error = null;
      this.view = 'cpf';
      this.touch();
      this.$nextTick(() => this.$refs.cpfInput?.focus());
    },
    askPin() {
      if (this.cpf.replace(/\D/g, '').length !== 11) {
        this.error = 'O CPF tem 11 números.';
        return;
      }
      this.error = null;
      this.view = 'pin';
    },
    fail(e) {
      if (e?.status === 404) {
        this.device = null;
        this.view = 'unregistered';
        return;
      }
      this.error = e?.data?.error?.message || 'Não deu certo. Tente de novo.';
    },
    onPin(pin) {
      this.pin = pin;
      this.error = null;
      if (this.mode === 'punch') {
        this.view = 'camera';
        return;
      }
      this.call('POST', {action: 'records', cpf: this.cpf, pin: this.pin})
        .then((data) => {
          this.firstName = data.firstName;
          this.records = data.records;
          this.view = 'correction';
        })
        .catch((e) => {
          this.fail(e);
          if (this.view !== 'unregistered') this.view = 'pin';
        });
    },
    onPhoto(photo) {
      this.view = 'sending';
      this.call('POST', {action: 'punch', cpf: this.cpf, pin: this.pin, photo})
        .then((r) => {
          this.done(
            `${r.firstName}, ${
              r.punch === 'IN' ? 'entrada' : 'saída'
            } registrada às ${r.time}.`,
            r.pendency
              ? 'A batida foi para o RH aprovar (este computador é de outro posto ou o posto não tem cerca).'
              : '',
          );
        })
        .catch((e) => {
          this.fail(e);
          if (this.view !== 'unregistered') this.view = 'pin';
        });
    },
    sendCorrection() {
      const f = this.form;
      const hasIn = f.inDate && f.inTime;
      const hasOut = f.outDate && f.outTime;
      if (!hasIn && !hasOut) {
        this.error = 'Informe o horário certo da entrada ou da saída.';
        return;
      }
      if (f.motive === 'Outro' && !f.note.trim()) {
        this.error = 'Explique o motivo.';
        return;
      }
      this.error = null;
      this.call('POST', {
        action: 'correction',
        cpf: this.cpf,
        pin: this.pin,
        recordId: f.recordId,
        punchInDate: hasIn ? f.inDate : null,
        punchInTime: hasIn ? f.inTime : null,
        punchOutDate: hasOut ? f.outDate : null,
        punchOutTime: hasOut ? f.outTime : null,
        reason: f.note.trim() ? `${f.motive} — ${f.note.trim()}` : f.motive,
      })
        .then((r) =>
          this.done(
            `${r.firstName}, pedido enviado ao RH.`,
            'Você recebe a resposta na caixa de avisos do app.',
          ),
        )
        .catch((e) => this.fail(e));
    },
    done(text, note) {
      this.cpf = '';
      this.pin = '';
      this.doneText = text;
      this.doneNote = note;
      this.view = 'done';
      clearTimeout(this.idleTimer);
      this.idleTimer = setTimeout(this.reset, DONE_MS);
    },
  },
};
</script>

<style lang="scss" scoped>
.br-kiosk {
  box-sizing: border-box;
  min-height: 100vh;
  padding: 1.5rem 1rem;
  background: var(--br-chao, #f6f7fb);
  font-family: 'Nunito Sans', sans-serif;

  &__banner {
    display: block;
    max-height: 64px;
    margin: 0 auto 1.5rem;
  }

  &__card {
    max-width: 460px;
    margin: 0 auto;
    padding: 2rem 1.5rem;
    border-top: 4px solid var(--br-acc, #ff7b1d);
    border-radius: 1rem;
    background: var(--br-mesa, #fff);
    text-align: center;

    &--wide {
      max-width: 620px;
      text-align: left;
    }
  }

  &__unit {
    margin: 0;
    font-weight: 800;
    font-size: 1.2rem;
    color: var(--br-acc-tx, #ff7b1d);
  }

  &__clock {
    margin: 0.4rem 0 0;
    font-size: 4rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
  }

  &__big {
    font-size: 1.25rem;
    font-weight: 700;
  }

  &__muted {
    color: var(--br-texto-2, #64728c);
    text-transform: capitalize;
  }

  &__ok {
    font-size: 3.5rem;
    color: var(--br-verde, #2e7d32);
  }

  &__error {
    color: var(--br-vermelho, #c62828);
  }

  &__input {
    width: 100%;
    box-sizing: border-box;
    padding: 0.9rem;
    border: 1px solid var(--br-fio, #dfe2e8);
    border-radius: 0.7rem;
    font-size: 1.6rem;
    text-align: center;
    letter-spacing: 0.08em;
  }

  &__grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0 0.8rem;
  }

  &__field {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    margin-bottom: 0.8rem;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--br-texto-2, #5c5c5c);

    input,
    select {
      padding: 0.6rem;
      border: 1px solid var(--br-fio, #dfe2e8);
      border-radius: 0.6rem;
      font: inherit;
      font-weight: 400;
    }
  }

  &__button {
    display: block;
    width: 100%;
    margin-top: 0.8rem;
    padding: 1rem;
    border: none;
    border-radius: 0.8rem;
    background: var(--br-acc, #ff7b1d);
    color: #fff;
    font: inherit;
    font-size: 1.1rem;
    font-weight: 700;
    cursor: pointer;

    &--ghost {
      background: var(--br-btn, #fff);
      border: 1px solid var(--br-acc, #ff7b1d);
      color: var(--br-acc-tx, #ff7b1d);
    }
  }
}
</style>
