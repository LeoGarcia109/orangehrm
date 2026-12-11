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

<!-- BR (025): o cadastro pelo link. A pessoa confere CPF e nascimento, cria
     a senha do app e o PIN da batida e tira a selfie de referencia. Ninguem
     do RH ve ou digita nada disso. -->
<template>
  <div class="ohrm-assessment-public br-access">
    <img
      v-if="bannerSrc"
      class="ohrm-assessment-public__banner"
      :src="bannerSrc"
      alt=""
    />

    <div v-if="view === 'loading'" class="ohrm-assessment-public__card">
      <p class="ohrm-assessment-public__muted">…</p>
    </div>

    <div v-else-if="view === 'inactive'" class="ohrm-assessment-public__card">
      <i class="oxd-icon bi-link-45deg ohrm-assessment-public__icon"></i>
      <p class="ohrm-assessment-public__message">
        Este link não está mais ativo. Peça um novo ao RH.
      </p>
    </div>

    <div v-else-if="view === 'check'" class="ohrm-assessment-public__card">
      <h1 class="ohrm-assessment-public__title">Olá, {{ state.firstName }}!</h1>
      <p class="br-access__text">
        <template v-if="state.purpose === 'ONBOARDING'">
          Aqui você faz a sua admissão: preenche a ficha, manda os documentos e
          cria a senha e o PIN do app de ponto.
        </template>
        <template v-else-if="state.purpose === 'REDEFINIR'">
          Aqui você cria uma senha nova e um PIN novo para o app de ponto.
        </template>
        <template v-else>
          Aqui você cria o seu acesso ao app de ponto do Grupo HRR: a senha para
          entrar e o PIN de 6 números que você digita em toda batida.
        </template>
        Só você vai saber os dois. Este link vale até {{ state.expiresAt }}.
      </p>
      <p class="br-access__text">Para começar, confirme seus dados:</p>
      <label class="br-access__field">
        CPF
        <input
          v-model="cpf"
          inputmode="numeric"
          autocomplete="off"
          placeholder="000.000.000-00"
          maxlength="14"
        />
      </label>
      <label v-if="state.asksBirthday" class="br-access__field">
        Data de nascimento
        <input v-model="birthday" type="date" />
      </label>
      <p v-if="error" class="br-access__error">{{ error }}</p>
      <button class="br-access__button" :disabled="busy" @click="onCheck">
        Continuar
      </button>
    </div>

    <onboarding-hub
      v-else-if="view === 'onboarding'"
      :call="onboardingCall"
      :first-name="state.firstName"
      @secrets="view = 'secrets'"
      @inactive="view = 'inactive'"
    />

    <div v-else-if="view === 'secrets'" class="ohrm-assessment-public__card">
      <h1 class="ohrm-assessment-public__title">Senha e PIN</h1>
      <p class="br-access__text">
        Para entrar no app você vai usar o seu <strong>CPF</strong> e esta
        senha. {{ state.passwordRules }}
      </p>
      <label class="br-access__field">
        Senha
        <input v-model="password" type="password" autocomplete="new-password" />
      </label>
      <label class="br-access__field">
        Repita a senha
        <input
          v-model="passwordAgain"
          type="password"
          autocomplete="new-password"
        />
      </label>
      <p class="br-access__text">
        O <strong>PIN</strong> tem 6 números e é pedido em toda batida. Não use
        sequência (123456), número repetido (000000) nem a sua data de
        nascimento. Não conte para ninguém.
      </p>
      <label class="br-access__field">
        PIN
        <input
          v-model="pin"
          type="password"
          inputmode="numeric"
          maxlength="6"
          autocomplete="off"
        />
      </label>
      <label class="br-access__field">
        Repita o PIN
        <input
          v-model="pinAgain"
          type="password"
          inputmode="numeric"
          maxlength="6"
          autocomplete="off"
        />
      </label>
      <p v-if="error" class="br-access__error">{{ error }}</p>
      <button class="br-access__button" @click="onSecrets">Continuar</button>
    </div>

    <div v-else-if="view === 'selfie'" class="ohrm-assessment-public__card">
      <h1 class="ohrm-assessment-public__title">Selfie</h1>
      <p class="br-access__text">
        Tire uma foto do seu rosto, de frente e com boa luz. Ela vai para a sua
        ficha e serve para conferir as fotos das batidas.
      </p>
      <img v-if="selfie" :src="selfie" class="br-access__selfie" alt="" />
      <button
        class="br-access__button br-access__button--ghost"
        @click="showCamera = true"
      >
        {{ selfie ? 'Tirar de novo' : 'Abrir a câmera' }}
      </button>
      <p v-if="error" class="br-access__error">{{ error }}</p>
      <button
        class="br-access__button"
        :disabled="!selfie || busy"
        @click="onComplete"
      >
        Concluir cadastro
      </button>
    </div>

    <div v-else-if="view === 'done'" class="ohrm-assessment-public__card">
      <i
        class="oxd-icon bi-check-circle-fill ohrm-assessment-public__icon is-done"
      ></i>
      <p class="ohrm-assessment-public__message">
        Pronto, {{ result.firstName }}! Seu acesso está criado.
      </p>
      <p class="br-access__text">
        Entre no app com o usuário <strong>{{ result.username }}</strong> e a
        senha que você criou. Em toda batida o app vai pedir o seu PIN.
      </p>
      <a class="br-access__button" :href="loginUrl">Entrar no app</a>
    </div>

    <punch-camera
      v-if="showCamera"
      action-label="Tirar a selfie"
      @captured="onCaptured"
      @cancel="showCamera = false"
    />
  </div>
</template>

<script>
import PunchCamera from '@/orangehrmAttendancePlugin/components/PunchCamera.vue';
import OnboardingHub from '@/orangehrmAttendancePlugin/pages/access/OnboardingHub.vue';

/**
 * Fetch puro em vez do APIService: link morto responde 404, que aqui e'
 * resultado esperado, nao erro para toast.
 */
export default {
  name: 'AccessPublic',
  components: {'punch-camera': PunchCamera, 'onboarding-hub': OnboardingHub},
  props: {
    token: {type: String, required: true},
    bannerSrc: {type: String, default: null},
  },
  data() {
    return {
      view: 'loading',
      state: null,
      cpf: '',
      birthday: '',
      password: '',
      passwordAgain: '',
      pin: '',
      pinAgain: '',
      selfie: null,
      showCamera: false,
      busy: false,
      error: null,
      result: null,
    };
  },
  computed: {
    url() {
      return `${
        window.appGlobal.baseUrl
      }/attendance/brAcesso/${encodeURIComponent(this.token)}/api`;
    },
    loginUrl() {
      return `${window.appGlobal.baseUrl}/auth/login`;
    },
  },
  beforeMount() {
    this.call('GET')
      .then((state) => {
        this.state = state;
        this.view = 'check';
      })
      .catch(() => {
        this.view = 'inactive';
      });
  },
  methods: {
    call(method, body = null) {
      return fetch(this.url, {
        method,
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
        },
        body: body === null ? undefined : JSON.stringify(body),
        credentials: 'same-origin',
      }).then((response) =>
        response.json().then((json) => {
          if (!response.ok) {
            return Promise.reject({status: response.status, data: json});
          }
          return json.data;
        }),
      );
    },
    fail(e, fallback) {
      if (e?.status === 404) {
        this.view = 'inactive';
        return;
      }
      this.error = e?.data?.error?.message || fallback;
    },
    onboardingCall(step, extra = {}) {
      return this.call('POST', {
        step,
        cpf: this.cpf,
        birthday: this.birthday,
        ...extra,
      });
    },
    onCheck() {
      this.error = null;
      this.busy = true;
      this.call('POST', {step: 'check', cpf: this.cpf, birthday: this.birthday})
        .then(() => {
          this.view =
            this.state.purpose === 'ONBOARDING' ? 'onboarding' : 'secrets';
        })
        .catch((e) => this.fail(e, 'Não foi possível conferir. Tente de novo.'))
        .finally(() => {
          this.busy = false;
        });
    },
    onSecrets() {
      this.error = null;
      if (!this.password || this.password !== this.passwordAgain) {
        this.error = 'As duas senhas digitadas não são iguais.';
        return;
      }
      if (!/^\d{6}$/.test(this.pin)) {
        this.error = 'O PIN tem que ter 6 números.';
        return;
      }
      if (this.pin !== this.pinAgain) {
        this.error = 'Os dois PINs digitados não são iguais.';
        return;
      }
      this.view = 'selfie';
    },
    onCaptured(dataUrl) {
      this.selfie = dataUrl;
      this.showCamera = false;
    },
    onComplete() {
      this.error = null;
      this.busy = true;
      this.call('POST', {
        step: 'complete',
        cpf: this.cpf,
        birthday: this.birthday,
        password: this.password,
        passwordAgain: this.passwordAgain,
        pin: this.pin,
        pinAgain: this.pinAgain,
        selfie: this.selfie,
      })
        .then((result) => {
          this.result = result;
          this.password = this.passwordAgain = this.pin = this.pinAgain = '';
          // na admissao, volta para a lista de passos
          this.view =
            this.state.purpose === 'ONBOARDING' ? 'onboarding' : 'done';
        })
        .catch((e) => {
          this.fail(e, 'Não foi possível concluir. Tente de novo.');
          // senha fraca ou PIN facil: volta para a etapa certa
          if (this.error && /Senha|PIN/.test(this.error)) {
            this.view = 'secrets';
          }
        })
        .finally(() => {
          this.busy = false;
        });
    },
  },
};
</script>

<style src="../assessment/assessment-public.scss" lang="scss"></style>
<style lang="scss">
.br-access {
  &__text {
    margin: 0 0 0.8rem;
    font-size: 0.92rem;
    line-height: 1.5;
    color: var(--br-texto, #3a3a3a);
  }

  &__field {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    margin-bottom: 0.8rem;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--br-texto-2, #5c5c5c);

    input {
      padding: 0.7rem 0.8rem;
      border: 1px solid var(--br-fio, #dfe2e8);
      border-radius: 0.6rem;
      font: inherit;
      font-size: 1rem;
      font-weight: 400;
    }
  }

  &__error {
    margin: 0 0 0.8rem;
    color: var(--br-vermelho, #c62828);
    font-size: 0.85rem;
  }

  &__button {
    display: block;
    width: 100%;
    box-sizing: border-box;
    margin-top: 0.4rem;
    padding: 0.85rem;
    border: none;
    border-radius: 0.7rem;
    background: var(--br-acc, #ff7b1d);
    color: #fff;
    font: inherit;
    font-weight: 700;
    text-align: center;
    text-decoration: none;
    cursor: pointer;

    &:disabled {
      opacity: 0.5;
    }

    &--ghost {
      background: var(--br-btn, #fff);
      color: var(--br-acc-tx, #ff7b1d);
      border: 1px solid var(--br-acc, #ff7b1d);
    }
  }

  &__selfie {
    display: block;
    max-width: 200px;
    margin: 0 auto 0.6rem;
    border-radius: 0.75rem;
  }
}
</style>
