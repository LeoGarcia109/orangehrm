<!--
/**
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
 */
 -->

<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text tag="h6" class="orangehrm-main-title">Escalas</oxd-text>
      <p class="br-escala__ajuda">
        A escala diz o que cada pessoa deve trabalhar em cada dia. O ponto
        compara as batidas com ela: o que passa vira saldo positivo no banco de
        horas, o que falta vira negativo.
      </p>
      <oxd-divider />

      <div class="br-escala__abas">
        <oxd-button
          :display-type="aba === 'escalas' ? 'secondary' : 'ghost'"
          :label="`Escalas (${escalasAtivas.length})`"
          @click="aba = 'escalas'"
        />
        <oxd-button
          :display-type="aba === 'pessoas' ? 'secondary' : 'ghost'"
          :label="`Pessoas (${pessoas.length})`"
          @click="abrirPessoas"
        />
      </div>

      <!-- ESCALAS -->
      <template v-if="aba === 'escalas'">
        <div class="br-escala__filtros">
          <label>
            Tipo
            <select v-model="filtroCategoria" class="br-escala__campo">
              <option value="">Todos</option>
              <option v-for="(rotulo, c) in categorias" :key="c" :value="c">
                {{ rotulo }}
              </option>
            </select>
          </label>
          <label class="br-escala__check">
            <input v-model="mostrarInativas" type="checkbox" />
            Mostrar inativas
          </label>
          <oxd-button
            display-type="secondary"
            icon-name="plus"
            label="Nova escala"
            @click="novaEscala"
          />
        </div>

        <oxd-text v-if="carregando" tag="p">Carregando…</oxd-text>
        <table v-else class="ohrm-br-table">
          <thead>
            <tr>
              <th>Escala</th>
              <th>Tipo</th>
              <th>Horário</th>
              <th>Por semana</th>
              <th>Pessoas</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="e in escalasFiltradas" :key="e.id">
              <td>
                {{ e.nome }}
                <div v-if="!e.ativa" class="br-escala__muted">inativa</div>
                <div v-if="e.observacao" class="br-escala__muted">
                  {{ e.observacao }}
                </div>
              </td>
              <td>{{ categorias[e.categoria] || e.categoria }}</td>
              <td>
                <template v-if="e.tipo === 'NAO_REGISTRA'">—</template>
                <template v-else-if="e.tipo === 'CICLO'">
                  {{ e.jornadas[0]?.resumo }}
                  <div class="br-escala__muted">
                    trabalha {{ e.cicloTrabalho }}, folga {{ e.cicloFolga }} ·
                    {{ hm(e.jornadas[0]?.previstaMin) }} por plantão
                  </div>
                </template>
                <template v-else>
                  <div v-for="g in resumoSemanal(e)" :key="g.dias">
                    <b>{{ g.dias }}</b> {{ g.resumo }}
                  </div>
                </template>
              </td>
              <td>
                {{ e.tipo === 'NAO_REGISTRA' ? '—' : hm(e.minutosPorSemana) }}
              </td>
              <td>
                <a
                  v-if="e.pessoas > 0"
                  href="#"
                  @click.prevent="verPessoasDa(e)"
                  >{{ e.pessoas }}</a
                >
                <template v-else>0</template>
              </td>
              <td>
                <oxd-button
                  display-type="ghost"
                  size="small"
                  label="Editar"
                  @click="editarEscala(e)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </template>

      <!-- PESSOAS -->
      <template v-else>
        <div class="br-escala__filtros">
          <label>
            Nome
            <input
              v-model="filtroNome"
              class="br-escala__campo"
              placeholder="parte do nome"
            />
          </label>
          <label>
            Escala
            <select v-model="filtroEscala" class="br-escala__campo">
              <option value="">Todas</option>
              <option value="sem">Sem escala</option>
              <option v-for="e in escalasAtivas" :key="e.id" :value="e.id">
                {{ e.nome }}
              </option>
            </select>
          </label>
        </div>

        <oxd-text v-if="carregandoPessoas" tag="p">Carregando…</oxd-text>
        <table v-else class="ohrm-br-table">
          <thead>
            <tr>
              <th>Pessoa</th>
              <th>Unidade</th>
              <th>Escala</th>
              <th>Desde</th>
              <th>Próximo plantão</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in pessoasFiltradas" :key="p.empNumber">
              <td>{{ p.nome }}</td>
              <td>{{ p.unidade || '—' }}</td>
              <td>
                <template v-if="p.escala">{{ p.escala }}</template>
                <span v-else class="br-escala__negativo">sem escala</span>
                <div v-if="p.trocaAgendada" class="br-escala__muted">
                  troca agendada para {{ dataBr(p.trocaAgendada) }}
                </div>
              </td>
              <td>
                {{ dataBr(p.inicio) }}
                <div v-if="p.origem === 'SOLIDES'" class="br-escala__muted">
                  veio da Sólides
                </div>
              </td>
              <td>{{ p.proximoPlantao ? dataBr(p.proximoPlantao) : '—' }}</td>
              <td>
                <oxd-button
                  display-type="ghost"
                  size="small"
                  label="Trocar escala"
                  @click="abrirTroca(p)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </template>
    </div>

    <!-- EDITAR ESCALA -->
    <oxd-dialog v-if="editando" @update:show="editando = null">
      <div class="br-escala__dialogo">
        <oxd-text tag="p" class="orangehrm-modal-title">
          {{ editando.id ? 'Editar escala' : 'Nova escala' }}
        </oxd-text>
        <p v-if="editando.pessoas > 0" class="br-escala__ajuda">
          {{ editando.pessoas }} pessoa(s) nesta escala. Mudar o horário muda o
          previsto delas em todos os dias, inclusive os que já passaram. Para
          mudar só daqui para a frente, crie uma escala nova e troque as pessoas
          a partir de uma data.
        </p>
        <div class="br-escala__form">
          <label>
            Nome
            <input v-model="editando.nome" class="br-escala__campo" />
          </label>
          <label>
            Como funciona
            <select v-model="editando.tipo" class="br-escala__campo">
              <option v-for="(rotulo, t) in tipos" :key="t" :value="t">
                {{ rotulo }}
              </option>
            </select>
          </label>
          <label>
            Grupo
            <select v-model="editando.categoria" class="br-escala__campo">
              <option v-for="(rotulo, c) in categorias" :key="c" :value="c">
                {{ rotulo }}
              </option>
            </select>
          </label>
          <label v-if="editando.tipo !== 'NAO_REGISTRA'">
            No feriado
            <select v-model="editando.feriado" class="br-escala__campo">
              <option value="padrao">
                Padrão ({{ editando.tipo === 'CICLO' ? 'trabalha' : 'folga' }})
              </option>
              <option value="trabalha">Trabalha</option>
              <option value="folga">Folga</option>
            </select>
          </label>
          <template v-if="editando.tipo === 'CICLO'">
            <label>
              Dias de trabalho seguidos
              <input
                v-model.number="editando.cicloTrabalho"
                type="number"
                min="1"
                max="14"
                class="br-escala__campo"
              />
            </label>
            <label>
              Dias de folga seguidos
              <input
                v-model.number="editando.cicloFolga"
                type="number"
                min="1"
                max="14"
                class="br-escala__campo"
              />
            </label>
          </template>
          <label class="br-escala__check">
            <input v-model="editando.ativa" type="checkbox" />
            Ativa (aparece para escolher)
          </label>
        </div>

        <template v-if="editando.tipo !== 'NAO_REGISTRA'">
          <div class="br-escala__secao">Horários</div>
          <p class="br-escala__ajuda">
            Entrada e saída de cada período, no formato 00:00. Deixe o 2º
            período em branco se não há intervalo. Saída menor que a entrada
            quer dizer que virou a meia-noite (ex.: 18:00 às 06:00).
          </p>
          <table class="br-escala__grade">
            <thead>
              <tr>
                <th>{{ editando.tipo === 'CICLO' ? '' : 'Trabalha' }}</th>
                <th>Entrada</th>
                <th>Saída</th>
                <th>Volta</th>
                <th>Saída</th>
                <th>Previsto</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="linha in linhasVisiveis" :key="linha.dia">
                <td>
                  <label v-if="editando.tipo === 'SEMANAL'">
                    <input v-model="linha.ativo" type="checkbox" />
                    {{ nomeDia(linha.dia) }}
                  </label>
                  <template v-else>Dia de plantão</template>
                </td>
                <td v-for="i in 4" :key="i">
                  <input
                    v-model="linha.h[i - 1]"
                    class="br-escala__campo br-escala__hora"
                    placeholder="--:--"
                    :disabled="editando.tipo === 'SEMANAL' && !linha.ativo"
                  />
                </td>
                <td>
                  {{
                    linha.ativo || editando.tipo === 'CICLO'
                      ? hm(previstaDosHorarios(linha.h)) || 'inválido'
                      : 'folga'
                  }}
                </td>
              </tr>
            </tbody>
          </table>
        </template>

        <label class="br-escala__form">
          Observação
          <input v-model="editando.observacao" class="br-escala__campo" />
        </label>

        <p v-if="erro" class="ohrm-br-error">{{ erro }}</p>
        <oxd-form-actions>
          <oxd-button
            display-type="ghost"
            label="Cancelar"
            @click="editando = null"
          />
          <oxd-button
            display-type="secondary"
            label="Salvar"
            :disabled="salvando"
            @click="salvarEscala"
          />
        </oxd-form-actions>
      </div>
    </oxd-dialog>

    <!-- TROCAR A ESCALA DE UMA PESSOA -->
    <oxd-dialog v-if="trocando" @update:show="trocando = null">
      <div class="br-escala__dialogo">
        <oxd-text tag="p" class="orangehrm-modal-title">
          Escala de {{ trocando.nome }}
        </oxd-text>
        <p class="br-escala__ajuda">
          A escala nova vale a partir do dia de início. Os dias anteriores
          continuam sendo calculados pela escala de antes.
        </p>
        <div class="br-escala__form">
          <label>
            Escala
            <select v-model="troca.escalaId" class="br-escala__campo">
              <option v-for="e in escalasAtivas" :key="e.id" :value="e.id">
                {{ e.nome }}
              </option>
            </select>
          </label>
          <label>
            A partir de
            <input
              v-model="troca.inicio"
              type="date"
              class="br-escala__campo"
            />
          </label>
          <label v-if="escalaDaTroca?.tipo === 'CICLO'">
            Um dia de plantão
            <input
              v-model="troca.dataReferencia"
              type="date"
              class="br-escala__campo"
            />
          </label>
        </div>
        <p v-if="escalaDaTroca?.tipo === 'CICLO'" class="br-escala__ajuda">
          No 12x36 duas pessoas da mesma escala podem trabalhar em dias
          trocados. Informe qualquer dia em que esta pessoa trabalha: dali o
          sistema conta dia sim, dia não, para a frente e para trás.
          <template v-if="proximosPlantoes.length">
            Com esse dia, os próximos plantões seriam:
            {{ proximosPlantoes.map(dataBr).join(', ') }}.
          </template>
        </p>
        <label class="br-escala__form">
          Observação (motivo da troca)
          <input v-model="troca.observacao" class="br-escala__campo" />
        </label>

        <div class="br-escala__secao">Histórico</div>
        <table class="ohrm-br-table">
          <tbody>
            <tr v-for="h in historico" :key="h.id">
              <td>desde {{ dataBr(h.inicio) }}</td>
              <td>
                {{ h.escala }}
                <div v-if="h.dataReferencia" class="br-escala__muted">
                  plantão de referência {{ dataBr(h.dataReferencia) }}
                </div>
              </td>
              <td class="br-escala__muted">
                {{ h.origem === 'SOLIDES' ? 'carga da Sólides' : 'pela tela' }}
                <div v-if="h.observacao">{{ h.observacao }}</div>
              </td>
              <td>
                <oxd-button
                  display-type="ghost"
                  size="small"
                  label="Apagar"
                  @click="apagarVigencia(h)"
                />
              </td>
            </tr>
            <tr v-if="!historico.length">
              <td class="br-escala__muted">Nenhuma escala ainda.</td>
            </tr>
          </tbody>
        </table>

        <p v-if="erro" class="ohrm-br-error">{{ erro }}</p>
        <oxd-form-actions>
          <oxd-button
            display-type="ghost"
            label="Fechar"
            @click="trocando = null"
          />
          <oxd-button
            display-type="secondary"
            label="Salvar troca"
            :disabled="salvando"
            @click="salvarTroca"
          />
        </oxd-form-actions>
      </div>
    </oxd-dialog>
  </div>
</template>

<script>
import {APIService} from '@ohrm/core/util/services/api.service';
import {
  DIAS,
  TIPOS,
  CATEGORIAS,
  hm,
  dataBr,
  previstaDosHorarios,
  mensagemDeErro,
} from './escala-util';

const hojeIso = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(
    2,
    '0',
  )}-${String(d.getDate()).padStart(2, '0')}`;
};

export default {
  name: 'BrEscalas',
  setup() {
    const base = window.appGlobal.baseUrl;
    const httpEscalas = new APIService(base, '/api/v2/attendance/br/escalas');
    const httpPessoas = new APIService(
      base,
      '/api/v2/attendance/br/escalas-pessoas',
    );
    // recusas de negocio aparecem dentro do dialogo
    httpEscalas.setIgnorePath('/api/v2/attendance/br/escalas');
    httpPessoas.setIgnorePath('/api/v2/attendance/br/escalas-pessoas');
    return {httpEscalas, httpPessoas};
  },
  data() {
    return {
      aba: 'escalas',
      carregando: false,
      carregandoPessoas: false,
      escalas: [],
      pessoas: [],
      filtroCategoria: '',
      mostrarInativas: false,
      filtroNome: '',
      filtroEscala: '',
      editando: null,
      trocando: null,
      troca: {},
      historico: [],
      salvando: false,
      erro: null,
      tipos: TIPOS,
      categorias: CATEGORIAS,
    };
  },
  computed: {
    escalasAtivas() {
      return this.escalas.filter((e) => e.ativa);
    },
    escalasFiltradas() {
      return this.escalas.filter(
        (e) =>
          (this.mostrarInativas || e.ativa) &&
          (!this.filtroCategoria || e.categoria === this.filtroCategoria),
      );
    },
    pessoasFiltradas() {
      const nome = this.filtroNome.trim().toLowerCase();
      return this.pessoas.filter((p) => {
        if (nome && !p.nome.toLowerCase().includes(nome)) return false;
        if (this.filtroEscala === 'sem') return !p.escalaId;
        if (this.filtroEscala) return p.escalaId === this.filtroEscala;
        return true;
      });
    },
    linhasVisiveis() {
      if (!this.editando) return [];
      return this.editando.tipo === 'CICLO'
        ? this.editando.linhas.filter((l) => l.dia === 0)
        : this.editando.linhas.filter((l) => l.dia > 0);
    },
    escalaDaTroca() {
      return this.escalas.find((e) => e.id === this.troca.escalaId);
    },
    proximosPlantoes() {
      const e = this.escalaDaTroca;
      if (!e || e.tipo !== 'CICLO' || !this.troca.dataReferencia) return [];
      const ref = new Date(`${this.troca.dataReferencia}T12:00:00`);
      const tamanho = e.cicloTrabalho + e.cicloFolga;
      const out = [];
      const d = new Date(`${hojeIso()}T12:00:00`);
      for (let i = 0; i < 20 && out.length < 4; i++) {
        const dias = Math.round((d - ref) / 86400000);
        if (((dias % tamanho) + tamanho) % tamanho < e.cicloTrabalho) {
          out.push(d.toISOString().substring(0, 10));
        }
        d.setDate(d.getDate() + 1);
      }
      return out;
    },
  },
  beforeMount() {
    this.carregarEscalas();
  },
  methods: {
    hm,
    dataBr,
    previstaDosHorarios,
    nomeDia(id) {
      return DIAS.find((d) => d.id === id)?.nome;
    },
    resumoSemanal(e) {
      // agrupa dias com o mesmo horario: "Seg–Sex 08:00-12:00 / 14:00-18:00"
      const grupos = [];
      for (const j of e.jornadas) {
        const ultimo = grupos[grupos.length - 1];
        if (ultimo && ultimo.resumo === j.resumo && ultimo.fim === j.dia - 1) {
          ultimo.fim = j.dia;
        } else {
          grupos.push({ini: j.dia, fim: j.dia, resumo: j.resumo});
        }
      }
      const curto = (id) => DIAS.find((d) => d.id === id)?.curto;
      return grupos.map((g) => ({
        dias:
          g.ini === g.fim ? curto(g.ini) : `${curto(g.ini)}–${curto(g.fim)}`,
        resumo: g.resumo,
      }));
    },
    carregarEscalas() {
      this.carregando = true;
      return this.httpEscalas
        .getAll()
        .then((r) => {
          this.escalas = r.data.data;
        })
        .finally(() => {
          this.carregando = false;
        });
    },
    carregarPessoas() {
      this.carregandoPessoas = true;
      return this.httpPessoas
        .getAll()
        .then((r) => {
          this.pessoas = r.data.data;
        })
        .finally(() => {
          this.carregandoPessoas = false;
        });
    },
    abrirPessoas() {
      this.aba = 'pessoas';
      if (!this.pessoas.length) this.carregarPessoas();
    },
    verPessoasDa(e) {
      this.filtroEscala = e.id;
      this.abrirPessoas();
    },
    linhasDe(escala) {
      const porDia = {};
      (escala?.jornadas ?? []).forEach((j) => {
        porDia[j.dia] = j.horarios;
      });
      return [0, ...DIAS.map((d) => d.id)].map((dia) => ({
        dia,
        ativo: !!porDia[dia],
        h: [...(porDia[dia] ?? []), '', '', '', ''].slice(0, 4),
      }));
    },
    novaEscala() {
      this.erro = null;
      this.editando = {
        id: null,
        nome: '',
        tipo: 'SEMANAL',
        categoria: 'COMERCIAL',
        cicloTrabalho: 1,
        cicloFolga: 1,
        feriado: 'padrao',
        ativa: true,
        observacao: '',
        pessoas: 0,
        linhas: this.linhasDe(null),
      };
    },
    editarEscala(e) {
      this.erro = null;
      this.editando = {
        ...e,
        feriado: 'padrao',
        observacao: e.observacao ?? '',
        linhas: this.linhasDe(e),
      };
    },
    salvarEscala() {
      const e = this.editando;
      const linhas =
        e.tipo === 'NAO_REGISTRA'
          ? []
          : this.linhasVisiveis.filter((l) => e.tipo === 'CICLO' || l.ativo);
      if (linhas.some((l) => previstaDosHorarios(l.h) === null)) {
        this.erro = 'Há horário inválido ou sem par (entrada sem saída).';
        return;
      }
      const corpo = {
        nome: e.nome,
        tipo: e.tipo,
        categoria: e.categoria,
        cicloTrabalho: e.cicloTrabalho,
        cicloFolga: e.cicloFolga,
        ativa: e.ativa,
        observacao: e.observacao || null,
        jornadas: linhas.map((l) => ({
          dia: l.dia,
          horarios: l.h.filter((h) => h),
        })),
      };
      if (e.feriado !== 'padrao')
        corpo.trabalhaFeriado = e.feriado === 'trabalha';
      this.salvando = true;
      this.erro = null;
      const req = e.id
        ? this.httpEscalas.update(e.id, corpo)
        : this.httpEscalas.create(corpo);
      req
        .then(() => {
          this.editando = null;
          this.$toast.saveSuccess();
          return this.carregarEscalas();
        })
        .catch((err) => {
          this.erro = mensagemDeErro(err, 'Não foi possível salvar.');
        })
        .finally(() => {
          this.salvando = false;
        });
    },
    abrirTroca(p) {
      this.erro = null;
      this.trocando = p;
      this.troca = {
        escalaId: p.escalaId ?? this.escalasAtivas[0]?.id,
        inicio: hojeIso(),
        dataReferencia: p.proximoPlantao ?? null,
        observacao: '',
      };
      this.carregarHistorico();
    },
    carregarHistorico() {
      this.historico = [];
      return this.httpPessoas
        .getAll({empNumber: this.trocando.empNumber})
        .then((r) => {
          this.historico = r.data.meta.historico ?? [];
        });
    },
    salvarTroca() {
      this.salvando = true;
      this.erro = null;
      this.httpPessoas
        .create({
          empNumber: this.trocando.empNumber,
          escalaId: this.troca.escalaId,
          inicio: this.troca.inicio,
          dataReferencia:
            this.escalaDaTroca?.tipo === 'CICLO'
              ? this.troca.dataReferencia
              : null,
          observacao: this.troca.observacao || null,
        })
        .then(() => {
          this.$toast.saveSuccess();
          this.trocando = null;
          return Promise.all([this.carregarPessoas(), this.carregarEscalas()]);
        })
        .catch((err) => {
          this.erro = mensagemDeErro(err, 'Não foi possível trocar a escala.');
        })
        .finally(() => {
          this.salvando = false;
        });
    },
    apagarVigencia(h) {
      // eslint-disable-next-line no-alert
      if (
        !window.confirm(`Apagar a escala "${h.escala}" de ${dataBr(h.inicio)}?`)
      ) {
        return;
      }
      this.httpPessoas
        .deleteAll({ids: [h.id]})
        .then(() => {
          this.$toast.deleteSuccess();
          return Promise.all([
            this.carregarHistorico(),
            this.carregarPessoas(),
          ]);
        })
        .catch((err) => {
          this.erro = mensagemDeErro(err, 'Não foi possível apagar.');
        });
    },
  },
};
</script>

<style src="./br-escala.scss" lang="scss"></style>
