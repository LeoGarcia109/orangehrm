<?php

/**
 * Parte PHP do confere_espelho.py: roda a apuracao do Orange (ApuracaoPeriodo)
 * sobre as batidas tiradas do espelho da Solides e compara dia a dia.
 * Sem banco: tudo chega no JSON.
 */

require '/app/src/vendor/autoload.php';
date_default_timezone_set('America/Bahia');

use OrangeHRM\Attendance\Service\Escala\ApuracaoPeriodo;
use OrangeHRM\Attendance\Service\Escala\Escala;
use OrangeHRM\Attendance\Service\Escala\Jornada;
use OrangeHRM\Attendance\Service\Escala\RegraPonto;

$in = json_decode(file_get_contents($argv[1]), true);
$regra = new RegraPonto($in['regra']);
$hm = fn (int $m) => ($m < 0 ? '-' : '') . sprintf('%02d:%02d', intdiv(abs($m), 60), abs($m) % 60);

foreach ($in['casos'] as $c) {
    $d = $in['escalas'][$c['escalaId']];
    $js = [];
    foreach ($d['jornadas'] as $dia => $h) {
        $js[(int)$dia] = Jornada::deHorarios($h);
    }
    $escala = new Escala((int)$c['escalaId'], $d['nome'], $d['tipo'], $d['categoria'], $js, $d['cicloTrabalho'], $d['cicloFolga'], $d['trabalhaFeriado']);
    $batidas = array_map(fn ($b) => ['in' => new DateTimeImmutable($b['in']), 'out' => new DateTimeImmutable($b['out'])], $c['batidas']);
    $r = (new ApuracaoPeriodo($regra))->apurar(
        new DateTimeImmutable($c['inicio']),
        new DateTimeImmutable($c['fim']),
        [['inicio' => '2000-01-01', 'escala' => $escala, 'referencia' => $c['referencia']]],
        $batidas,
        $c['feriados'],
        array_fill_keys($c['abonos'], true)
    );

    $iguais = 0;
    $difs = [];
    $somaSolides = 0;
    foreach ($r['dias'] as $dia) {
        $s = $c['solides'][$dia['data']] ?? ['saldo' => 0, 'prev' => 0, 'texto' => ''];
        $somaSolides += $s['saldo'];
        if ($s['saldo'] === $dia['saldoMin']) {
            $iguais++;
        } else {
            $difs[] = sprintf(
                '    %s  previsto Solides %s / Orange %s   saldo Solides %s / Orange %s   %s',
                $dia['data'],
                $hm($s['prev']),
                $hm($dia['previstaMin']),
                $hm($s['saldo']),
                $hm($dia['saldoMin']),
                $s['texto']
            );
        }
    }
    printf(
        "%s\n  fase no Orange: %s | dias iguais: %d de %d | saldo do periodo: Solides %s, Orange %s\n",
        $c['rotulo'],
        $c['referencia'] ?? '-',
        $iguais,
        count($r['dias']),
        $hm($somaSolides),
        $hm($r['totais']['saldoMin'])
    );
    foreach ($difs as $l) {
        echo $l, "\n";
    }
    echo "\n";
}
