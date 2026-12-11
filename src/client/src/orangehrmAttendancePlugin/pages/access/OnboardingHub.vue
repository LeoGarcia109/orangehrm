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

      <p v-if="state.status === 'ENVIADO'" class="br-onb__banner is-ok">
        {{ state.farewell }}
      </p>
      <p v-else-if="state.status === 'APROVADO'" class="br-onb__banner is-ok">
        Sua ficha foi aprovada pelo RH. Bem-vindo(a)!
      </p>
      <template v-else>
        <p v-if="state.status === 'DEVOLVIDO'" class="br-onb__banner is-warn">
          O RH pediu correção: {{ state.decisionNote }}
        </p>
        <p class="br-onb__text">{{ state.welcome }}</p>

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
              v-for="f in group.fields"
              :key="f.key"
              class="br-access__field"
            >
              {{ label(f) }}<span v-if="required(f)"> *</span>
              <select v-if="f.options" v-model="data[f.key]">
                <option value=""></option>
                <option v-for="o in f.options" :key="o" :value="o">
                  {{ o }}
                </option>
              </select>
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

const GROUPS = [
  {
    title: 'Dados pessoais',
    fields: [
      {key: 'nascimento', type: 'date'},
      {key: 'genero', options: ['Masculino', 'Feminino', 'Outro']},
      {
        key: 'estadoCivil',
        options: [
          'Solteiro(a)',
          'Casado(a)',
          'União estável',
          'Divorciado(a)',
          'Viúvo(a)',
        ],
      },
      {
        key: 'escolaridade',
        options: [
          'Fundamental incompleto',
          'Fundamental completo',
          'Médio incompleto',
          'Médio completo',
          'Superior incompleto',
          'Superior completo',
          'Pós-graduação',
        ],
      },
      {key: 'curso'},
      {key: 'nacionalidade'},
      {key: 'naturalidade'},
      {key: 'nomeMae'},
      {key: 'nomePai'},
      {
        key: 'racaEtnia',
        options: [
          'Branca',
          'Preta',
          'Parda',
          'Amarela',
          'Indígena',
          'Prefiro não informar',
        ],
      },
      {key: 'pcd', options: ['Não', 'Sim']},
      {key: 'filhos', numeric: true},
    ],
  },
  {
    title: 'Endereço',
    fields: [
      {key: 'cep', numeric: true},
      {key: 'logradouro'},
      {key: 'numero'},
      {key: 'complemento'},
      {key: 'bairro'},
      {key: 'cidade'},
      {key: 'uf', options: UF},
    ],
  },
  {
    title: 'Documentos',
    fields: [
      {key: 'rg'},
      {key: 'rgOrgao'},
      {key: 'rgData', type: 'date'},
      {key: 'pis', numeric: true},
      {key: 'titulo', numeric: true},
      {key: 'tituloZona', numeric: true},
      {key: 'tituloSecao', numeric: true},
      {key: 'ctps', numeric: true},
      {key: 'ctpsSerie'},
      {key: 'cnh', numeric: true},
      {key: 'cnhValidade', type: 'date'},
      {key: 'reservista'},
    ],
  },
  {
    title: 'Contatos',
    fields: [
      {key: 'celular', type: 'tel'},
      {key: 'telefone', type: 'tel'},
      {key: 'email', type: 'email'},
      {key: 'emergenciaNome'},
      {key: 'emergenciaParentesco'},
      {key: 'emergenciaTelefone', type: 'tel'},
    ],
  },
  {
    title: 'Conta para o salário',
    fields: [{key: 'banco'}, {key: 'agencia', numeric: true}, {key: 'conta'}],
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
        .then(() => this.run('onboarding_submit'))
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
      background: #e6f4ea;
      color: #2e7d32;
    }

    &.is-warn {
      background: #fff4e5;
      color: #8a5300;
    }
  }

  &__steps {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin: 0.8rem 0 1rem;

    button {
      padding: 0.5rem 0.8rem;
      border: 1px solid #dfe2e8;
      border-radius: 1rem;
      background: #fff;
      font: inherit;
      font-size: 0.85rem;
      cursor: pointer;

      &.is-on {
        border-color: #ff7b1d;
        color: #ff7b1d;
        font-weight: 700;
      }
    }
  }

  &__group-title {
    margin: 1rem 0 0.5rem;
    font-weight: 800;
    color: #ff7b1d;
  }

  &__doc {
    display: flex;
    gap: 0.8rem;
    justify-content: space-between;
    align-items: center;
    padding: 0.7rem 0;
    border-bottom: 1px solid #f0f0f0;
    font-size: 0.88rem;
  }

  &__muted {
    color: #64728c;
    font-size: 0.8rem;
  }

  &__upload {
    flex-shrink: 0;
    padding: 0.5rem 0.8rem;
    border: 1px solid #ff7b1d;
    border-radius: 0.6rem;
    color: #ff7b1d;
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
    border-top: 1px solid #f0f0f0;
  }
}
</style>
