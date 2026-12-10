/**
 * BR (021): utilidades das telas de escala, regra e inconsistencias.
 */

export const DIAS = [
  {id: 1, curto: 'Seg', nome: 'Segunda'},
  {id: 2, curto: 'Ter', nome: 'Terça'},
  {id: 3, curto: 'Qua', nome: 'Quarta'},
  {id: 4, curto: 'Qui', nome: 'Quinta'},
  {id: 5, curto: 'Sex', nome: 'Sexta'},
  {id: 6, curto: 'Sáb', nome: 'Sábado'},
  {id: 7, curto: 'Dom', nome: 'Domingo'},
];

export const TIPOS = {
  CICLO: '12x36 (plantão dia sim, dia não)',
  SEMANAL: 'Por dia da semana',
  NAO_REGISTRA: 'Não registra ponto',
};

export const CATEGORIAS = {
  '12X36': '12x36',
  COMERCIAL: 'Comercial',
  HORISTA: 'Horista',
  NOTURNA: 'Noturna',
  CINCO_DIAS: '5 dias',
  ESTAGIO: 'Estágio',
  SONO: 'Sono',
  NAO_REGISTRA: 'Não registra',
  OUTRA: 'Outra',
};

/** 125 -> "02:05"; -7 -> "-00:07" */
export function hm(minutos) {
  if (minutos === null || minutos === undefined) return '';
  const neg = minutos < 0;
  const m = Math.abs(minutos);
  const h = Math.floor(m / 60);
  return `${neg ? '-' : ''}${String(h).padStart(2, '0')}:${String(
    m % 60,
  ).padStart(2, '0')}`;
}

/** "02:05" -> 125; invalido -> null */
export function minutos(texto) {
  const r = /^(\d{1,3}):([0-5]\d)$/.exec(String(texto ?? '').trim());
  return r ? Number(r[1]) * 60 + Number(r[2]) : null;
}

export const HORARIO = /^([01]\d|2[0-3]):[0-5]\d$/;

/** Minutos previstos de uma lista de horarios [entrada, saida, entrada, saida] (vira a meia-noite). */
export function previstaDosHorarios(horarios) {
  const hs = horarios.filter((h) => h);
  if (hs.length === 0 || hs.length % 2 || hs.some((h) => !HORARIO.test(h))) {
    return null;
  }
  let base = 0;
  let anterior = null;
  const abs = hs.map((h) => {
    const [hh, mm] = h.split(':').map(Number);
    let v = hh * 60 + mm + base;
    if (anterior !== null && v <= anterior) {
      base += 1440;
      v += 1440;
    }
    anterior = v;
    return v;
  });
  let total = 0;
  for (let i = 0; i < abs.length; i += 2) total += abs[i + 1] - abs[i];
  return total;
}

/** "2026-12-10" -> "10/12/2026" */
export function dataBr(iso) {
  if (!iso) return '';
  const [y, m, d] = iso.substring(0, 10).split('-');
  return `${d}/${m}/${y}`;
}

export function mensagemDeErro(e, padrao) {
  return e?.response?.data?.error?.message ?? e?.data?.error?.message ?? padrao;
}
