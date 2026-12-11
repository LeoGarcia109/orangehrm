<?php
/**
 * Teste de integracao da 030 contra um banco DE TESTE (nunca o de producao):
 * uma copia descartavel do banco num container a parte. Lanca batidas
 * ficticias, hora extra paga, estorno e fechamento, e confere os numeros.
 *
 *   docker run --rm --network ohrm-teste-net -v $PWD:/app -v ~/orangehrm-repo/src/vendor:/app/src/vendor:ro \
 *     -e DB_HOST=ohrm-teste-030 -e DB_PASS=... orangehrm/orangehrm:latest \
 *     php /app/br-customizations/tests/integracao/banco_horas_030.php
 *
 * Recusa rodar se o banco tem a coluna-marca de producao? Nao ha marca: por isso
 * exige BR_TESTE_DESCARTAVEL=1 e um host diferente de orangehrm-db.
 */
require '/app/src/vendor/autoload.php';

use Doctrine\DBAL\DriverManager;
use OrangeHRM\Attendance\Service\Escala\BancoHorasRepositorio;
use OrangeHRM\Attendance\Service\Escala\BancoHorasService;
use OrangeHRM\Attendance\Service\Escala\EscalaRepositorio;

$host = getenv('DB_HOST') ?: '';
if ($host === '' || $host === 'orangehrm-db' || getenv('BR_TESTE_DESCARTAVEL') !== '1') {
    fwrite(STDERR, "So' roda contra um banco descartavel (DB_HOST != orangehrm-db e BR_TESTE_DESCARTAVEL=1)\n");
    exit(2);
}
$db = DriverManager::getConnection([
    'dbname' => 'orangehrm', 'user' => 'root', 'password' => getenv('DB_PASS'), 'host' => $host,
    'driver' => 'pdo_mysql', 'charset' => 'utf8mb4',
]);

$falhas = 0;
function confere(string $o, $esperado, $obtido): void
{
    global $falhas;
    $ok = $esperado === $obtido;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " $o" . ($ok ? '' : ' (esperado ' . var_export($esperado, true) . ', veio ' . var_export($obtido, true) . ')') . "\n";
}
function erro(callable $f): ?string
{
    try {
        $f();
        return null;
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
}
function batidas(Doctrine\DBAL\Connection $db, int $emp, string $de, string $ate, string $entra, string $sai, array $soDias = [1, 2, 3, 4, 5, 6]): void
{
    for ($d = new DateTimeImmutable($de); $d->format('Y-m-d') <= $ate; $d = $d->modify('+1 day')) {
        if (!in_array((int)$d->format('N'), $soDias, true)) {
            continue;
        }
        $nsr = (int)$db->fetchOne('SELECT COALESCE(MAX(nsr), 0) + 1 FROM ohrm_attendance_record');
        $db->insert('ohrm_attendance_record', [
            'nsr' => $nsr, 'employee_id' => $emp, 'state' => 'PUNCHED OUT', 'is_rectified' => 0,
            'punch_in_user_time' => $d->format('Y-m-d') . " $entra:00", 'punch_out_user_time' => $d->format('Y-m-d') . " $sai:00",
            'punch_in_utc_time' => $d->format('Y-m-d') . " $entra:00", 'punch_out_utc_time' => $d->format('Y-m-d') . " $sai:00",
            'punch_in_time_offset' => '-3', 'punch_out_time_offset' => '-3', 'punch_in_note' => 'TESTE 030',
        ]);
    }
}

$escalas = new EscalaRepositorio($db);
$movs = new BancoHorasRepositorio($db);
$A = 325; // horista 06:00-10:00 seg-sab
$B = 507; // horista 07:00-12:00 seg-sab
$hoje = new DateTimeImmutable('today');

// periodo anterior (20/10 a 19/11) e atual (20/11 a 19/12)
$regra = $escalas->regraVigente()->toArray();
$escalas->salvarRegra(['bhInicio' => '2026-10-20'] + $regra, null);
batidas($db, $A, '2026-10-20', '2026-12-10', '06:00', '11:00');   // +1h por dia de trabalho
batidas($db, $B, '2026-10-20', '2026-12-10', '07:00', '10:00');   // -2h por dia de trabalho

$s = new BancoHorasService($escalas, $movs, $hoje);
$saldos = array_column($s->saldos($hoje, null, null, true), null, 'empNumber');
confere('A e B aparecem (bateram ponto)', true, isset($saldos[$A], $saldos[$B]));
confere('A: modalidade horista (030)', 'HORISTA', $saldos[$A]['modalidade']);
echo '     A: antes ' . $saldos[$A]['saldoAnteriorMin'] . ', apurado ' . $saldos[$A]['apuradoMin'] . ', saldo ' . $saldos[$A]['saldoMin'] . "\n";
echo '     B: antes ' . $saldos[$B]['saldoAnteriorMin'] . ', apurado ' . $saldos[$B]['apuradoMin'] . ', saldo ' . $saldos[$B]['saldoMin'] . "\n";
confere('A: saldo = vinha + apurado (sem movimento)', $saldos[$A]['saldoAnteriorMin'] + $saldos[$A]['apuradoMin'], $saldos[$A]['saldoMin']);
confere('A: positivo', true, $saldos[$A]['saldoMin'] > 0);
confere('B: negativo', true, $saldos[$B]['negativoMin'] < 0);

// hora extra paga
confere('B sem credito nao recebe HE', true, str_contains((string)erro(fn () => $s->lancarHePaga($B, 60, $hoje, null, 1)), 'crédito'));
confere('A: nao paga mais que o credito', true, erro(fn () => $s->lancarHePaga($A, $saldos[$A]['creditoMin'] + 1, $hoje, null, 1)) !== null);
$he = $s->lancarHePaga($A, 120, $hoje, 'teste', 1);
$depois = array_column($s->saldos($hoje, null, $A, true), null, 'empNumber')[$A];
confere('A: HE de 2h sai do banco', $saldos[$A]['saldoMin'] - 120, $depois['saldoMin']);
confere('A: HE do periodo', 120, $depois['hePagaMin']);
$linha = $db->fetchAssociative('SELECT * FROM ohrm_br_banco_horas_movimento WHERE id = ?', [$he]);
confere('movimento HE: -120, periodo 20/11 a 19/12, quem lancou', ['-120', '2026-11-20', '2026-12-19', '1'], [(string)$linha['minutos'], $linha['periodo_inicio'], $linha['periodo_fim'], (string)$linha['criado_por']]);
confere('auditoria da HE', 1, (int)$db->fetchOne("SELECT COUNT(*) FROM ohrm_br_escala_auditoria WHERE alvo='PESSOA' AND alvo_id=? AND acao='BH_HE_PAGA'", [$A]));

// estorno
confere('estorno sem motivo recusado', 'Para estornar, escreva o motivo.', erro(fn () => $s->estornar($he, '  ', 1)));
$est = $s->estornar($he, 'lancado errado', 1);
confere('estorno em dobro recusado', 'Este movimento já foi estornado.', erro(fn () => $s->estornar($he, 'de novo', 1)));
confere('estorno de estorno recusado', true, erro(fn () => $s->estornar($est, 'x', 1)) !== null);
$depois = array_column($s->saldos($hoje, null, $A, true), null, 'empNumber')[$A];
confere('A: estorno devolve o saldo', $saldos[$A]['saldoMin'], $depois['saldoMin']);
confere('A: HE do periodo liquida 0', 0, $depois['hePagaMin']);
confere('o original continua la', 1, (int)$db->fetchOne('SELECT COUNT(*) FROM ohrm_br_banco_horas_movimento WHERE id = ?', [$he]));
$apagou = true;
try {
    $db->executeStatement('DELETE FROM ohrm_br_banco_horas_movimento WHERE id = ?', [$he]);
} catch (Throwable $e) {
    $apagou = false;
}
confere('gatilho impede apagar', false, $apagou);

// fechamento
confere('periodo atual nao fecha', true, str_contains((string)erro(fn () => $s->registrarFechamento($hoje, null, 1)), 'ainda não acabou'));
$p19 = new DateTimeImmutable('2026-11-19');
$fech = array_column($s->fechamento($p19, null), null, 'empNumber');
confere('fechamento 19/11: B com negativo', true, ($fech[$B]['negativoMin'] ?? 0) < 0);
confere('fechamento 19/11: A sem negativo', 0, $fech[$A]['negativoMin'] ?? 0);
$feitos = array_column($s->registrarFechamento($p19, null, 1), null, 'empNumber');
confere('fechamento lanca o desconto de B', -$fech[$B]['negativoMin'], $feitos[$B]['minutos'] ?? null);
confere('fechar de novo nao lanca nada', [], $s->registrarFechamento($p19, null, 1));
$fech2 = array_column($s->fechamento($p19, null), null, 'empNumber');
confere('depois do fechamento: B zerado, desconto registrado', [0, -$fech[$B]['negativoMin']], [$fech2[$B]['negativoMin'], $fech2[$B]['descontoMin']]);
$atual = array_column($s->saldos($hoje, null, $B, true), null, 'empNumber')[$B];
confere('B: periodo atual comeca do zero', 0, $atual['saldoAnteriorMin']);

// inicio do banco nao definido: fechamento recusado
$escalas->salvarRegra(['bhInicio' => null] + $escalas->regraVigente()->toArray(), null);
$s2 = new BancoHorasService($escalas, $movs, $hoje);
confere('sem inicio do banco o fechamento e recusado', true, str_contains((string)erro(fn () => $s2->registrarFechamento($p19, null, 1)), 'Defina'));
[$ini, $def] = $s2->inicioDoBanco();
confere('sem inicio: conta do inicio do periodo atual', ['2026-11-20', false], [$ini, $def]);

echo $falhas === 0 ? "\nTUDO CERTO\n" : "\n$falhas FALHA(S)\n";
exit($falhas === 0 ? 0 : 1);
