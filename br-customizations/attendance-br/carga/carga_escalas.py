#!/usr/bin/env python3
"""
Carga da escala de cada pessoa, da Solides para o Orange (migracao 021).

Le a exportacao da Solides (fora do git, tem dados pessoais):
  01-colaboradores-ativos.xlsx       - escala vigente e "Inicio Vigencia" de cada ativo, por CPF
  09-escala-trabalho-2026-12.pdf     - plantao/folga de cada dia de dezembro: daqui sai a FASE do 12x36
  16-espelhos/<ultimo periodo>.pdf   - so' quando a pessoa nao tem plantao em dezembro (ferias):
                                       a fase sai dos dias com horas previstas do espelho

e grava em ohrm_br_escala_pessoa (origem SOLIDES). Casa pessoa por CPF
(hs_hr_employee.emp_ssn_num) e escala por nome (ohrm_br_escala.nome, igual ao
da Solides). So' preenche o que falta: quem ja tem escala no Orange (pela carga
anterior ou pela tela) nao e' tocado. Sem --aplicar, so' simula.

Uso (no host; precisa de python3-openpyxl e pdfplumber):
  python3 carga_escalas.py ~/solides-exportacao               # simula e mostra o relatorio
  python3 carga_escalas.py ~/solides-exportacao --aplicar     # grava

O relatorio com nomes vai para <pasta>/carga-escalas-relatorio.txt (fica na
pasta da exportacao, fora do git). Na tela sai so' a contagem.

O banco e' acessado com `docker exec orangehrm-db mysql` e a senha de root que
ja' esta no ambiente do container ($MYSQL_ROOT_PASSWORD) - nenhuma senha passa
por aqui.
"""
import argparse
import collections
import datetime
import glob
import os
import re
import subprocess
import sys
import unicodedata

import openpyxl
import pdfplumber

HM = re.compile(r'^\d{2}:\d{2}$')
CODIGOS = {'P', 'F', 'Fe', 'Fr', 'Ai', 'Lm'}
CONTAINER = os.environ.get('ORANGE_DB_CONTAINER', 'orangehrm-db')
BANCO = os.environ.get('ORANGE_DB_NAME', 'orangehrm')  # para ensaiar numa copia
ORIGEM_OBS = 'carga da Solides (exportacao de 09/12/2026)'


# ----------------------------------------------------------------------------- banco

def mysql(sql, consulta=True):
    cmd = ['docker', 'exec', '-i', CONTAINER, 'sh', '-c',
           'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot --default-character-set=utf8mb4 '
           + ('--batch --raw --skip-column-names ' if consulta else '') + BANCO]
    r = subprocess.run(cmd, input=sql.encode('utf-8'), capture_output=True)
    if r.returncode != 0:
        sys.exit('erro no MySQL: ' + r.stderr.decode('utf-8', 'replace'))
    linhas = r.stdout.decode('utf-8').splitlines()
    return [l.split('\t') for l in linhas]


def q(v):
    if v is None:
        return 'NULL'
    return "'" + str(v).replace('\\', '\\\\').replace("'", "''") + "'"


# ----------------------------------------------------------------------------- leitura

def norm_nome(s):
    s = s.replace('Sem Escala', '')
    return ''.join(unicodedata.normalize('NFKD', s).encode('ascii', 'ignore').decode().upper().split())


def so_digitos(s):
    return re.sub(r'\D', '', s or '').zfill(11) if s else ''


def ler_ativos(pasta):
    wb = openpyxl.load_workbook(os.path.join(pasta, '01-colaboradores-ativos.xlsx'), read_only=True)
    linhas = list(wb.active.iter_rows(values_only=True))
    cab = next(i for i, l in enumerate(linhas) if l and l[0] == 'Colaborador')
    h = {v: i for i, v in enumerate(linhas[cab]) if v}
    out = []
    for l in linhas[cab + 1:]:
        if not l or not l[0]:
            continue
        ini = l[h['Início Vigência']]
        out.append({
            'nome': l[h['Colaborador']],
            'cpf': so_digitos(str(l[h['CPF']] or '')),
            'escala': l[h['Escala Vigente']],
            'inicio': datetime.datetime.strptime(ini, '%d/%m/%Y').date() if ini else None,
        })
    return out


def ler_escala_mes(caminho):
    """Relatorio Escala de Trabalho: nome, horarios e o codigo (P/F/Fe/Fr) de cada dia."""
    pdf = pdfplumber.open(caminho)
    mes = re.search(r'Período:\s+(\w+) de (\d{4})', pdf.pages[0].extract_text())
    meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto',
             'setembro', 'outubro', 'novembro', 'dezembro']
    ano, num_mes = int(mes.group(2)), meses.index(mes.group(1).lower()) + 1
    out = []
    dias0 = yh0 = None
    for page in pdf.pages:
        ws = page.extract_words(x_tolerance=1.2)
        um = [w for w in ws if w['text'] == '01' and 200 < w['x0'] < 215]
        if um:
            yh = um[0]['top']
            dias = {int(w['text']): (w['x0'] + w['x1']) / 2 for w in ws
                    if re.match(r'^\d{2}$', w['text']) and w['x0'] > 200 and abs(w['top'] - yh) < 3}
            dias0, yh0 = dias, yh
        elif dias0:
            dias, yh = dias0, yh0
        else:
            continue
        leg = [w for w in ws if w['text'] == 'LEGENDA']
        ybot = leg[0]['top'] - 20 if leg else 10 ** 6
        corpo = [w for w in ws if yh + 6 < w['top'] < ybot]
        ys = sorted({round(w['top']) for w in corpo if w['x0'] > 202 and w['text'] in CODIGOS})
        ancoras = []
        for y in ys:
            if not ancoras or y - ancoras[-1] > 4:
                ancoras.append(y)
        blocos = {a: [] for a in ancoras}
        for w in corpo:
            if not ancoras:
                break
            a = min(ancoras, key=lambda a: abs(a - w['top']))
            if abs(a - w['top']) <= 13:
                blocos[a].append(w)
        for a in ancoras:
            b = sorted(blocos[a], key=lambda w: (round(w['top']), w['x0']))
            nome = ' '.join(w['text'] for w in b if w['x0'] < 202 and not HM.match(w['text']))
            horas = [w['text'] for w in sorted([w for w in b if HM.match(w['text'])],
                                               key=lambda w: (round(w['top']), w['x0']))]
            seq = {}
            for w in b:
                if w['x0'] > 202 and w['text'] in CODIGOS:
                    cx = (w['x0'] + w['x1']) / 2
                    d = min(dias, key=lambda d: abs(dias[d] - cx))
                    seq[datetime.date(ano, num_mes, d)] = w['text']
            out.append({'nome': nome, 'sem_escala': 'Sem Escala' in nome, 'horas': horas, 'dias': seq})
    return out


def ler_espelho_previstos(caminho):
    """Do espelho: CPF -> dias com horas previstas (os de trabalho na escala)."""
    pdf = pdfplumber.open(caminho)
    out = {}
    for page in pdf.pages:
        txt = page.extract_text() or ''
        m = re.search(r'CPF: (\d+)', txt)
        per = re.search(r'(\d{2})/(\d{2})/(\d{4}) a (\d{2})/(\d{2})/(\d{4})', txt)
        if not m or not per:
            continue
        ws = page.extract_words(x_tolerance=1.5)
        prev = [w for w in ws if w['text'] == 'PREVISTAS']
        if not prev:
            continue
        cx = (prev[0]['x0'] + prev[0]['x1']) / 2
        datas = [w for w in ws if re.match(r'^\d{2}/\d{2}$', w['text']) and w['x0'] < 45 and w['top'] > prev[0]['bottom']]
        vals = [w for w in ws if re.match(r'^\d{1,3}:\d{2}$', w['text']) and abs((w['x0'] + w['x1']) / 2 - cx) < 12]
        dias = []
        for v in vals:
            if not datas:
                break
            d = min(datas, key=lambda d: abs(d['top'] - v['top']))
            dd, mm = d['text'].split('/')
            ano = int(per.group(3)) if int(mm) >= int(per.group(2)) else int(per.group(6))
            dias.append(datetime.date(ano, int(mm), int(dd)))
        out[m.group(1)] = sorted(set(dias))
    return out


def fase_por_dias(dias_trabalho):
    """
    Dia sim, dia nao: todos os dias de trabalho deveriam ter a mesma paridade.
    Com troca de plantao no meio, vale a paridade da maioria (empate: a dos
    dias mais recentes). Devolve (um dia de plantao, aviso ou None).
    """
    if not dias_trabalho:
        return None, 'sem dia de plantao'
    base = dias_trabalho[0]
    pares = [d for d in dias_trabalho if (d - base).days % 2 == 0]
    impares = [d for d in dias_trabalho if (d - base).days % 2]
    if not impares:
        return pares[-1], None
    if len(pares) > len(impares) or (len(pares) == len(impares) and pares[-1] > impares[-1]):
        maioria, minoria = pares, impares
    else:
        maioria, minoria = impares, pares
    return maioria[-1], '%d de %d plantoes fora do dia-sim-dia-nao (troca de plantao?)' % (
        len(minoria), len(dias_trabalho))


# ----------------------------------------------------------------------------- carga

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('pasta')
    ap.add_argument('--aplicar', action='store_true')
    ap.add_argument('--espelho', help='espelho para a fase de quem nao tem plantao no mes (padrao: o mais recente)')
    a = ap.parse_args()
    pasta = os.path.expanduser(a.pasta)

    ativos = ler_ativos(pasta)
    mes = ler_escala_mes(os.path.join(pasta, '09-escala-trabalho-2026-12.pdf'))
    por_nome = {norm_nome(m['nome']): m for m in mes}

    def no_pdf(nome):
        n = norm_nome(nome)
        if n in por_nome:
            return por_nome[n]
        cand = [k for k in por_nome if n.startswith(k) or k.startswith(n)]
        return por_nome[cand[0]] if len(cand) == 1 else None

    orange = {}
    for emp, cpf, termin in mysql('SELECT emp_number, IFNULL(emp_ssn_num, \'\'), IFNULL(termination_id, \'\') FROM hs_hr_employee WHERE purged_at IS NULL'):
        c = so_digitos(cpf)
        if c:
            orange.setdefault(c, []).append((int(emp), termin != ''))
    escalas = {nome: (int(i), tipo) for i, nome, tipo in mysql('SELECT id, nome, tipo FROM ohrm_br_escala')}
    jornada_ref = {}
    for nome, dia, e1, s1, e2, s2 in mysql(
            "SELECT e.nome, j.dia_semana, LEFT(j.entrada1,5), LEFT(j.saida1,5), IFNULL(LEFT(j.entrada2,5),''), IFNULL(LEFT(j.saida2,5),'') "
            "FROM ohrm_br_escala_jornada j JOIN ohrm_br_escala e ON e.id = j.escala_id ORDER BY j.dia_semana"):
        jornada_ref.setdefault(nome, [h for h in (e1, s1, e2, s2) if h])
    ja_tem = {int(l[0]) for l in mysql('SELECT DISTINCT emp_number FROM ohrm_br_escala_pessoa')}

    espelho = None
    rel = collections.defaultdict(list)
    inserir = []
    for p in ativos:
        quem = '%s (%s)' % (p['nome'], p['cpf'])
        emps = orange.get(p['cpf'], [])
        ativos_orange = [e for e, desligado in emps if not desligado]
        if not emps:
            rel['CPF nao encontrado no Orange'].append(quem)
            continue
        if not ativos_orange:
            rel['CPF no Orange, mas desligado la'].append(quem)
            continue
        if len(ativos_orange) > 1:
            rel['CPF em mais de uma ficha ativa no Orange (nao carregado)'].append(quem)
            continue
        emp = ativos_orange[0]
        if p['escala'] not in escalas:
            rel['Escala da Solides nao existe no Orange'].append('%s: %s' % (quem, p['escala']))
            continue
        escala_id, tipo = escalas[p['escala']]
        m = no_pdf(p['nome'])
        if m is None and tipo != 'NAO_REGISTRA':
            rel['Fora do relatorio Escala de Trabalho de dezembro'].append('%s: %s' % (quem, p['escala']))
        if m is not None and m['sem_escala']:
            rel['No relatorio de dezembro aparece "Sem Escala"'].append('%s: %s' % (quem, p['escala']))
        if m is not None and m['horas'] and jornada_ref.get(p['escala']) and m['horas'] != jornada_ref[p['escala']]:
            rel['Horario de dezembro diferente do da escala (a pessoa pode ter horario proprio)'].append(
                '%s: %s, dezembro %s' % (quem, p['escala'], ' '.join(m['horas'])))

        ref = None
        if tipo == 'CICLO':
            dias_p = sorted(d for d, c in (m['dias'].items() if m else []) if c == 'P')
            ref, aviso = fase_por_dias(dias_p)
            origem_fase = 'dezembro'
            if ref is None:
                if espelho is None:
                    arq = a.espelho or sorted(glob.glob(os.path.join(pasta, '16-espelhos', '16-espelho-*_a_*.pdf')))[-1]
                    print('lendo o espelho %s para as fases que faltam...' % os.path.basename(arq), file=sys.stderr)
                    espelho = ler_espelho_previstos(arq)
                ref, aviso = fase_por_dias(espelho.get(p['cpf'], []))
                origem_fase = 'espelho'
                if ref is not None:
                    rel['12x36 com a fase tirada do espelho (sem plantao em dezembro)'].append(quem)
            if ref is None:
                rel['12x36 sem fase (fica sem escala ate o RH informar um dia de plantao)'].append('%s: %s' % (quem, p['escala']))
                continue
            if aviso:
                rel['12x36 com plantao fora do dia-sim-dia-nao em %s (fase pela maioria)' % origem_fase].append(
                    '%s: %s, %s' % (quem, p['escala'], aviso))
        if emp in ja_tem:
            rel['Ja tinha escala no Orange (nao mexido)'].append(quem)
            continue
        inicio = p['inicio'] or datetime.date(2026, 12, 1)
        if ref is not None and ref < inicio:
            pass  # a fase vale para tras tambem: o ciclo e' o mesmo
        inserir.append((emp, escala_id, inicio, ref, quem, p['escala']))

    # quem esta ativo no Orange e nao veio da Solides
    cpfs_solides = {p['cpf'] for p in ativos}
    for cpf, emps in orange.items():
        for e, desligado in emps:
            if not desligado and cpf not in cpfs_solides and e not in ja_tem:
                rel['Ativo no Orange sem ninguem com esse CPF na Solides'].append('emp_number %d' % e)
    sem_cpf = mysql("SELECT emp_number FROM hs_hr_employee WHERE termination_id IS NULL AND purged_at IS NULL "
                    "AND (emp_ssn_num IS NULL OR emp_ssn_num = '')")
    for (e,) in sem_cpf:
        rel['Ativo no Orange sem CPF'].append('emp_number %s' % e)

    por_escala = collections.Counter(i[5] for i in inserir)

    # relatorio
    caminho_rel = os.path.join(pasta, 'carga-escalas-relatorio.txt')
    with open(caminho_rel, 'w', encoding='utf-8') as f:
        f.write('Carga de escalas Solides -> Orange em %s (%s)\n\n' % (
            datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'APLICADA' if a.aplicar else 'simulacao'))
        f.write('Ativos na Solides: %d\nA gravar: %d\n\n' % (len(ativos), len(inserir)))
        for k, v in rel.items():
            f.write('== %s: %d\n' % (k, len(v)))
            for x in v:
                f.write('   %s\n' % x)
            f.write('\n')
        f.write('== Gravados por escala\n')
        for k, v in por_escala.most_common():
            f.write('   %3d  %s\n' % (v, k))
    print('Ativos na Solides: %d' % len(ativos))
    print('A gravar: %d' % len(inserir))
    for k, v in rel.items():
        print('  %s: %d' % (k, len(v)))
    print('Relatorio com nomes: %s' % caminho_rel)

    if not a.aplicar:
        print('Simulacao: nada gravado. Rode com --aplicar para gravar.')
        return
    if not inserir:
        return
    sql = ['START TRANSACTION;']
    for emp, escala_id, inicio, ref, _, _ in inserir:
        sql.append(
            'INSERT INTO ohrm_br_escala_pessoa (emp_number, escala_id, inicio, data_referencia, origem, observacao) '
            'SELECT %d, %d, %s, %s, \'SOLIDES\', %s FROM DUAL '
            'WHERE NOT EXISTS (SELECT 1 FROM ohrm_br_escala_pessoa WHERE emp_number = %d);'
            % (emp, escala_id, q(inicio.isoformat()), q(ref.isoformat() if ref else None), q(ORIGEM_OBS), emp))
        sql.append(
            "INSERT INTO ohrm_br_escala_auditoria (alvo, alvo_id, acao, depois) VALUES ('PESSOA', %d, 'CARGA_SOLIDES', "
            "JSON_OBJECT('escalaId', %d, 'inicio', %s, 'dataReferencia', %s));"
            % (emp, escala_id, q(inicio.isoformat()), q(ref.isoformat() if ref else None)))
    sql.append('COMMIT;')
    mysql('\n'.join(sql), consulta=False)
    total = mysql("SELECT COUNT(*) FROM ohrm_br_escala_pessoa WHERE origem = 'SOLIDES'")[0][0]
    print('Gravado. Vigencias vindas da Solides no Orange: %s' % total)


if __name__ == '__main__':
    main()
