import {csvDoFechamento, mesBr} from '../banco-horas-util';

describe('banco de horas (030)', () => {
  it('mostra a competencia como mes/ano', () => {
    expect(mesBr('2026-11')).toBe('nov/2026');
    expect(mesBr('2027-01')).toBe('jan/2027');
    expect(mesBr(null)).toBe('');
  });

  it('gera o CSV do fechamento com o negativo em horas positivas', () => {
    const csv = csvDoFechamento([
      {
        nome: 'Pessoa; Teste',
        unidade: 'Posto',
        modalidade: 'HORISTA',
        negativoMin: -95,
        descontoMin: 0,
        hePagaMin: 120,
        creditoMin: 0,
        vencidoMin: 0,
      },
    ]);
    const linhas = csv.trim().split('\n');
    expect(linhas[0]).toContain('Negativo a descontar');
    expect(linhas[1]).toBe(
      '"Pessoa; Teste";Posto;Horista;01:35;00:00;02:00;00:00;00:00',
    );
  });
});
