<?php
/**
 * Folha de ponto por link (sem login) — destino dos e-mails do envio automático.
 * Mostra o período gravado no envio, de todos os funcionários da empresa,
 * SEM CPF e SEM PIS. Link inválido, vencido ou cancelado → página genérica.
 */
require_once __DIR__ . '/includes/folha_envio.php';
require_once __DIR__ . '/includes/icons.php';

header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$envio = null; $funcs = [];
try {
    $token = $_GET['t'] ?? '';
    $envio = is_string($token) ? folha_envio_por_token($token) : null;
    if ($envio) {
        $funcs = folha_dados((int)$envio['empresa_id'], $envio['inicio'], $envio['fim']);
        folha_registrar_acesso((int)$envio['id']);
    }
} catch (Throwable $e) {
    error_log('DOT-ON folha.php: ' . $e->getMessage());
    $envio = null;
}

if (!$envio) {
    http_response_code(404);
    ?><!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Link indisponível · DOT-ON</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>.login-box .ic-big{width:44px;height:44px;border-radius:var(--r-md);display:grid;place-items:center;background:var(--warn-soft);color:var(--warn);margin-bottom:16px}
.login-box p{color:var(--muted);font-size:14.5px}</style></head><body class="login-page">
<main class="login-box">
    <div class="logo-big"><?= icon_logo(28) ?><span>DOT-ON</span></div>
    <div class="ic-big"><?= icon('alert', 22) ?></div>
    <h2>Este link não está mais disponível</h2>
    <p>Ele pode ter vencido, sido cancelado ou estar incompleto. Peça à empresa um novo envio da folha de ponto.</p>
</main>
</body></html><?php
    exit;
}

$emp      = $envio['empresa'];
$periodo  = folha_fmt_data($envio['inicio']) . ' a ' . folha_fmt_data($envio['fim']);
$dias_sem = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
$tot = ['dias' => 0, 'trab' => 0, 'extra' => 0, 'faltas' => 0];
foreach ($funcs as $f) {
    $tot['dias'] += $f['dias_trabalhados']; $tot['trab'] += $f['min_trabalhados'];
    $tot['extra'] += $f['min_extras'];      $tot['faltas'] += $f['faltas'];
}
?>
<!DOCTYPE html><html lang="pt-BR"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<title>Folha de ponto · <?= $h(folha_nome_empresa($emp)) ?> · <?= $h($periodo) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
/* Documento: sempre no tema claro (é para conferir e imprimir). */
body{background:var(--bg);padding:20px 16px 40px}
.doc{max-width:1040px;margin:0 auto}
.barra{display:flex;gap:12px 16px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-bottom:20px;padding:12px 14px 12px 16px;background:var(--card);border:1px solid var(--border);border-radius:var(--r-lg);box-shadow:var(--shadow);font-size:14px;color:var(--muted)}
.barra .marca{display:flex;align-items:center;gap:8px;font-weight:800;color:var(--heading);letter-spacing:-.02em;font-size:16px}
.barra .aviso{display:flex;align-items:center;gap:8px;flex:1;min-width:240px}
.barra .aviso strong{color:var(--text)}
.barra .btn{min-height:44px}
.pagina{background:var(--card);border:1px solid var(--border);border-radius:var(--r-lg);box-shadow:var(--shadow);padding:26px 28px;margin-bottom:20px}
.cabec{border-bottom:1px solid var(--border);padding-bottom:12px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap}
.cabec h1{font-size:22px;font-weight:800;letter-spacing:-.025em;line-height:1.2}
.cabec .meta{font-family:var(--font-mono);font-size:13px;color:var(--muted);font-variant-numeric:tabular-nums}
.info{display:grid;grid-template-columns:1fr 1fr;gap:6px 24px;margin-bottom:18px;font-size:14px}
.info b{color:var(--muted);font-weight:600}
.rol{overflow-x:auto;margin:0 -28px;padding:0 28px}
table{width:100%;border-collapse:collapse;font-size:13.5px;font-variant-numeric:tabular-nums}
th,td{border-bottom:1px solid var(--border);padding:8px 10px;text-align:center;white-space:nowrap}
th{color:var(--muted);font-weight:600;font-size:12.5px;border-bottom:1px solid var(--border)}
td{font-family:var(--font-mono);font-size:13px}
td.esq,th.esq{text-align:left;font-family:var(--font-sans);font-size:13.5px;white-space:normal}
td.sit{font-family:var(--font-sans);color:var(--muted)}
tfoot td{font-weight:600;border-top:1px solid var(--border);border-bottom:0;background:var(--subtle)}
.tot{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));margin-bottom:16px;border:1px solid var(--border);border-radius:var(--r-md);overflow:hidden}
.tot div{padding:10px 14px;font-size:12.5px;color:var(--muted);border-right:1px solid var(--border)}
.tot div:last-child{border-right:0}
.tot strong{display:block;font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:18px;font-weight:500;color:var(--heading);letter-spacing:-.02em}
.assinatura{margin-top:44px;display:flex;justify-content:space-around;gap:24px;font-size:13px;color:var(--muted)}
.assinatura div{text-align:center;width:40%}
.assinatura div p{border-top:1px solid var(--text);padding-top:6px}
.rodape{margin-top:8px;font-size:12px;color:var(--muted);text-align:center}
.neg,.tot strong.neg{color:var(--danger)}.pos,.tot strong.pos{color:var(--success)}
@media (max-width:640px){
    .pagina{padding:18px 16px}
    .rol{margin:0 -16px;padding:0 16px}
    .info{grid-template-columns:1fr}
    .assinatura div{width:48%}
}
@media print{
    a{color:inherit;text-decoration:none}
    .no-print{display:none !important}
    body{padding:0;background:#fff}
    .doc{max-width:none}
    .pagina{border:0;box-shadow:none;border-radius:0;padding:0;margin:0}
    .folha{page-break-before:always;break-before:page}
    .rol{overflow:visible;margin:0;padding:0}
    table{font-size:9pt} td{font-size:8.5pt} th{font-size:8.5pt}
    th,td{padding:4px 6px}
    tfoot td,.tot{-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
</style></head><body><div class="doc">

<div class="barra no-print">
    <span class="marca"><?= icon_logo(24) ?>DOT-ON</span>
    <span class="aviso"><?= icon('certificado', 16) ?><span>Link pessoal de <strong><?= $h($envio['email']) ?></strong>, válido até <span class="mono"><?= $h(folha_fmt_data($envio['expira_em'])) ?></span>. Não compartilhe.</span></span>
    <button type="button" class="btn btn-primary" onclick="window.print()"><?= icon('print', 17) ?>Imprimir ou salvar PDF</button>
</div>

<section class="pagina">
<div class="cabec">
    <h1>Folha de ponto: resumo do período</h1>
    <div class="meta"><?= $h($periodo) ?></div>
</div>
<div class="info">
    <div><b>Empresa:</b> <?= $h($emp['razao_social']) ?></div>
    <div><b>CNPJ:</b> <?= $h($emp['cnpj'] ?? '—') ?></div>
    <div><b>Funcionários:</b> <?= count($funcs) ?></div>
    <div><b>Emitido em:</b> <?= $h(date('d/m/Y H:i', strtotime(folha_agora()))) ?></div>
</div>

<div class="rol"><table>
    <thead><tr>
        <th class="esq">Funcionário</th><th>Matrícula</th><th class="esq">Função</th>
        <th>Dias trabalhados</th><th>Horas trabalhadas</th><th>Horas extras</th>
        <th>Faltas</th><th>Faltas abonadas</th><th>Saldo do período</th>
    </tr></thead>
    <tbody>
    <?php foreach ($funcs as $f): ?>
        <tr>
            <td class="esq"><a href="#f<?= (int)$f['id'] ?>"><?= $h($f['nome']) ?></a><?= !$f['ativo'] ? ' <small>(desligado)</small>' : '' ?></td>
            <td><?= $h($f['matricula'] ?: '—') ?></td>
            <td class="esq"><?= $h($f['funcao'] ?: '—') ?></td>
            <td><?= (int)$f['dias_trabalhados'] ?></td>
            <td><?= fmt_minutos($f['min_trabalhados']) ?></td>
            <td><?= fmt_minutos($f['min_extras']) ?></td>
            <td><?= (int)$f['faltas'] ?></td>
            <td><?= (int)$f['faltas_abonadas'] ?></td>
            <td class="<?= $f['saldo'] < 0 ? 'neg' : 'pos' ?>"><?= fmt_minutos($f['saldo']) ?></td>
        </tr>
    <?php endforeach; if (!$funcs): ?>
        <tr><td colspan="9" class="sit">Nenhum funcionário com registros neste período.</td></tr>
    <?php endif; ?>
    </tbody>
    <?php if ($funcs): ?>
    <tfoot><tr>
        <td class="esq" colspan="3">Total</td>
        <td><?= (int)$tot['dias'] ?></td><td><?= fmt_minutos($tot['trab']) ?></td><td><?= fmt_minutos($tot['extra']) ?></td>
        <td><?= (int)$tot['faltas'] ?></td><td></td><td></td>
    </tr></tfoot>
    <?php endif; ?>
</table></div>
</section>

<?php foreach ($funcs as $f): ?>
<section class="pagina folha" id="f<?= (int)$f['id'] ?>">
    <div class="cabec">
        <h1>Espelho de ponto eletrônico</h1>
        <div class="meta"><?= $h($periodo) ?></div>
    </div>
    <div class="info">
        <div><b>Empresa:</b> <?= $h($emp['razao_social']) ?></div>
        <div><b>CNPJ:</b> <?= $h($emp['cnpj'] ?? '—') ?></div>
        <div><b>Funcionário:</b> <?= $h($f['nome']) ?></div>
        <div><b>Matrícula:</b> <?= $h($f['matricula'] ?: '—') ?></div>
        <div><b>Função:</b> <?= $h($f['funcao'] ?: '—') ?></div>
        <div><b>Escala:</b> <?= $h($f['escala'] ?: '—') ?></div>
    </div>
    <div class="tot">
        <div><strong><?= (int)$f['dias_trabalhados'] ?></strong>Dias trabalhados</div>
        <div><strong><?= fmt_minutos($f['min_trabalhados']) ?></strong>Horas trabalhadas</div>
        <div><strong><?= fmt_minutos($f['min_extras']) ?></strong>Horas extras</div>
        <div><strong><?= (int)$f['faltas'] ?></strong>Faltas</div>
        <div><strong class="<?= $f['saldo'] < 0 ? 'neg' : 'pos' ?>"><?= fmt_minutos($f['saldo']) ?></strong>Saldo do período</div>
    </div>
    <div class="rol"><table>
        <thead><tr>
            <th>Data</th><th>Dia</th><th>Entrada</th><th>Saída Int.</th><th>Retorno</th><th>Saída</th>
            <th>Trab.</th><th>Extra</th><th>Saldo</th>
        </tr></thead>
        <tbody>
        <?php foreach ($f['linhas'] as $data_ref => $ln):
            $s  = $ln['sessao'] ?? null;
            $sd = $ln['ap'] ?? null;
            $dia = $dias_sem[(int)date('w', strtotime($data_ref))];
            if ($s):
                $bt = $f['batidas'][$data_ref] ?? [];
                $hora = function (string $tipo) use ($bt) {
                    foreach ($bt as $x) if ($x['tipo'] === $tipo) return date('H:i', strtotime($x['momento']));
                    return '—';
                };
        ?>
            <tr>
                <td><?= $h(folha_fmt_data($data_ref)) ?></td><td><?= $dia ?></td>
                <td><?= $hora('entrada') ?></td><td><?= $hora('saida_intervalo') ?></td>
                <td><?= $hora('retorno_intervalo') ?></td><td><?= $hora('saida') ?></td>
                <td><?= fmt_minutos((int)$s['minutos_trabalhados']) ?></td>
                <td><?= fmt_minutos((int)$s['minutos_extras']) ?></td>
                <td class="<?= $sd && $sd['saldo'] < 0 ? 'neg' : 'pos' ?>"><?= $sd ? fmt_minutos((int)$sd['saldo']) : '—' ?></td>
            </tr>
        <?php elseif ($sd): // falta, falta abonada ou feriado ?>
            <tr>
                <td><?= $h(folha_fmt_data($data_ref)) ?></td><td><?= $dia ?></td>
                <td colspan="4" class="sit"><?= $h($sd['situacao']) ?></td>
                <td><?= fmt_minutos((int)$sd['minutos_trabalhados']) ?></td>
                <td>—</td>
                <td class="<?= $sd['saldo'] < 0 ? 'neg' : 'pos' ?>"><?= fmt_minutos((int)$sd['saldo']) ?></td>
            </tr>
        <?php endif; endforeach; if (!$f['linhas']): ?>
            <tr><td colspan="9" class="sit">Sem registros no período.</td></tr>
        <?php endif; ?>
        </tbody>
    </table></div>
    <div class="assinatura">
        <div><p>Assinatura do Funcionário</p></div>
        <div><p>Assinatura da Empresa</p></div>
    </div>
</section>
<?php endforeach; ?>

<p class="rodape">Documento gerado eletronicamente em <span class="mono"><?= $h(date('d/m/Y H:i:s', strtotime(folha_agora()))) ?></span> · DOT-ON</p>
</div></body></html>
