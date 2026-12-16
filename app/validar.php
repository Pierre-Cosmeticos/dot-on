<?php
/**
 * DOT-ON · Validador Público de Batidas (REP-P)
 * ============================================
 * URL pública: /app/validar.php?nsr=XXX
 * Aceita QR Code de qualquer CRP. Mostra status de autenticidade.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/repp.php';
require_once __DIR__ . '/includes/icons.php';

$nsr = (int)($_GET['nsr'] ?? 0);
$qr_token = trim((string)($_GET['t'] ?? ''));

$resultado = null;
$falta_token = false;
if ($qr_token !== '') {
    // Identifica a batida pelo qr_token do CRP (único por batida).
    // O NSR é sequencial POR EMPRESA, logo não identifica o registro sozinho.
    $stmt = db()->prepare("SELECT b.*, u.nome_completo, u.matricula, u.cpf, u.pis,
        e.razao_social, e.cnpj, e.cei, e.modelo_rep, e.num_fabricacao,
        c.qr_token AS crp_qr, c.hash_documento AS crp_hash
        FROM dot_crp c
        JOIN dot_batidas b ON b.id=c.batida_id
        JOIN dot_usuarios u ON u.id=b.usuario_id
        JOIN dot_empresas e ON e.id=b.empresa_id
        WHERE c.qr_token = ? LIMIT 1");
    $stmt->execute([$qr_token]);
    $b = $stmt->fetch();
    if ($b) {
        // Recalcula hash
        $recalc = repp_hash_batida([
            'nsr' => $b['nsr'], 'empresa_id' => $b['empresa_id'], 'usuario_id' => $b['usuario_id'],
            'cpf_snapshot' => $b['cpf_snapshot'], 'pis_snapshot' => $b['pis_snapshot'],
            'tipo' => $b['tipo'], 'momento' => $b['momento'],
        ], $b['hash_anterior']);
        $integro = ($recalc === $b['hash_registro']);

        // O token bateu (lookup por qr_token); confirma também que o NSR informado, se houver, corresponde
        $qr_valido = ($nsr === 0 || (int)$b['nsr'] === $nsr);

        // Valida cadeia desde esta batida até a anterior
        $cadeia = repp_validar_cadeia((int)$b['empresa_id'], max(1, $b['nsr']-1), $b['nsr']);

        $resultado = [
            'batida' => $b,
            'integro' => $integro,
            'qr_valido' => $qr_valido,
            'cadeia_ok' => $cadeia['ok'],
            'hash_recalc' => $recalc,
        ];
    }
} elseif ($nsr > 0) {
    // NSR digitado manualmente, sem token: não é possível identificar o registro com segurança.
    $falta_token = true;
}

$tipos = [
    'entrada' => 'Entrada',
    'saida_intervalo' => 'Saída para intervalo',
    'retorno_intervalo' => 'Volta do intervalo',
    'saida' => 'Saída',
    'extra_inicio' => 'Início de hora extra',
    'extra_fim' => 'Fim de hora extra',
];
// Página pública: CPF e PIS aparecem parcialmente (o CRP do funcionário traz o número completo).
$mascarar = function ($v): string {
    $d = preg_replace('/\D/', '', (string)$v);
    if ($d === '') return '—';
    if (strlen($d) === 11) return '***.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-**';
    return str_repeat('•', max(0, strlen($d) - 4)) . substr($d, -4);
};
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<meta name="robots" content="noindex">
<title>Validar comprovante de ponto · DOT-ON</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="assets/css/style.css">
<style>
body{background:var(--bg);min-height:100vh;
    padding:max(20px,env(safe-area-inset-top)) 16px max(28px,env(safe-area-inset-bottom))}
.wrap{max-width:560px;margin:0 auto}
.topo{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:4px 2px 18px}
.topo .marca{display:flex;align-items:center;gap:10px;font-weight:600;font-size:19px;letter-spacing:-.02em;color:var(--heading)}
.topo .marca:hover{text-decoration:none}
.topo small{font-size:13px;color:var(--muted)}
.folha{background:var(--card);border:1px solid var(--border);border-radius:var(--r-xl);box-shadow:var(--shadow);overflow:hidden}
.folha-sec{padding:22px 24px}
.folha-sec + .folha-sec{border-top:1px solid var(--border)}
h1{font-size:22px;font-weight:600;letter-spacing:-.025em;line-height:1.2}
.lead{color:var(--muted);font-size:14.5px;margin-top:6px}

/* situação */
.selo-linha{display:flex;align-items:flex-start;gap:14px}
.selo{width:40px;height:40px;flex-shrink:0;border-radius:50%;display:grid;place-items:center;color:var(--success);background:var(--success-soft)}
.selo.falha{color:var(--danger);background:var(--danger-soft)}
.veredito{font-size:13px;font-weight:600;margin-top:8px;display:inline-flex;align-items:center;gap:6px}
.veredito.ok{color:var(--success)} .veredito.falha{color:var(--danger)}

/* momento */
.momento{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;flex-wrap:wrap}
.momento .hora{font-variant-numeric:tabular-nums;font-size:36px;font-weight:600;letter-spacing:-.02em;line-height:1;color:var(--heading)}
.momento .data{font-family:var(--font-mono);font-size:14px;color:var(--muted);margin-top:8px}
.nsr{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13px;color:var(--muted);text-align:right}
.nsr b{display:block;font-size:16px;font-weight:600;color:var(--heading)}

/* dados */
dl.dados{display:grid;grid-template-columns:auto 1fr;gap:0}
dl.dados dt,dl.dados dd{padding:9px 0;border-bottom:1px solid var(--border);font-size:14px}
dl.dados dt{color:var(--muted);padding-right:16px;white-space:nowrap}
dl.dados dd{text-align:right;color:var(--text);font-weight:500;overflow-wrap:anywhere}
dl.dados dt:last-of-type,dl.dados dd:last-of-type{border-bottom:0}
dl.dados .mono{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13.5px}
.sec-tit{font-size:12.5px;font-weight:600;color:var(--muted);margin-bottom:6px}

/* verificações */
.checks{list-style:none;display:grid;gap:8px}
.checks li{display:flex;align-items:center;gap:10px;font-size:14px}
.checks .ic-wrap{width:26px;height:26px;border-radius:50%;display:grid;place-items:center;flex-shrink:0}
.checks .ok .ic-wrap{background:var(--success-soft);color:var(--success)}
.checks .falha .ic-wrap{background:var(--danger-soft);color:var(--danger)}
.checks .falha{color:var(--danger)}

details{font-size:13.5px}
summary{cursor:pointer;font-weight:600;color:var(--primary);min-height:44px;display:flex;align-items:center}
.hash{font-family:var(--font-mono);font-size:12px;background:var(--code-bg);padding:10px 12px;border-radius:var(--r-md);word-break:break-all;margin:4px 0 12px;color:var(--text)}
.hash-lbl{color:var(--muted);font-size:12.5px}

/* busca */
.busca{display:flex;gap:8px;margin-top:16px}
.busca input{flex:1;min-width:0;min-height:46px;font-size:16px;font-family:var(--font-mono)}
.busca .btn{min-height:46px}
.estado{display:flex;gap:14px;align-items:flex-start}
.estado .ic-big{width:44px;height:44px;border-radius:var(--r-md);display:grid;place-items:center;flex-shrink:0}
.estado.warn .ic-big{background:var(--warn-soft);color:var(--warn)}
.estado.erro .ic-big{background:var(--danger-soft);color:var(--danger)}
.estado.info .ic-big{background:var(--primary-soft);color:var(--primary)}
.estado h2{font-size:17px;font-weight:600;letter-spacing:-.01em}
.estado p{color:var(--muted);font-size:14px;margin-top:4px}
.acoes{display:flex;gap:8px;flex-wrap:wrap}
.rodape{text-align:center;color:var(--muted);font-size:12.5px;margin-top:18px;line-height:1.6}
@media (max-width:480px){
    .folha-sec{padding:18px}
    .momento .hora{font-size:34px}
    dl.dados dt{padding-right:12px}
}
@media print{
    body{background:#fff;background-image:none;padding:0}
    .no-print{display:none!important}
    .folha{box-shadow:none}
    details{display:block}
}
</style>
</head>
<body>
<div class="wrap">
    <header class="topo">
        <a class="marca" href="index.php"><?= icon_logo(28) ?><span>DOT-ON</span></a>
        <small>Validador de comprovante</small>
    </header>

    <main class="folha">
    <?php if ($resultado): $r = $resultado; $b = $r['batida'];
        $status_geral = $r['integro'] && $r['cadeia_ok'] && $r['qr_valido'] !== false;
        $ts = strtotime($b['momento']); ?>
        <section class="folha-sec">
            <div class="selo-linha">
                <div class="selo <?= $status_geral ? '' : 'falha' ?>" aria-hidden="true">
                    <?= icon($status_geral ? 'check' : 'alert', 20) ?>
                </div>
                <div>
                    <h1><?= $status_geral ? 'Registro de ponto autêntico' : 'Registro com divergências' ?></h1>
                    <p class="lead"><?= $status_geral
                        ? 'Este comprovante confere com o registro gravado e com a cadeia de registros da empresa.'
                        : 'O registro não confere com o que foi gravado. Ele pode ter sido alterado depois da batida.' ?></p>
                </div>
            </div>
        </section>

        <section class="folha-sec">
            <div class="momento">
                <div>
                    <span class="tag tag-<?= $h($b['tipo']) ?>"><?= $h($tipos[$b['tipo']] ?? $b['tipo']) ?></span>
                    <div class="hora" style="margin-top:12px"><time datetime="<?= date('c', $ts) ?>"><?= date('H:i:s', $ts) ?></time></div>
                    <div class="data"><?= date('d/m/Y', $ts) ?></div>
                </div>
                <div class="nsr">NSR<b><?= str_pad($b['nsr'], 9, '0', STR_PAD_LEFT) ?></b></div>
            </div>
        </section>

        <section class="folha-sec">
            <div class="sec-tit">Funcionário</div>
            <dl class="dados">
                <dt>Nome</dt><dd><?= $h($b['nome_completo']) ?></dd>
                <dt>Matrícula</dt><dd class="mono"><?= $h($b['matricula'] ?: '—') ?></dd>
                <dt>CPF</dt><dd class="mono"><?= $h($mascarar($b['cpf'])) ?></dd>
                <dt>PIS</dt><dd class="mono"><?= $h($mascarar($b['pis'])) ?></dd>
            </dl>
            <div class="sec-tit" style="margin-top:16px">Empregador</div>
            <dl class="dados">
                <dt>Razão social</dt><dd><?= $h($b['razao_social']) ?></dd>
                <dt>CNPJ</dt><dd class="mono"><?= $h($b['cnpj']) ?></dd>
                <dt>REP</dt><dd><?= $h($b['modelo_rep']) ?><?php if (trim((string)($b['num_fabricacao'] ?? '')) !== ''): ?> · <span class="mono"><?= $h($b['num_fabricacao']) ?></span><?php endif; ?></dd>
            </dl>
        </section>

        <section class="folha-sec">
            <div class="sec-tit">Verificações</div>
            <ul class="checks">
                <li class="<?= $r['integro'] ? 'ok' : 'falha' ?>"><span class="ic-wrap"><?= icon($r['integro'] ? 'check' : 'x', 15) ?></span>Assinatura do registro (hash) <?= $r['integro'] ? 'confere' : 'não confere' ?></li>
                <li class="<?= $r['cadeia_ok'] ? 'ok' : 'falha' ?>"><span class="ic-wrap"><?= icon($r['cadeia_ok'] ? 'check' : 'x', 15) ?></span>Encadeamento com o registro anterior <?= $r['cadeia_ok'] ? 'íntegro' : 'quebrado' ?></li>
                <li class="<?= $r['qr_valido'] ? 'ok' : 'falha' ?>"><span class="ic-wrap"><?= icon($r['qr_valido'] ? 'check' : 'x', 15) ?></span>Código do comprovante <?= $r['qr_valido'] ? 'corresponde ao NSR' : 'não corresponde ao NSR' ?></li>
            </ul>
            <?php if (!$status_geral): ?>
            <div class="alert alert-warn" role="alert" style="margin-top:16px"><?= icon('alert', 18) ?><span>O hash gravado e o recalculado não batem. Isso pode indicar tentativa de adulteração e deve ser investigado em caso de fiscalização.</span></div>
            <?php endif; ?>
            <details style="margin-top:10px">
                <summary>Detalhes técnicos</summary>
                <div class="hash-lbl">Algoritmo</div>
                <div class="hash"><?= $h($b['hash_alg'] ?? 'SHA-256') ?></div>
                <div class="hash-lbl">Hash do registro</div>
                <div class="hash"><?= $h($b['hash_registro']) ?></div>
                <?php if ($b['hash_anterior']): ?>
                <div class="hash-lbl">Hash do registro anterior (cadeia)</div>
                <div class="hash"><?= $h($b['hash_anterior']) ?></div>
                <?php endif; ?>
            </details>
        </section>

        <section class="folha-sec no-print">
            <div class="acoes">
                <button type="button" class="btn btn-secondary" onclick="window.print()"><?= icon('print', 17) ?>Imprimir ou salvar PDF</button>
                <a class="btn btn-ghost" href="validar.php"><?= icon('search', 17) ?>Validar outro</a>
            </div>
        </section>

    <?php else: ?>
        <section class="folha-sec">
        <?php if (!empty($falta_token)): ?>
            <div class="estado warn" role="alert">
                <span class="ic-big"><?= icon('certificado', 22) ?></span>
                <div>
                    <h2>Use o QR Code do comprovante</h2>
                    <p>O NSR sozinho não identifica o comprovante, porque cada empresa tem a sua sequência. Aponte a câmera do celular para o QR Code impresso no comprovante: o link já traz o código de verificação.</p>
                </div>
            </div>
        <?php elseif ($qr_token !== ''): ?>
            <div class="estado erro" role="alert">
                <span class="ic-big"><?= icon('x', 22) ?></span>
                <div>
                    <h2>Comprovante não encontrado</h2>
                    <p>O código deste link não corresponde a nenhum registro. Confira se o link foi copiado inteiro ou escaneie o QR Code de novo.</p>
                </div>
            </div>
        <?php else: ?>
            <h1>Confira um comprovante de ponto</h1>
            <p class="lead">Aponte a câmera do celular para o QR Code do Comprovante de Registro de Ponto (CRP). O link abre esta página e mostra se o registro é autêntico.</p>
        <?php endif; ?>
        </section>
        <section class="folha-sec">
            <form method="get">
                <label for="nsr" style="font-size:13px;font-weight:600">Tem só o número? Digite o NSR do comprovante</label>
                <div class="busca">
                    <input type="number" id="nsr" name="nsr" inputmode="numeric" min="1" placeholder="Ex.: 12345" value="<?= $nsr > 0 ? $nsr : '' ?>" required>
                    <button class="btn btn-primary" type="submit"><?= icon('search', 17) ?>Validar</button>
                </div>
            </form>
        </section>
    <?php endif; ?>
    </main>

    <p class="rodape">Registro eletrônico de ponto conforme Portaria MTP 671/2021.<br><a href="index.php">Conheça o DOT-ON</a></p>
</div>
</body>
</html>
