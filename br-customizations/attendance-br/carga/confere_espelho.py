#!/usr/bin/env python3
"""
Confere o calculo do Orange contra o espelho de ponto da Solides.

Para cada escala pedida, pega a primeira pessoa daquela escala no espelho,
passa as batidas dela (as do espelho) pela apuracao do Orange
(ApuracaoPeriodo, a mesma do relatorio de jornada) com a escala e a fase
cadastradas no Orange, e compara o saldo de cada dia e o total com o que a
Solides deu. Nada e' gravado.

Uso (no host):
  python3 confere_espelho.py ~/solides-exportacao/16-espelhos/16-espelho-2026-10-20_a_2026-11-19.pdf \
      ~/solides-exportacao/01-colaboradores-ativos.xlsx \
      "ESCALA 12X36 06:00 ÀS 18:00" "ESCALA 18:00 ÁS 06:00" "COMERCIAL 08:00 ÁS 18:00"

Saida sem nome nem CPF (pessoa 1, 2, ...). O arquivo intermediario com as
batidas fica em /tmp e e' apagado no fim.

Ajustes da Solides que o Orange ainda nao tem (atestado, abono, folga dada,
compensacao) entram como "abono" no dia, para a comparacao medir so' a regra.
"""
import datetime
import json
import os
import re
import subprocess
import sys
import tempfile

import openpyxl
import pdfplumber
import pymupdf

sys.path.insert(0, os.path.dirname(__file__))
from carga_escalas import mysql, so_digitos  # noqa: E402

HM = re.compile(r'^-?\d{1,3}:\d{2}$')
REPO = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..', '..'))
VENDOR = os.environ.get('ORANGE_VENDOR', os.path.expanduser('~/orangehrm-repo/src/vendor'))


def hm(s):
    neg = s.startswith('-')
    h, m = s.lstrip('-').split(':')
    v = int(h) * 60 + int(m)
    return -v if neg else v


def pagina_da_pessoa(pdf_path, cpf):
    doc = pymupdf.open(pdf_path)
    for i, pg in enumerate(doc):
        if 'CPF: %s' % cpf in pg.get_text():
            return i
    return None


def ler_pagina(page):
    ws = page.extract_words(x_tolerance=1.5)
    txt = page.extract_text()
    per = re.search(r'(\d{2})/(\d{2})/(\d{4}) a (\d{2})/(\d{2})/(\d{4})', txt)
    hdr = {w['text']: w for w in ws if w['text'] in ('TRABALHADAS', 'ABONO', 'PREVISTAS', 'SALDO')}
    cols = {k: (hdr[n]['x0'] + hdr[n]['x1']) / 2 for k, n in
            (('trab', 'TRABALHADAS'), ('abono', 'ABONO'), ('prev', 'PREVISTAS'), ('saldo', 'SALDO'))}
    ytop = hdr['TRABALHADAS']['bottom']
    tot = [w for w in ws if w['text'] == 'Total:' and w['top'] > ytop]
    ybot = tot[0]['top'] if tot else 10 ** 6
    corpo = [w for w in ws if ytop < w['top'] < ybot - 1]
    anc = [w for w in corpo if re.match(r'^\d{2}/\d{2}$', w['text']) and w['x0'] < 45]
    linhas = {id(a): [] for a in anc}
    for w in corpo:
        if w in anc:
            continue
        a = min(anc, key=lambda a: abs(a['top'] - w['top']))
        linhas[id(a)].append(w)
    dias = []
    for a in anc:
        d, m = a['text'].split('/')
        ano = int(per.group(3)) if int(m) >= int(per.group(2)) else int(per.group(6))
        r = {'data': '%04d-%s-%s' % (ano, m, d), 'batidas': [], 'saldo': 0, 'prev': 0, 'texto': ''}
        texto = []
        for w in sorted(linhas[id(a)], key=lambda w: (round(w['top']), w['x0'])):
            t = w['text'].replace('(m)', '').replace('(a)', '')
            if w['x0'] < 80 and not HM.match(t):
                continue
            if HM.match(t) and w['x1'] < cols['trab'] - 25:
                r['batidas'].append(t)
            elif HM.match(t):
                c = min(cols, key=lambda k: abs(cols[k] - (w['x0'] + w['x1']) / 2))
                r[c] = hm(t)
            elif t not in ('|', '-'):
                texto.append(t)
        r['texto'] = ' '.join(texto)
        dias.append(r)
    total = re.search(r'Total: (.*)', txt).group(1).split()
    return per, sorted(dias, key=lambda r: r['data']), total


def para_datetimes(data, batidas):
    """'18:04','22:35','23:35','06:08' -> pares com data (o relogio que volta passou a meia-noite)."""
    dia = datetime.date.fromisoformat(data)
    out, anterior, desloc = [], None, 0
    for b in batidas:
        h, m = map(int, b.split(':'))
        v = h * 60 + m
        if anterior is not None and v < anterior:
            desloc += 1
        anterior = v
        out.append((dia + datetime.timedelta(days=desloc)).isoformat() + ' %02d:%02d:00' % (h, m))
    pares = []
    for i in range(0, len(out) - 1, 2):
        pares.append({'in': out[i], 'out': out[i + 1]})
    return pares


def main():
    espelho, planilha, escalas = sys.argv[1], sys.argv[2], sys.argv[3:]
    wb = openpyxl.load_workbook(planilha, read_only=True)
    linhas = list(wb.active.iter_rows(values_only=True))
    cab = next(i for i, l in enumerate(linhas) if l and l[0] == 'Colaborador')
    h = {v: i for i, v in enumerate(linhas[cab]) if v}
    por_escala = {}
    for l in linhas[cab + 1:]:
        if l and l[0]:
            por_escala.setdefault(l[h['Escala Vigente']], []).append(so_digitos(str(l[h['CPF']])))

    pdf = pdfplumber.open(espelho)
    casos = []
    for esc in escalas:
        for cpf in por_escala.get(esc, []):
            pg = pagina_da_pessoa(espelho, cpf)
            if pg is None:
                continue
            per, dias, total = ler_pagina(pdf.pages[pg])
            if sum(1 for d in dias if d['batidas']) < 8:
                continue  # pouca batida (ferias): tenta a proxima pessoa
            emp = mysql("SELECT emp_number FROM hs_hr_employee WHERE REPLACE(REPLACE(emp_ssn_num,'.',''),'-','') = '%s' AND termination_id IS NULL" % cpf)
            if not emp:
                continue
            vig = mysql('SELECT e.id, p.inicio, IFNULL(p.data_referencia, \'\') FROM ohrm_br_escala_pessoa p JOIN ohrm_br_escala e ON e.id = p.escala_id WHERE p.emp_number = %s ORDER BY p.inicio DESC LIMIT 1' % emp[0][0])
            if not vig:
                continue
            batidas, feriados, abonos, solides = [], {}, [], {}
            for d in dias:
                batidas += para_datetimes(d['data'], d['batidas'])
                if 'FERIADO' in d['texto']:
                    feriados[d['data']] = 'feriado'
                if re.search(r'ATESTADO|ABONO|FOLGA|FÉRIAS|FERIADO \d|^FERIADO$', d['texto']) and 'FALTA' not in d['texto']:
                    abonos.append(d['data'])
                solides[d['data']] = {'saldo': d.get('saldo') or 0, 'prev': d.get('prev') or 0, 'texto': d['texto']}
            casos.append({
                'rotulo': 'pessoa %d (%s)' % (len(casos) + 1, esc),
                'escalaId': int(vig[0][0]),
                'referencia': vig[0][2] or None,
                'inicio': dias[0]['data'], 'fim': dias[-1]['data'],
                'batidas': batidas, 'feriados': feriados, 'abonos': abonos,
                'solides': solides, 'totalSolides': total,
            })
            break
        else:
            print('sem caso para a escala %s' % esc)

    # as escalas, como estao no Orange
    ids = sorted({c['escalaId'] for c in casos})
    defs = {}
    for i in ids:
        e = mysql('SELECT nome, tipo, categoria, ciclo_trabalho, ciclo_folga, IFNULL(trabalha_feriado, \'\') FROM ohrm_br_escala WHERE id = %d' % i)[0]
        js = mysql("SELECT dia_semana, LEFT(entrada1,5), LEFT(saida1,5), IFNULL(LEFT(entrada2,5),''), IFNULL(LEFT(saida2,5),'') FROM ohrm_br_escala_jornada WHERE escala_id = %d" % i)
        defs[i] = {'nome': e[0], 'tipo': e[1], 'categoria': e[2], 'cicloTrabalho': int(e[3]), 'cicloFolga': int(e[4]),
                   'trabalhaFeriado': None if e[5] == '' else e[5] == '1',
                   'jornadas': {j[0]: [x for x in j[1:] if x] for j in js}}
    regra = mysql('SELECT tolerancia_min, dia_fechamento, LEFT(noturna_inicio,5), LEFT(noturna_fim,5), noturna_ficta FROM ohrm_br_regra_ponto WHERE ativa = 1 LIMIT 1')[0]

    with tempfile.TemporaryDirectory() as tmp:
        with open(os.path.join(tmp, 'casos.json'), 'w') as f:
            json.dump({'casos': casos, 'escalas': defs, 'regra': {
                'toleranciaMin': int(regra[0]), 'diaFechamento': int(regra[1]),
                'noturnaInicio': regra[2], 'noturnaFim': regra[3], 'noturnaFicta': regra[4] == '1'}}, f)
        r = subprocess.run(['docker', 'run', '--rm', '-v', REPO + ':/app', '-v', VENDOR + ':/app/src/vendor',
                            '-v', tmp + ':/dados', '-w', '/app', 'orangehrm/orangehrm:latest',
                            'php', '/app/br-customizations/attendance-br/carga/confere_espelho.php', '/dados/casos.json'],
                           capture_output=True, text=True)
        print(r.stdout)
        if r.returncode:
            print(r.stderr)


if __name__ == '__main__':
    main()
