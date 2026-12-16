<?php
$titulo = 'Configurações'; $pagina = 'config';
$subtitulo = 'Parâmetros de ponto da empresa e as escalas de trabalho cadastradas.';
require __DIR__ . '/_layout.php';

if (!in_array($user['perfil'], ['admin','rh'])) {
    echo '<div class="alert alert-erro">Só o administrador ou o RH podem alterar as configurações.</div></main></body></html>'; exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($_POST['cfg'] ?? [] as $k => $v) {
        db()->prepare("INSERT INTO dot_config (empresa_id, chave, valor) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE valor=VALUES(valor)")
            ->execute([$user['empresa_id'], $k, $v]);
    }
    $msg = 'Configurações salvas.';
}

$stmt = db()->prepare("SELECT * FROM dot_config WHERE empresa_id=?");
$stmt->execute([$user['empresa_id']]);
$cfgs = $stmt->fetchAll();

$stmt = db()->prepare("SELECT * FROM dot_escalas WHERE empresa_id=?");
$stmt->execute([$user['empresa_id']]);
$escalas = $stmt->fetchAll();
?>
<style>
.cfg-row strong{color:var(--heading)}
.cfg-row .chave{font-family:var(--font-mono);font-size:13.5px;font-weight:600}
.cfg-acoes{margin-top:16px}
@media(max-width:600px){
    .cfg-row{flex-direction:column;align-items:stretch;gap:8px}
    .cfg-row input{width:100%}
}
</style>
<?php if (!empty($msg)): ?><div class="alert alert-ok"><?= $msg ?></div><?php endif; ?>

<div class="panel">
    <h2><?= icon('config', 18) ?>Parâmetros operacionais</h2>
    <?php if ($cfgs): ?>
    <form method="post">
        <?= csrf_field() ?>
        <?php foreach ($cfgs as $c): ?>
        <label class="cfg-row">
            <span><strong class="chave"><?= htmlspecialchars($c['chave']) ?></strong>
                <?php if (!empty($c['descricao'])): ?><small><?= htmlspecialchars($c['descricao']) ?></small><?php endif; ?></span>
            <input name="cfg[<?= htmlspecialchars($c['chave'], ENT_QUOTES) ?>]" value="<?= htmlspecialchars($c['valor']) ?>">
        </label>
        <?php endforeach; ?>
        <div class="cfg-acoes"><button class="btn btn-primary"><?= icon('save', 16) ?>Salvar configurações</button></div>
    </form>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('config', 28) ?>
        <h3>Nenhum parâmetro configurável</h3>
        <p>Esta empresa usa os valores padrão do DOT-ON. Fale com o suporte se precisar ajustar tolerâncias ou regras de ponto.</p>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('clock', 18) ?>Escalas e jornadas</h2>
    <?php if ($escalas): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Nome</th><th>Entrada</th><th>Intervalo</th><th>Saída</th><th>Carga diária</th><th>Tolerância</th></tr></thead>
        <tbody>
        <?php foreach ($escalas as $e): ?>
            <tr>
                <td><?= htmlspecialchars($e['nome']) ?></td>
                <td class="t"><?= $e['entrada'] ?></td>
                <td class="t"><?= $e['intervalo_inicio'] ?> – <?= $e['intervalo_fim'] ?></td>
                <td class="t"><?= $e['saida'] ?></td>
                <td class="t"><?= fmt_minutos($e['carga_diaria_minutos']) ?></td>
                <td class="t"><?= $e['tolerancia_minutos'] ?> min</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('clock', 28) ?>
        <h3>Nenhuma escala cadastrada</h3>
        <p>As escalas definem entrada, intervalo e saída esperados. Sem elas, o espelho não calcula atrasos nem horas extras.</p>
    </div>
    <?php endif; ?>
</div>

</main></body></html>
