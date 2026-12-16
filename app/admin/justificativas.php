<?php
$titulo = 'Justificativas e correções'; $pagina = 'justificativas';
$subtitulo = 'Aprove ou rejeite ausências justificadas e pedidos de correção de batida.';
require_once __DIR__ . '/../includes/icons.php';
$acoes_topo = '<a href="horas_extras.php" class="btn btn-secondary">' . icon('extras', 16) . 'Pedidos de hora extra' . icon('arrow-right', 15) . '</a>';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/justificativas.php';

$pode_decidir = in_array($user['perfil'], ['admin','gestor','rh'], true);
$msg = ''; $msg_tipo = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pode_decidir) {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $acao = $_POST['acao'] ?? '';
    $obs = trim($_POST['motivo'] ?? '');
    if ($acao === 'aprovar') {
        $r = jus_aprovar($id, (int)$user['empresa_id'], (int)$user['id'], $obs);
    } elseif ($acao === 'rejeitar') {
        $r = jus_rejeitar($id, (int)$user['empresa_id'], (int)$user['id'], $obs);
    } else {
        $r = ['ok'=>false, 'msg'=>'Ação inválida.'];
    }
    $msg = $r['msg']; $msg_tipo = $r['ok'] ? 'ok' : 'error';
}

$emp_id = (int)$user['empresa_id'];
$cat = $_GET['cat'] ?? 'todas';                 // todas | justificativa | correcao
$status = $_GET['status'] ?? 'pendente';        // pendente | aprovada | rejeitada | todos
if (!in_array($cat, ['todas','justificativa','correcao'], true)) $cat = 'todas';
if (!in_array($status, ['pendente','aprovada','rejeitada','todos'], true)) $status = 'pendente';

// Isolamento: quem não pode decidir só enxerga as próprias solicitações
$somente = $pode_decidir ? null : (int)$user['id'];
$lista = jus_listar_empresa($emp_id, $cat, $status, 300, $somente);
$pend_total = $pode_decidir ? jus_contar_pendentes($emp_id) : 0;

// Conta horas extras pendentes (para o atalho de aprovação conjunta)
$he_pend = 0;
try {
    $st = db()->prepare("SELECT COUNT(*) FROM dot_horas_extras he JOIN dot_usuarios u ON u.id=he.usuario_id
                         WHERE u.empresa_id=? AND he.status='pendente' AND he.minutos_solicitados>0");
    $st->execute([$emp_id]); $he_pend = (int)$st->fetchColumn();
} catch (Throwable $e) {}

// ---- só apresentação ----
$st_rotulo = ['pendente' => 'Pendente', 'aprovada' => 'Aprovada', 'rejeitada' => 'Rejeitada'];
$st_icone  = ['pendente' => 'clock', 'aprovada' => 'check', 'rejeitada' => 'x'];
$st_plural = ['pendente' => 'pendente', 'aprovada' => 'aprovada', 'rejeitada' => 'rejeitada', 'todos' => ''];
$cat_plural = ['todas' => '', 'justificativa' => 'de justificativa', 'correcao' => 'de correção'];
?>
<style>
.sol-toolbar{display:flex;flex-wrap:wrap;gap:12px 20px;align-items:flex-end;margin-bottom:16px}
.seg-group{display:flex;flex-direction:column;gap:5px;max-width:100%}
.seg-lbl{font-size:12.5px;font-weight:600;color:var(--muted)}
.seg{display:inline-flex;gap:2px;padding:3px;background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md);max-width:100%;overflow-x:auto;scrollbar-width:none}
.seg a{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;min-height:34px;border-radius:7px;color:var(--muted);font-size:13.5px;font-weight:600;white-space:nowrap;transition:background-color .12s,color .12s}
.seg a:hover{color:var(--heading);background:var(--hover);text-decoration:none}
.seg a[aria-current]{background:var(--card);color:var(--heading);box-shadow:0 0 0 1px var(--border),var(--shadow)}
.seg .n{font-family:var(--font-mono);font-size:11.5px;font-weight:600;line-height:1.5;padding:0 7px;border-radius:var(--r-pill);background:var(--stamp);color:var(--card)}

.sol-lista{padding:0;overflow:hidden}
.sol{padding:18px 22px;border-bottom:1px solid var(--border)}
.sol:last-child{border-bottom:none}
.sol.aprovada{background:color-mix(in srgb,var(--success-soft) 40%,var(--card))}
.sol.rejeitada{background:color-mix(in srgb,var(--danger-soft) 40%,var(--card))}
.sol-head{display:flex;justify-content:space-between;align-items:flex-start;gap:8px 16px;flex-wrap:wrap;margin-bottom:12px}
.sol-head .who strong{display:block;font-size:15.5px;color:var(--heading)}
.sol-head .who span{font-size:13px;color:var(--muted)}
.sol-head .tags{display:flex;gap:6px;flex-wrap:wrap}
.sol .tag{text-transform:none;display:inline-flex;align-items:center;gap:4px}
.tag.st-pendente{color:var(--stamp);background:var(--stamp-soft);border-color:transparent}
.tag.cat{color:var(--text);border-color:var(--border-strong)}
.sol-body{display:grid;grid-template-columns:max-content 1fr;gap:6px 16px;font-size:14px;margin:0}
.sol-body dt{color:var(--muted);font-weight:600;font-size:13px;padding-top:1px}
.sol-body dd{margin:0;color:var(--text);min-width:0;overflow-wrap:anywhere}
.sol-body .t{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13.5px}
.sol-corr{display:flex;align-items:center;gap:6px 8px;flex-wrap:wrap}
.sol-corr .hora{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:16px;font-weight:600;color:var(--heading)}
.sol-corr small{width:100%;color:var(--muted);font-size:12.5px}
.sol-anexo{display:inline-flex;align-items:center;gap:6px;font-weight:600}
.sol-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:16px;padding-top:14px;border-top:1px solid var(--border)}
.sol-actions input[type=text]{flex:1;min-width:220px}
.btn-rejeitar:hover{color:var(--danger);border-color:color-mix(in srgb,var(--danger) 45%,transparent);background:var(--danger-soft)}
@media(max-width:600px){
    .seg a{padding:6px 9px;font-size:13px}
    .sol{padding:16px}
    .sol-body{grid-template-columns:1fr;gap:2px}
    .sol-body dd{margin-bottom:8px}
    .sol-actions .btn{flex:1}
}
</style>

<?php if ($msg): ?><div class="alert alert-<?= $msg_tipo==='ok'?'ok':'erro' ?>" role="status"><?= icon($msg_tipo==='ok' ? 'check' : 'alert', 17) ?><span><?= htmlspecialchars($msg) ?></span></div><?php endif; ?>

<div class="sol-toolbar">
    <div class="seg-group">
        <span class="seg-lbl" id="lbl-cat">Categoria</span>
        <nav class="seg" aria-labelledby="lbl-cat">
            <a href="?cat=todas&status=<?= $status ?>"<?= $cat==='todas'?' aria-current="page"':'' ?>>Todas</a>
            <a href="?cat=justificativa&status=<?= $status ?>"<?= $cat==='justificativa'?' aria-current="page"':'' ?>><?= icon('justificativas', 15) ?>Justificativas</a>
            <a href="?cat=correcao&status=<?= $status ?>"<?= $cat==='correcao'?' aria-current="page"':'' ?>><?= icon('ajuste', 15) ?>Correções</a>
        </nav>
    </div>
    <div class="seg-group">
        <span class="seg-lbl" id="lbl-st">Situação</span>
        <nav class="seg" aria-labelledby="lbl-st">
            <a href="?cat=<?= $cat ?>&status=pendente"<?= $status==='pendente'?' aria-current="page"':'' ?>>Pendentes<?php if ($pend_total > 0): ?> <span class="n" title="<?= $pend_total ?> pendente(s) no total"><?= $pend_total ?></span><?php endif; ?></a>
            <a href="?cat=<?= $cat ?>&status=aprovada"<?= $status==='aprovada'?' aria-current="page"':'' ?>>Aprovadas</a>
            <a href="?cat=<?= $cat ?>&status=rejeitada"<?= $status==='rejeitada'?' aria-current="page"':'' ?>>Rejeitadas</a>
            <a href="?cat=<?= $cat ?>&status=todos"<?= $status==='todos'?' aria-current="page"':'' ?>>Todas</a>
        </nav>
    </div>
</div>

<div class="panel sol-lista">
<?php foreach ($lista as $j):
    $is_corr = $j['categoria'] === 'correcao';
    $tipo_label = jus_label_tipo($is_corr ? ($j['batida_tipo'] ?: 'esquecimento') : $j['tipo']);
    $stt = $j['status'];
?>
    <article class="sol <?= htmlspecialchars($stt) ?>">
        <header class="sol-head">
            <div class="who">
                <strong><?= htmlspecialchars($j['nome_completo']) ?></strong>
                <span>Matrícula <?= htmlspecialchars((string)$j['matricula']) ?> · enviado em <time class="mono"><?= date('d/m/Y H:i', strtotime($j['solicitado_em'])) ?></time></span>
            </div>
            <div class="tags">
                <span class="tag cat"><?= icon($is_corr ? 'ajuste' : 'justificativas', 13) ?><?= $is_corr ? 'Correção de batida' : 'Justificativa' ?></span>
                <span class="tag <?= $stt === 'pendente' ? 'st-pendente' : 'tag-' . htmlspecialchars($stt) ?>"><?= icon($st_icone[$stt] ?? 'info', 13) ?><?= $st_rotulo[$stt] ?? htmlspecialchars(ucfirst($stt)) ?></span>
            </div>
        </header>
        <dl class="sol-body">
            <dt>Dia</dt>
            <dd><time class="t"><?= date('d/m/Y', strtotime($j['data_ref'])) ?></time></dd>
            <?php if ($is_corr): ?>
                <dt>Pedido</dt>
                <dd class="sol-corr">
                    Inserir
                    <?php if ($j['batida_tipo']): ?><span class="tag tag-<?= htmlspecialchars($j['batida_tipo']) ?>"><?= htmlspecialchars($tipo_label) ?></span><?php else: ?><strong><?= htmlspecialchars($tipo_label) ?></strong><?php endif; ?>
                    às <time class="hora"><?= $j['horario_correto'] ? substr($j['horario_correto'],0,5) : '--:--' ?></time>
                    <?php if ($j['batida_id']): ?><small>Batida registrada (id <?= (int)$j['batida_id'] ?>).</small><?php endif; ?>
                </dd>
            <?php else: ?>
                <dt>Tipo</dt>
                <dd><?= htmlspecialchars($tipo_label) ?></dd>
            <?php endif; ?>
            <dt>Motivo</dt>
            <dd><?= nl2br(htmlspecialchars($j['motivo'])) ?></dd>
            <?php if (!empty($j['anexo_arquivo'])): ?>
                <dt>Comprovação</dt>
                <dd><a class="sol-anexo" href="anexo.php?id=<?= (int)$j['id'] ?>" target="_blank" rel="noopener"><?= icon('justificativas', 15) ?><?= $j['anexo_nome_original'] ? htmlspecialchars($j['anexo_nome_original']) : 'Ver arquivo' ?></a></dd>
            <?php endif; ?>
            <?php if ($stt !== 'pendente'): ?>
                <dt>Decisão</dt>
                <dd><time class="t"><?= date('d/m/Y H:i', strtotime($j['decidido_em'])) ?></time><?php if ($j['motivo_decisao']): ?> · <em><?= htmlspecialchars($j['motivo_decisao']) ?></em><?php endif; ?></dd>
            <?php endif; ?>
        </dl>
        <?php if ($stt === 'pendente' && $pode_decidir): ?>
        <form method="post" class="sol-actions">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
            <input type="text" name="motivo" placeholder="Observação da decisão (opcional)" aria-label="Observação da decisão (opcional)">
            <button name="acao" value="aprovar" class="btn btn-primary"><?= icon('check', 16) ?>Aprovar<?= $is_corr ? ' e registrar batida' : '' ?></button>
            <button name="acao" value="rejeitar" class="btn btn-secondary btn-rejeitar"><?= icon('x', 16) ?>Rejeitar</button>
        </form>
        <?php endif; ?>
    </article>
<?php endforeach; if (!$lista): ?>
    <div class="empty-state">
        <?= icon($status === 'pendente' ? 'check' : 'inbox', 28) ?>
        <?php if ($status === 'pendente'): ?>
            <h3>Nada esperando aprovação</h3>
            <p>Quando um funcionário justificar uma ausência ou pedir a correção de uma batida, o pedido aparece aqui.</p>
        <?php else: ?>
            <h3>Nenhuma solicitação <?= trim($cat_plural[$cat] . ' ' . $st_plural[$status]) ?: 'encontrada' ?></h3>
            <p>Troque a categoria ou a situação acima para ver outros pedidos.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>

</main></body></html>
