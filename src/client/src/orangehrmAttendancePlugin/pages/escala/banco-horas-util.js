/**
 * BR (030): utilidades da tela de banco de horas.
 */
import {hm} from './escala-util';

const MESES = [
  'jan',
  'fev',
  'mar',
  'abr',
  'mai',
  'jun',
  'jul',
  'ago',
  'set',
  'out',
  'nov',
  'dez',
];

/** "2026-11" -> "nov/2026" */
export function mesBr(competencia) {
  if (!competencia) return '';
  const [y, m] = competencia.split('-');
  return `${MESES[Number(m) - 1]}/${y}`;
}

function campo(v) {
  const t = String(v ?? '');
  return /[;"\n]/.test(t) ? `"${t.replace(/"/g, '""')}"` : t;
}

/**
 * O fechamento em CSV (separado por ponto e virgula, para o Excel em pt-BR),
 * para o RH e a contabilidade. Horas em HH:MM.
 */
export function csvDoFechamento(linhas) {
  const cab = [
    'Nome',
    'Unidade',
    'Modalidade',
    'Negativo a descontar',
    'Ja descontado',
    'Hora extra paga',
    'Saldo positivo',
    'Vencido',
  ];
  const corpo = linhas.map((p) =>
    [
      p.nome,
      p.unidade,
      p.modalidade === 'HORISTA' ? 'Horista' : 'Integral',
      p.negativoMin < 0 ? hm(-p.negativoMin) : '00:00',
      hm(p.descontoMin || 0),
      hm(p.hePagaMin || 0),
      hm(p.creditoMin || 0),
      hm(p.vencidoMin || 0),
    ]
      .map(campo)
      .join(';'),
  );
  return [cab.join(';'), ...corpo].join('\n') + '\n';
}
