<?php
$titulo = 'Horas extras'; $pagina = 'extras';
$subtitulo = 'Pedidos de hora extra dos funcionários: aprove o total, parte dos minutos ou rejeite.';
require __DIR__ . '/_layout.php';

// Decidir (aprovar/rejeitar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($user['perfil'], ['admin','gestor','rh'])) {
    csrf_check();
    $id = (int)$_POST['id'];
    $acao = $_POST['acao'];
    $motivo = trim($_POST['motivo'] ?? '');
    $minutos_aprovados = (int)($_POST['minutos_aprovados'] ?? 0);
    // Garante que a solicitação pertence a um funcionário DESTA empresa (isolamento multi-tenant)
    $owns = "AND usuario_id IN (SELECT id FROM dot_usuarios WHERE empresa_id = ?)";
    if ($acao === 'aprovar') {
        db()->prepare("UPDATE dot_horas_extras
            SET status='aprovada', minutos_aprovados=?, decidido_em=NOW(), decidido_por=?, motivo_decisao=?
            WHERE id=? AND status='pendente' $owns")
            ->execute([$minutos_aprovados, $user['id'], $motivo, $id, $user['empresa_id']]);
        auditar($user['id'], 'aprovar_extra', 'hora_extra', $id, ['minutos'=>$minutos_aprovados]);
        $msg = "Solicitação #$id aprovada ($minutos_aprovados min).";
    } elseif ($acao === 'rejeitar') {
        db()->prepare("UPDATE dot_horas_extras
            SET status='rejeitada', decidido_em=NOW(), decidido_por=?, motivo_decisao=?
            WHERE id=? AND status='pendente' $owns")
            ->execute([$user['id'], $motivo, $id, $user['empresa_id']]);
        auditar($user['id'], 'rejeitar_extra', 'hora_extra', $id);
        $msg = "Solicitação #$id rejeitada.";
    }
}

$emp_id = $user['empresa_id'];
$filtro_status = $_GET['status'] ?? 'pendente';
$stmt = db()->prepare("SELECT h.*, u.nome_completo, u.matricula
    FROM dot_horas_extras h JOIN dot_usuarios u ON u.id=h.usuario_id
    WHERE u.empresa_id = ? AND (? = 'todos' OR h.status = ?)
    ORDER BY h.solicitado_em DESC LIMIT 200");
$stmt->execute([$emp_id, $filtro_status, $filtro_status]);
$lista = $stmt->fetchAll();

// ---- só apresentação ----
$pode_decidir = in_array($user['perfil'], ['admin','gestor','rh']);
$st_rotulo = ['pendente' => 'Pendente', 'aprovada' => 'Aprovada', 'rejeitada' => 'Rejeitada'];
$st_icone  = ['pendente' => 'clock', 'aprovada' => 'check', 'rejeitada' => 'x'];
$filtros   = ['pendente' => 'Pendentes', 'aprovada' => 'Aprovadas', 'rejeitada' => 'Rejeitadas', 'todos' => 'Todas'];
?>
<style>
.seg{display:inline-flex;gap:2px;padding:3px;background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md);max-width:100%;overflow-x:auto;scrollbar-width:none;margin-bottom:16px}
.seg a{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;min-height:34px;border-radius:7px;color:var(--muted);font-size:13.5px;font-weight:600;white-space:nowrap;transition:background-color .12s,color .12s}
.seg a:hover{color:var(--heading);background:var(--hover);text-decoration:none}
.seg a[aria-current]{background:var(--card);color:var(--heading);box-shadow:0 0 0 1px var(--border),var(--shadow)}

.sol-lista{padding:0;overflow:hidden}
.sol{padding:18px 22px;border-bottom:1px solid var(--border)}
.sol:last-child{border-bottom:none}
.sol.aprovada{background:color-mix(in srgb,var(--success-soft) 40%,var(--card))}
.sol.rejeitada{background:color-mix(in srgb,var(--danger-soft) 40%,var(--card))}
.sol-head{display:flex;justify-content:space-between;align-items:flex-start;gap:8px 16px;flex-wrap:wrap;margin-bottom:12px}
.sol-head .who strong{display:block;font-size:15.5px;color:var(--heading)}
.sol-head .who span{font-size:13px;color:var(--muted)}
.sol .tag{text-transform:none;display:inline-flex;align-items:center;gap:4px}
.tag.st-pendente{color:var(--stamp);background:var(--stamp-soft);border-color:transparent}
.sol-body{display:grid;grid-template-columns:max-content 1fr;gap:6px 16px;font-size:14px;margin:0}
.sol-body dt{color:var(--muted);font-weight:600;font-size:13px;padding-top:1px}
.sol-body dd{margin:0;color:var(--text);min-width:0;overflow-wrap:anywhere}
.sol-body .t{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13.5px}
.sol-body .dur{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:16px;font-weight:600;color:var(--heading)}
.sol-body .dur small{font-size:12.5px;font-weight:400;color:var(--muted)}
.sol-actions{display:flex;gap:8px 10px;flex-wrap:wrap;align-items:flex-end;margin-top:16px;padding-top:14px;border-top:1px solid var(--border)}
.sol-actions label{display:flex;flex-direction:column;gap:5px;font-size:12.5px;font-weight:600;color:var(--muted)}
.sol-actions .min input{width:120px;font-family:var(--font-mono);min-height:40px}
.sol-actions .obs{flex:1;min-width:220px}
.sol-actions .obs input{width:100%;min-height:40px}
.btn-rejeitar:hover{color:var(--danger);border-color:color-mix(in srgb,var(--danger) 45%,transparent);background:var(--danger-soft)}
@media(max-width:600px){
    .seg a{padding:6px 9px;font-size:13px}
    .sol{padding:16px}
    .sol-body{grid-template-columns:1fr;gap:2px}
    .sol-body dd{margin-bottom:8px}
    .sol-actions .btn{flex:1}
}
</style>

<?php if (!empty($msg)): ?><div class="alert alert-ok" role="status"><?= icon('check', 17) ?><span><?= htmlspecialchars($msg) ?></span></div><?php endif; ?>

<nav class="seg" aria-label="Filtrar por situação">
    <?php foreach ($filtros as $k => $rot): ?>
        <a href="?status=<?= $k ?>"<?= $filtro_status===$k?' aria-current="page"':'' ?>><?= $rot ?></a>
    <?php endforeach; ?>
</nav>

<div class="panel sol-lista">
    <?php foreach ($lista as $h): $stt = $h['status']; ?>
        <article class="sol <?= htmlspecialchars($stt) ?>">
            <header class="sol-head">
                <div class="who">
                    <strong><?= htmlspecialchars($h['nome_completo']) ?></strong>
                    <span>Matrícula <?= htmlspecialchars((string)$h['matricula']) ?> · pedido em <time class="mono"><?= date('d/m/Y H:i', strtotime($h['solicitado_em'])) ?></time></span>
                </div>
                <span class="tag <?= $stt === 'pendente' ? 'st-pendente' : 'tag-' . htmlspecialchars($stt) ?>"><?= icon($st_icone[$stt] ?? 'info', 13) ?><?= $st_rotulo[$stt] ?? htmlspecialchars(ucfirst($stt)) ?></span>
            </header>
            <dl class="sol-body">
                <dt>Solicitado</dt>
                <dd><span class="dur"><?= fmt_minutos($h['minutos_solicitados']) ?> <small>(<?= $h['minutos_solicitados'] ?> min)</small></span></dd>
                <dt>Dia</dt>
                <dd><time class="t"><?= date('d/m/Y', strtotime($h['data_ref'])) ?></time></dd>
                <dt>Justificativa</dt>
                <dd><?= nl2br(htmlspecialchars($h['justificativa'])) ?></dd>
                <?php if ($stt !== 'pendente'): ?>
                    <dt>Decisão</dt>
                    <dd><span class="t"><?= $h['minutos_aprovados'] ?></span> min aprovados · <time class="t"><?= date('d/m H:i', strtotime($h['decidido_em'])) ?></time><?php if ($h['motivo_decisao']): ?><br><em><?= htmlspecialchars($h['motivo_decisao']) ?></em><?php endif; ?></dd>
                <?php endif; ?>
            </dl>
            <?php if ($stt === 'pendente' && $pode_decidir): ?>
            <form method="post" class="sol-actions">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $h['id'] ?>">
                <label class="min">Minutos a aprovar
                    <input type="number" name="minutos_aprovados" value="<?= $h['minutos_solicitados'] ?>" min="0" max="<?= $h['minutos_solicitados'] ?>">
                </label>
                <label class="obs">Observação (opcional)
                    <input type="text" name="motivo" placeholder="Motivo da decisão">
                </label>
                <button name="acao" value="aprovar" class="btn btn-primary"><?= icon('check', 16) ?>Aprovar</button>
                <button name="acao" value="rejeitar" class="btn btn-secondary btn-rejeitar"><?= icon('x', 16) ?>Rejeitar</button>
            </form>
            <?php endif; ?>
        </article>
    <?php endforeach; if (!$lista): ?>
        <div class="empty-state">
            <?= icon($filtro_status === 'pendente' ? 'check' : 'inbox', 28) ?>
            <?php if ($filtro_status === 'pendente'): ?>
                <h3>Nenhum pedido de hora extra esperando</h3>
                <p>Quando um funcionário pedir hora extra pelo portal ou pelo agente, o pedido aparece aqui para você decidir.</p>
            <?php else: ?>
                <h3>Nenhum pedido <?= ['aprovada' => 'aprovado', 'rejeitada' => 'rejeitado'][$filtro_status] ?? 'encontrado' ?></h3>
                <p>Troque o filtro acima para ver outros pedidos.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

</main></body></html>
