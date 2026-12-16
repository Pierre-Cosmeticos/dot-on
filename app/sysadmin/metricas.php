<?php
$pagina = 'metricas'; $titulo = 'Métricas globais';
$subtitulo = 'Crescimento e uso nos últimos 30 dias, somando todas as empresas.';
require_once __DIR__ . '/_layout.php';

$pdo = db();

// Crescimento por dia (últimos 30 dias)
$crescimento = $pdo->query("
    SELECT DATE(criado_em) AS dia, COUNT(*) AS qtd
    FROM dot_empresas
    WHERE criado_em >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(criado_em) ORDER BY dia
")->fetchAll();

$batidas_dia = $pdo->query("
    SELECT DATE(momento) AS dia, COUNT(*) AS qtd
    FROM dot_batidas WHERE momento >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(momento) ORDER BY dia
")->fetchAll();

$por_plano = $pdo->query("SELECT plano, COUNT(*) AS qtd FROM dot_empresas GROUP BY plano")->fetchAll();
$por_setor = $pdo->query("SELECT setor, COUNT(*) AS qtd FROM dot_empresas WHERE setor IS NOT NULL AND setor <> '' GROUP BY setor ORDER BY qtd DESC LIMIT 10")->fetchAll();

$top_empresas = $pdo->query("
    SELECT e.id, e.nome_fantasia, e.razao_social, e.plano,
           COUNT(DISTINCT u.id) AS total_users, COUNT(b.id) AS total_batidas
    FROM dot_empresas e
    LEFT JOIN dot_usuarios u ON u.empresa_id = e.id AND u.perfil = 'funcionario'
    LEFT JOIN dot_batidas b ON b.empresa_id = e.id
    GROUP BY e.id ORDER BY total_batidas DESC LIMIT 10
")->fetchAll();
?>

<div class="cards">
    <div class="card">
        <div class="card-ic"><?= icon('empresa', 16) ?><span class="lbl">Novas empresas (30 dias)</span></div>
        <div class="num"><?= array_sum(array_column($crescimento,'qtd')) ?></div>
        <div class="sub">cadastros nos últimos 30 dias</div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('batidas', 16) ?><span class="lbl">Batidas (30 dias)</span></div>
        <div class="num"><?= number_format(array_sum(array_column($batidas_dia,'qtd')), 0, ',', '.') ?></div>
        <div class="sub">total nos últimos 30 dias</div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('relatorios', 16) ?><span class="lbl">Média de batidas por dia</span></div>
        <div class="num"><?= count($batidas_dia)?number_format(array_sum(array_column($batidas_dia,'qtd'))/max(1,count($batidas_dia)), 0):0 ?></div>
        <div class="sub">só dias com atividade</div>
    </div>
</div>

<div class="panel">
    <h2><?= icon('layout', 18) ?>Empresas por plano</h2>
    <?php if ($por_plano): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Plano</th><th>Empresas</th></tr></thead>
        <tbody>
        <?php foreach ($por_plano as $p): ?>
            <tr><td><span class="tag"><?= htmlspecialchars($p['plano']) ?></span></td><td class="t"><?= $p['qtd'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state"><?= icon('layout', 28) ?><h3>Sem empresas ainda</h3><p>A distribuição por plano aparece com o primeiro cadastro.</p></div>
    <?php endif; ?>
</div>

<?php if ($por_setor): ?>
<div class="panel">
    <h2><?= icon('empresa', 18) ?>Setores com mais empresas</h2>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Setor</th><th>Empresas</th></tr></thead>
        <tbody>
        <?php foreach ($por_setor as $s): ?>
            <tr><td><?= htmlspecialchars($s['setor']) ?></td><td class="t"><?= $s['qtd'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<div class="panel">
    <h2><?= icon('batidas', 18) ?>As 10 empresas mais ativas</h2>
    <?php if ($top_empresas): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>#</th><th>Empresa</th><th>Plano</th><th>Funcionários</th><th>Batidas</th></tr></thead>
        <tbody>
        <?php foreach ($top_empresas as $e): ?>
            <tr>
                <td class="t sec">#<?= $e['id'] ?></td>
                <td><a href="empresas.php?id=<?= $e['id'] ?>"><?= htmlspecialchars($e['nome_fantasia'] ?: $e['razao_social']) ?></a></td>
                <td><span class="tag"><?= htmlspecialchars($e['plano']) ?></span></td>
                <td class="t"><?= $e['total_users'] ?></td>
                <td class="t"><?= number_format($e['total_batidas'], 0, ',', '.') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state"><?= icon('batidas', 28) ?><h3>Nenhuma atividade ainda</h3><p>O ranking aparece quando as empresas começarem a registrar batidas.</p></div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
