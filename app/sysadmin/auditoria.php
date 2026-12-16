<?php
$pagina = 'auditoria'; $titulo = 'Log de auditoria';
$subtitulo = 'As 200 ações mais recentes da equipe SuperAdmin: logins, alterações de empresas e de faturamento.';
require_once __DIR__ . '/_layout.php';

$pdo = db();
$logs = $pdo->query("
    SELECT l.*, u.nome_completo, e.nome_fantasia, e.razao_social
    FROM dot_sysadmin_log l
    LEFT JOIN dot_usuarios u ON u.id = l.super_admin_id
    LEFT JOIN dot_empresas e ON e.id = l.empresa_id
    ORDER BY l.id DESC LIMIT 200
")->fetchAll();
?>

<div class="panel">
    <h2><?= icon('auditoria', 18) ?>Últimas ações</h2>
    <?php if ($logs): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Data</th><th>Super admin</th><th>Ação</th><th>Empresa</th><th>Detalhes</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l): ?>
            <tr>
                <td class="t sec"><?= date('d/m H:i:s', strtotime($l['criado_em'])) ?></td>
                <td><?= htmlspecialchars($l['nome_completo'] ?: '-') ?></td>
                <td><code><?= htmlspecialchars($l['acao']) ?></code></td>
                <td><?= $l['empresa_id'] ? '<a href="empresas.php?id='.$l['empresa_id'].'">'.htmlspecialchars($l['nome_fantasia'] ?: $l['razao_social'] ?: '#'.$l['empresa_id']).'</a>' : '—' ?></td>
                <td><div class="det"><?= htmlspecialchars($l['detalhes'] ?: '') ?></div></td>
                <td class="t sec"><?= htmlspecialchars($l['ip']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state"><?= icon('auditoria', 28) ?><h3>Nenhuma ação registrada</h3><p>Cada login e alteração feita no SuperAdmin passa a aparecer aqui.</p></div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
