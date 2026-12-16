<?php
$pagina = 'dashboard';
$titulo = 'Visão geral';
$subtitulo = 'Saúde da base de clientes do DOT-ON: empresas, usuários e batidas em todas as contas.';
$acoes_topo = '<div class="page-acoes">'
    . '<a href="../signup.php" target="_blank" rel="noopener" class="btn btn-secondary">Abrir cadastro público</a>'
    . '<a href="empresas.php" class="btn btn-primary">Ver empresas</a></div>';
require_once __DIR__ . '/_layout.php';

$pdo = db();

// Métricas globais
$total_empresas = $pdo->query("SELECT COUNT(*) FROM dot_empresas")->fetchColumn();
$empresas_ativas = $pdo->query("SELECT COUNT(*) FROM dot_empresas WHERE ativo = 1")->fetchColumn();
$empresas_trial = $pdo->query("SELECT COUNT(*) FROM dot_empresas WHERE trial_expira >= CURDATE()")->fetchColumn();
$empresas_pagas = $pdo->query("SELECT COUNT(*) FROM dot_empresas WHERE plano IN ('basic','pro','enterprise')")->fetchColumn();

$total_usuarios = $pdo->query("SELECT COUNT(*) FROM dot_usuarios WHERE perfil != 'super_admin'")->fetchColumn();
$total_funcionarios = $pdo->query("SELECT COUNT(*) FROM dot_usuarios WHERE perfil = 'funcionario'")->fetchColumn();
$usuarios_hoje = $pdo->query("SELECT COUNT(*) FROM dot_usuarios WHERE DATE(ultimo_login) = CURDATE()")->fetchColumn();

$batidas_hoje = $pdo->query("SELECT COUNT(*) FROM dot_batidas WHERE DATE(momento) = CURDATE()")->fetchColumn();
$batidas_total = $pdo->query("SELECT COUNT(*) FROM dot_batidas")->fetchColumn();

$sessoes_abertas = $pdo->query("SELECT COUNT(*) FROM dot_sessoes WHERE status='aberta' AND data_ref=CURDATE()")->fetchColumn();

// Últimas empresas cadastradas
$ultimas = $pdo->query("SELECT id, cnpj, nome_fantasia, razao_social, plano, ativo, trial_expira, criado_em,
    (SELECT COUNT(*) FROM dot_usuarios WHERE empresa_id = dot_empresas.id AND perfil='funcionario') AS qtd_funcs
    FROM dot_empresas ORDER BY id DESC LIMIT 10")->fetchAll();
?>

<div class="cards">
    <div class="card">
        <div class="card-ic"><?= icon('empresa', 16) ?><span class="lbl">Empresas</span></div>
        <div class="num"><?= $total_empresas ?></div>
        <div class="sub"><?= $empresas_ativas ?> ativas · <?= $empresas_pagas ?> pagantes</div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('clock', 16) ?><span class="lbl">Em teste grátis</span></div>
        <div class="num"><?= $empresas_trial ?></div>
        <div class="sub">com teste ainda válido</div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('funcionarios', 16) ?><span class="lbl">Usuários</span></div>
        <div class="num"><?= $total_usuarios ?></div>
        <div class="sub"><?= $total_funcionarios ?> funcionários · <?= $usuarios_hoje ?> entraram hoje</div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('batidas', 16) ?><span class="lbl">Batidas hoje</span></div>
        <div class="num"><?= $batidas_hoje ?></div>
        <div class="sub"><?= $batidas_total ?> no total · <?= $sessoes_abertas ?> expedientes abertos agora</div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('empresa', 18) ?>Últimas empresas cadastradas</h2>
        <a href="empresas.php" class="btn btn-ghost btn-sm">Ver todas<?= icon('arrow-right', 15) ?></a>
    </div>
    <?php if ($ultimas): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead>
            <tr>
                <th>#</th>
                <th>Empresa</th>
                <th>CNPJ</th>
                <th>Plano</th>
                <th>Funcionários</th>
                <th>Teste grátis</th>
                <th>Status</th>
                <th>Cadastro</th>
                <th><span class="sr-only">Ações</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($ultimas as $e): ?>
            <tr>
                <td class="t sec">#<?= $e['id'] ?></td>
                <td><strong><?= htmlspecialchars($e['nome_fantasia'] ?: $e['razao_social']) ?></strong></td>
                <td class="t sec"><?= htmlspecialchars($e['cnpj']) ?></td>
                <td><span class="tag"><?= htmlspecialchars($e['plano']) ?></span></td>
                <td class="t"><?= $e['qtd_funcs'] ?></td>
                <td>
                    <?php if ($e['trial_expira']): ?>
                        <?php
                        $dias = (strtotime($e['trial_expira']) - time()) / 86400;
                        if ($dias < 0): ?>
                            <span class="tag tag-rejeitada">Expirado</span>
                        <?php elseif ($dias < 7): ?>
                            <span class="tag tag-pendente"><?= ceil($dias) ?> dia(s)</span>
                        <?php else: ?>
                            <span class="t sec">até <?= date('d/m/Y', strtotime($e['trial_expira'])) ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="sec">—</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($e['ativo']): ?>
                        <span class="tag tag-aprovada">Ativa</span>
                    <?php else: ?>
                        <span class="tag tag-rejeitada">Inativa</span>
                    <?php endif; ?>
                </td>
                <td class="t sec"><?= date('d/m/Y H:i', strtotime($e['criado_em'])) ?></td>
                <td class="acoes"><a href="empresas.php?id=<?= $e['id'] ?>" class="btn btn-secondary btn-sm">Detalhes</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('empresa', 28) ?>
        <h3>Nenhuma empresa cadastrada ainda</h3>
        <p>As empresas aparecem aqui assim que alguém conclui o cadastro na página pública.</p>
        <p style="margin-top:14px"><a href="../signup.php" target="_blank" rel="noopener" class="btn btn-primary">Abrir cadastro público</a></p>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('arrow-right', 18) ?>Atalhos</h2>
    <div class="row-acoes">
        <a href="metricas.php" class="btn btn-secondary"><?= icon('relatorios', 16) ?>Métricas detalhadas</a>
        <a href="instaladores.php" class="btn btn-secondary"><?= icon('downloads', 16) ?>Instaladores</a>
        <a href="faturamento.php" class="btn btn-secondary"><?= icon('wallet', 16) ?>Faturamento</a>
        <a href="auditoria.php" class="btn btn-secondary"><?= icon('auditoria', 16) ?>Log de auditoria</a>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
