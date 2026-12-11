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

<!-- BR (027): a admissao pelo link -- boas-vindas, ficha, documentos,
     senha e PIN, enviar para o RH. -->
<template>
  <div class="ohrm-assessment-public__card br-onb">
    <p v-if="!state" class="ohrm-assessment-public__muted">…</p>
    <template v-else>
      <h1 class="ohrm-assessment-public__title">Admissão — {{ firstName }}</h1>

      <p
        v-if="state.status === 'ENVIADO'"
        class="br-onb__banner is-ok br-onb__pre"
      >
        {{ state.farewell }}
      </p>
      <p v-else-if="state.status === 'APROVADO'" class="br-onb__banner is-ok">
        Sua ficha foi aprovada pelo RH. Bem-vindo(a)!
      </p>
      <template v-else>
        <p v-if="state.status === 'DEVOLVIDO'" class="br-onb__banner is-warn">
          O RH pediu correção: {{ state.decisionNote }}
        </p>
        <p class="br-onb__text br-onb__pre">
          <template v-for="(part, i) in linkify(state.welcome)" :key="i">
            <a
              v-if="part.url"
              :href="part.url"
              target="_blank"
              rel="noopener"
              >{{ part.text }}</a
            >
            <template v-else>{{ part.text }}</template>
          </template>
        </p>

        <nav class="br-onb__steps">
          <button :class="{'is-on': tab === 'ficha'}" @click="tab = 'ficha'">
            1. Ficha <span v-if="!missingFields.length">✓</span>
          </button>
          <button :class="{'is-on': tab === 'docs'}" @click="tab = 'docs'">
            2. Documentos <span v-if="!missingDocs.length">✓</span>
          </button>
          <button :class="{'is-on': tab === 'acesso'}" @click="tab = 'acesso'">
            3. Senha e PIN <span v-if="state.secretsSet">✓</span>
          </button>
        </nav>

        <section v-if="tab === 'ficha'">
          <div v-for="group in groups" :key="group.title" class="br-onb__group">
            <p class="br-onb__group-title">{{ group.title }}</p>
            <label
              v-for="f in visibleFields(group)"
              :key="f.key"
              class="br-access__field"
            >
              {{ label(f) }}<span v-if="required(f)"> *</span>
              <select v-if="optionsFor(f)" v-model="data[f.key]">
                <option value=""></option>
                <option v-for="o in optionsFor(f)" :key="o" :value="o">
                  {{ o }}
                </option>
              </select>
              <input
                v-else-if="f.type === 'checkbox'"
                type="checkbox"
                class="br-onb__check"
                :checked="data[f.key] === 'Sim'"
                @change="(e) => (data[f.key] = e.target.checked ? 'Sim' : '')"
              />
              <input
                v-else
                v-model="data[f.key]"
                :type="f.type || 'text'"
                :inputmode="f.numeric ? 'numeric' : undefined"
                maxlength="120"
              />
            </label>
          </div>
          <p v-if="error" class="br-access__error">{{ error }}</p>
          <button class="br-access__button" :disabled="busy" @click="save">
            Salvar a ficha
          </button>
        </section>

        <section v-if="tab === 'docs'">
          <p class="br-onb__text">
            Mande uma foto bem nítida ou o PDF de cada documento. * =
            obrigatório.
          </p>
          <div v-for="d in state.docs" :key="d.code" class="br-onb__doc">
            <div>
              <strong>{{ d.label }}</strong
              ><span v-if="d.required"> *</span>
              <div v-if="d.description" class="br-onb__desc">
                <template v-for="(part, i) in linkify(d.description)" :key="i">
                  <a
                    v-if="part.url"
                    :href="part.url"
                    target="_blank"
                    rel="noopener"
                    >{{ part.text }}</a
                  >
                  <template v-else>{{ part.text }}</template>
                </template>
              </div>
              <div class="br-onb__muted">
                <template v-if="!d.status">ainda não mandou</template>
                <template v-else-if="d.status === 'ENVIADO'"
                  >enviado, aguardando o RH</template
                >
                <template v-else-if="d.status === 'APROVADO'"
                  >aprovado</template
                >
                <template v-else
                  >recusado: {{ d.note }} — mande de novo</template
                >
              </div>
            </div>
            <label v-if="d.status !== 'APROVADO'" class="br-onb__upload">
              {{ d.status ? 'Mandar de novo' : 'Mandar' }}
              <input
                type="file"
                accept="image/*,application/pdf"
                @change="(e) => upload(d, e)"
              />
            </label>
          </div>
          <p v-if="error" class="br-access__error">{{ error }}</p>
        </section>

        <section v-if="tab === 'acesso'">
          <p v-if="state.secretsSet" class="br-onb__text">
            Senha e PIN criados. Para entrar no app use o seu CPF e a senha.
          </p>
          <template v-else>
            <p class="br-onb__text">
              Crie a senha do app, o PIN de 6 números das batidas e tire a
              selfie (ela também vale como foto 3x4 da ficha).
            </p>
            <button class="br-access__button" @click="$emit('secrets')">
              Criar senha e PIN
            </button>
          </template>
        </section>

        <div class="br-onb__submit">
          <div class="br-onb__privacy br-onb__pre">{{ state.privacy }}</div>
          <label class="br-onb__accept">
            <input v-model="acceptPrivacy" type="checkbox" />
            Aceito o termo de privacidade
          </label>
          <p v-if="submitError" class="br-access__error">{{ submitError }}</p>
          <button class="br-access__button" :disabled="busy" @click="submit">
            Enviar tudo para o RH
          </button>
        </div>
      </template>
    </template>
  </div>
</template>

<script>
const UF =
  'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'.split(
    ' ',
  );

// Ordem do formulario da Solides (docs/rh/onboard-solides.md secao 3). As
// listas vem do servidor (OnboardingRules::OPTIONS); departamento e cargo nao
// sao escolhidos aqui: vem da ficha.
const GROUPS = [
  {
    title: 'Dados pessoais',
    fields: [
      {key: 'nome'},
      {key: 'email', type: 'email'},
      {key: 'saudacao'},
      {key: 'nascimento', type: 'date'},
      {key: 'genero'},
      {key: 'estadoCivil'},
      {key: 'escolaridade'},
      {key: 'curso'},
      {key: 'pcd', type: 'checkbox'},
      {key: 'pcdTipo', showIf: 'pcd'},
      {key: 'nacionalidade'},
      {key: 'racaEtnia'},
      {key: 'naturalidade'},
      {key: 'nomePai'},
      {key: 'nomeMae'},
    ],
  },
  {
    title: 'Endereço',
    fields: [
      {key: 'pais'},
      {key: 'cep', numeric: true},
      {key: 'logradouro'},
      {key: 'numero'},
      {key: 'bairro'},
      {key: 'uf', options: UF},
      {key: 'cidade'},
      {key: 'complemento'},
    ],
  },
  {
    title: 'Contatos',
    fields: [
      {key: 'celular', type: 'tel'},
      {key: 'telefone', type: 'tel'},
      {key: 'emergenciaNome'},
      {key: 'emergenciaParentesco'},
      {key: 'emergenciaTelefone', type: 'tel'},
      {key: 'emailCorporativo', type: 'email'},
    ],
  },
  {
    title: 'Documentos',
    fields: [
      {key: 'cnpj', numeric: true},
      {key: 'estrangeiro', type: 'checkbox'},
      {key: 'rg'},
      {key: 'rgData', type: 'date'},
      {key: 'rgOrgao'},
      {key: 'cnh', numeric: true},
      {key: 'reservista'},
      {key: 'titulo', numeric: true},
      {key: 'tituloZona', numeric: true},
      {key: 'tituloSecao', numeric: true},
      {key: 'pis', numeric: true},
      {key: 'ctps', numeric: true},
      {key: 'ctpsSerie'},
      {key: 'banco'},
      {key: 'agencia', numeric: true},
      {key: 'conta'},
    ],
  },
];

const MAX_BYTES = 8 * 1024 * 1024;

export default {
  name: 'OnboardingHub',
  props: {
    call: {type: Function, required: true},
    firstName: {type: String, default: ''},
  },
  emits: ['secrets', 'inactive'],
  data() {
    return {
      state: null,
      data: {},
      tab: 'ficha',
      busy: false,
      error: null,
      submitError: null,
      acceptPrivacy: false,
      groups: GROUPS,
    };
  },
  computed: {
    fieldMeta() {
      const map = {};
      (this.state?.fields || []).forEach((f) => {
        map[f.key] = f;
      });
      return map;
    },
    missingFields() {
      return (this.state?.fields || []).filter(
        (f) => f.required && !String(this.data[f.key] || '').trim(),
      );
    },
    missingDocs() {
      return (this.state?.docs || []).filter(
        (d) => d.required && !['ENVIADO', 'APROVADO'].includes(d.status),
      );
    },
  },
  beforeMount() {
    this.run('onboarding_state');
  },
  methods: {
    optionsFor(f) {
      return f.options || this.state?.options?.[f.key] || null;
    },
    visibleFields(group) {
      return group.fields.filter(
        (f) => !f.showIf || this.data[f.showIf] === 'Sim',
      );
    },
    linkify(text) {
      return String(text || '')
        .split(/(https?:\/\/\S+)/)
        .filter((t) => t !== '')
        .map((t) => (/^https?:\/\//.test(t) ? {text: t, url: t} : {text: t}));
    },
    label(f) {
      return this.fieldMeta[f.key]?.label || f.key;
    },
    required(f) {
      return !!this.fieldMeta[f.key]?.required;
    },
    apply(state) {
      this.state = state;
      this.data = {...(state.data || {})};
    },
    run(step, extra = {}) {
      this.busy = true;
      return this.call(step, extra)
        .then((state) => this.apply(state))
        .catch((e) => {
          if (e?.status === 404) {
            this.$emit('inactive');
            return Promise.reject(e);
          }
          return Promise.reject(e);
        })
        .finally(() => {
          this.busy = false;
        });
    },
    save() {
      this.error = null;
      return this.run('onboarding_save', {data: this.data}).catch((e) => {
        this.error = e?.data?.error?.message || 'Não foi possível salvar.';
      });
    },
    upload(doc, event) {
      this.error = null;
      const file = event.target.files && event.target.files[0];
      event.target.value = '';
      if (!file) return;
      if (file.size > MAX_BYTES) {
        this.error = 'Arquivo grande demais (máximo 8 MB).';
        return;
      }
      const reader = new FileReader();
      reader.onload = () => {
        this.run('onboarding_doc', {
          code: doc.code,
          filename: file.name,
          content: reader.result,
        }).catch((e) => {
          this.error =
            e?.data?.error?.message || 'Não foi possível mandar o arquivo.';
        });
      };
      reader.readAsDataURL(file);
    },
    submit() {
      this.submitError = null;
      // salva a ficha antes de enviar
      this.run('onboarding_save', {data: this.data})
        .then(() =>
          this.run('onboarding_submit', {acceptPrivacy: this.acceptPrivacy}),
        )
        .catch((e) => {
          this.submitError =
            e?.data?.error?.message || 'Não foi possível enviar.';
        });
    },
  },
};
</script>

<style lang="scss" scoped>
.br-onb {
  &__text {
    font-size: 0.92rem;
    line-height: 1.5;
  }

  &__banner {
    padding: 0.8rem 1rem;
    border-radius: 0.6rem;
    font-weight: 600;

    &.is-ok {
      background: var(--br-verde-tinta, #e6f4ea);
      color: var(--br-verde, #2e7d32);
    }

    &.is-warn {
      background: var(--br-ambar-tinta, #fff4e5);
      color: var(--br-ambar-tx, #8a5300);
    }
  }

  &__steps {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin: 0.8rem 0 1rem;

    button {
      padding: 0.5rem 0.8rem;
      border: 1px solid var(--br-fio, #dfe2e8);
      border-radius: 1rem;
      background: var(--br-btn, #fff);
      font: inherit;
      font-size: 0.85rem;
      cursor: pointer;

      &.is-on {
        border-color: var(--br-acc, #ff7b1d);
        color: var(--br-acc-tx, #ff7b1d);
        font-weight: 700;
      }
    }
  }

  &__group-title {
    margin: 1rem 0 0.5rem;
    font-weight: 800;
    color: var(--br-acc-tx, #ff7b1d);
  }

  &__doc {
    display: flex;
    gap: 0.8rem;
    justify-content: space-between;
    align-items: center;
    padding: 0.7rem 0;
    border-bottom: 1px solid var(--br-fio, #f0f0f0);
    font-size: 0.88rem;
  }

  &__muted {
    color: var(--br-texto-2, #64728c);
    font-size: 0.8rem;
  }

  &__pre {
    white-space: pre-line;
  }

  &__desc {
    font-size: 0.8rem;
    color: var(--br-texto, #3a3a3a);
    margin: 0.15rem 0;
    word-break: break-word;
  }

  &__check {
    width: 1.3rem;
    height: 1.3rem;
  }

  &__privacy {
    max-height: 12rem;
    overflow-y: auto;
    padding: 0.8rem;
    border: 1px solid var(--br-fio, #e8eaef);
    border-radius: 0.6rem;
    background: var(--br-recuo, #fafbfc);
    font-size: 0.82rem;
    line-height: 1.45;
  }

  &__accept {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    margin: 0.7rem 0;
    font-weight: 700;
  }

  &__upload {
    flex-shrink: 0;
    padding: 0.5rem 0.8rem;
    border: 1px solid var(--br-acc, #ff7b1d);
    border-radius: 0.6rem;
    color: var(--br-acc-tx, #ff7b1d);
    font-weight: 700;
    font-size: 0.82rem;
    cursor: pointer;

    input {
      display: none;
    }
  }

  &__submit {
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid var(--br-fio, #f0f0f0);
  }
}
</style>
