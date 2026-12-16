<?php
$pagina = 'empresas';
$titulo = 'Empresas';
$cabecalho_proprio = true; // título vem do modo (lista ou detalhe)
require_once __DIR__ . '/_layout.php';

$pdo = db();
$msg = '';
$msg_tipo = '';

// Ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = $_POST['acao'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($acao === 'ativar' || $acao === 'desativar') {
        $novo = $acao === 'ativar' ? 1 : 0;
        $pdo->prepare("UPDATE dot_empresas SET ativo = ? WHERE id = ?")->execute([$novo, $id]);
        sysadmin_log("empresa_$acao", $id);
        $msg = "Empresa #$id " . ($novo ? "ativada" : "desativada") . " com sucesso.";
        $msg_tipo = 'success';
    }

    if ($acao === 'mudar_plano') {
        $plano = $_POST['plano'] ?? 'free';
        if (in_array($plano, ['free','basic','pro','enterprise'])) {
            $pdo->prepare("UPDATE dot_empresas SET plano = ? WHERE id = ?")->execute([$plano, $id]);
            sysadmin_log('mudar_plano', $id, ['plano' => $plano]);
            $msg = "Plano da empresa #$id alterado para '$plano'.";
            $msg_tipo = 'success';
        }
    }

    if ($acao === 'estender_trial') {
        $dias = max(1, min(365, (int)($_POST['dias'] ?? 30)));
        $pdo->prepare("UPDATE dot_empresas SET trial_expira = DATE_ADD(COALESCE(trial_expira, CURDATE()), INTERVAL ? DAY) WHERE id = ?")
            ->execute([$dias, $id]);
        sysadmin_log('estender_trial', $id, ['dias' => $dias]);
        $msg = "Trial da empresa #$id estendido em $dias dias.";
        $msg_tipo = 'success';
    }

    if ($acao === 'deletar') {
        // CUIDADO! Apaga em cascata
        try {
            $pdo->beginTransaction();
            foreach (['dot_email_fila','dot_onboarding','dot_auditoria','dot_eventos_sensiveis',
                      'dot_exports','dot_crp','dot_ociosidade','dot_horas_extras','dot_batidas',
                      'dot_sessoes','dot_bloqueios','dot_nsr_sequencia','dot_escalas',
                      'dot_departamentos','dot_usuarios','dot_config'] as $t) {
                try { $pdo->prepare("DELETE FROM $t WHERE empresa_id = ?")->execute([$id]); }
                catch (Throwable $e) {}
            }
            $pdo->prepare("DELETE FROM dot_empresas WHERE id = ?")->execute([$id]);
            $pdo->commit();
            sysadmin_log('deletar_empresa', $id);
            $msg = "Empresa #$id apagada permanentemente.";
            $msg_tipo = 'success';
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log("DOT-ON deletar empresa #$id: " . $e->getMessage());
            $msg = "Erro ao apagar a empresa. Verifique o log do servidor.";
            $msg_tipo = 'error';
        }
    }
}

// Detalhe de uma empresa específica?
$detalhe_id = (int)($_GET['id'] ?? 0);

if ($detalhe_id) {
    // === MODO DETALHE ===
    $stmt = $pdo->prepare("SELECT * FROM dot_empresas WHERE id = ?");
    $stmt->execute([$detalhe_id]);
    $emp = $stmt->fetch();
    if (!$emp) {
        echo '<div class="page-head"><div><h1>Empresa não encontrada</h1>'
           . '<p class="page-sub">O endereço aponta para uma empresa que não existe ou já foi apagada.</p></div></div>';
        echo '<a href="empresas.php" class="btn btn-secondary">Voltar para a lista de empresas</a>';
        require_once __DIR__ . '/_footer.php';
        exit;
    }

    // Métricas da empresa
    $qtd_func = $pdo->prepare("SELECT COUNT(*) FROM dot_usuarios WHERE empresa_id = ? AND perfil='funcionario'");
    $qtd_func->execute([$detalhe_id]); $qtd_func = $qtd_func->fetchColumn();

    $qtd_admin = $pdo->prepare("SELECT COUNT(*) FROM dot_usuarios WHERE empresa_id = ? AND perfil IN ('admin','gestor','rh')");
    $qtd_admin->execute([$detalhe_id]); $qtd_admin = $qtd_admin->fetchColumn();

    $qtd_batidas = $pdo->prepare("SELECT COUNT(*) FROM dot_batidas WHERE empresa_id = ?");
    $qtd_batidas->execute([$detalhe_id]); $qtd_batidas = $qtd_batidas->fetchColumn();

    $qtd_sessoes = $pdo->prepare("SELECT COUNT(*) FROM dot_sessoes s JOIN dot_usuarios u ON u.id=s.usuario_id WHERE u.empresa_id = ?");
    $qtd_sessoes->execute([$detalhe_id]); $qtd_sessoes = $qtd_sessoes->fetchColumn();

    $users_admin = $pdo->prepare("SELECT id, matricula, nome_completo, email, perfil, ativo, ultimo_login, criado_em FROM dot_usuarios WHERE empresa_id = ? AND perfil IN ('admin','gestor','rh') ORDER BY perfil DESC");
    $users_admin->execute([$detalhe_id]); $users_admin = $users_admin->fetchAll();
?>

<div class="page-head">
    <div>
        <h1><?= htmlspecialchars($emp['nome_fantasia'] ?: $emp['razao_social']) ?></h1>
        <p class="page-sub">Empresa <span class="mono">#<?= $emp['id'] ?></span> · cadastrada em <?= date('d/m/Y', strtotime($emp['criado_em'])) ?></p>
    </div>
    <div class="page-acoes">
        <a href="empresas.php" class="btn btn-secondary">Voltar para a lista</a>
        <a href="instaladores.php?empresa=<?= $emp['id'] ?>" class="btn btn-primary"><?= icon('downloads', 16) ?>Instalador da empresa</a>
    </div>
</div>

<?php if ($msg): ?><div class="alert <?= $msg_tipo === 'success' ? 'alert-ok' : 'alert-erro' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="cards">
    <div class="card">
        <div class="card-ic"><?= icon('funcionarios', 16) ?><span class="lbl">Funcionários</span></div>
        <div class="num"><?= $qtd_func ?></div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('shield', 16) ?><span class="lbl">Admins, gestores e RH</span></div>
        <div class="num"><?= $qtd_admin ?></div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('clock', 16) ?><span class="lbl">Expedientes</span></div>
        <div class="num"><?= $qtd_sessoes ?></div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('batidas', 16) ?><span class="lbl">Batidas</span></div>
        <div class="num"><?= $qtd_batidas ?></div>
    </div>
</div>

<div class="panel">
    <h2><?= icon('empresa', 18) ?>Dados cadastrais</h2>
    <div class="tbl-wrap">
    <table class="tbl kv">
        <tr><th>CNPJ</th><td class="t"><?= htmlspecialchars($emp['cnpj']) ?></td></tr>
        <tr><th>Razão social</th><td><?= htmlspecialchars($emp['razao_social']) ?></td></tr>
        <tr><th>Nome fantasia</th><td><?= htmlspecialchars($emp['nome_fantasia'] ?: '—') ?></td></tr>
        <tr><th>Setor</th><td><?= htmlspecialchars($emp['setor'] ?: '—') ?></td></tr>
        <tr><th>Telefone</th><td class="t"><?= htmlspecialchars($emp['telefone'] ?: '—') ?></td></tr>
        <tr><th>E-mail de contato</th><td><?= htmlspecialchars($emp['email_contato'] ?: '—') ?></td></tr>
        <tr><th>Endereço</th><td><?= htmlspecialchars($emp['endereco'] ?: '—') ?></td></tr>
        <tr><th>Cidade/UF</th><td><?= htmlspecialchars(($emp['cidade'] ?: '?') . ' / ' . ($emp['uf'] ?: '?')) ?></td></tr>
        <tr><th>Plano</th><td><span class="tag"><?= htmlspecialchars($emp['plano']) ?></span></td></tr>
        <tr><th>Status</th><td>
            <?php if ($emp['ativo']): ?><span class="tag tag-aprovada">Ativa</span>
            <?php else: ?><span class="tag tag-rejeitada">Inativa</span><?php endif; ?>
        </td></tr>
        <tr><th>Teste grátis até</th><td class="t"><?= $emp['trial_expira'] ? date('d/m/Y', strtotime($emp['trial_expira'])) : '—' ?></td></tr>
        <tr><th>Cadastro</th><td class="t"><?= date('d/m/Y H:i', strtotime($emp['criado_em'])) ?></td></tr>
        <tr><th>Slug (URL)</th><td><code><?= htmlspecialchars($emp['slug'] ?: '—') ?></code></td></tr>
    </table>
    </div>
</div>

<div class="panel">
    <h2><?= icon('funcionarios', 18) ?>Administradores, gestores e RH</h2>
    <?php if ($users_admin): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Matrícula</th><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Último login</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($users_admin as $u): ?>
            <tr>
                <td><code><?= htmlspecialchars($u['matricula']) ?></code></td>
                <td><strong><?= htmlspecialchars($u['nome_completo']) ?></strong></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><span class="tag"><?= htmlspecialchars($u['perfil']) ?></span></td>
                <td class="t sec"><?= $u['ultimo_login'] ? date('d/m/Y H:i', strtotime($u['ultimo_login'])) : 'nunca' ?></td>
                <td><?= $u['ativo'] ? '<span class="tag tag-aprovada">Ativo</span>' : '<span class="tag tag-rejeitada">Inativo</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('funcionarios', 28) ?>
        <h3>Nenhum administrador nesta empresa</h3>
        <p>Sem um usuário admin, gestor ou RH, ninguém da empresa consegue entrar no painel.</p>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('config', 18) ?>Ações administrativas</h2>
    <div class="row-acoes">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $emp['id'] ?>">
            <input type="hidden" name="acao" value="<?= $emp['ativo'] ? 'desativar' : 'ativar' ?>">
            <button type="submit" class="btn btn-secondary">
                <?= $emp['ativo'] ? icon('pause', 16) . 'Desativar empresa' : icon('play', 16) . 'Reativar empresa' ?>
            </button>
        </form>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $emp['id'] ?>">
            <input type="hidden" name="acao" value="estender_trial">
            <label class="sr-only" for="dias-trial">Dias a adicionar ao teste grátis</label>
            <select name="dias" id="dias-trial">
                <option value="7">+7 dias</option>
                <option value="30" selected>+30 dias</option>
                <option value="90">+90 dias</option>
                <option value="365">+365 dias</option>
            </select>
            <button type="submit" class="btn btn-secondary"><?= icon('clock', 16) ?>Estender teste grátis</button>
        </form>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $emp['id'] ?>">
            <input type="hidden" name="acao" value="mudar_plano">
            <label class="sr-only" for="plano-emp">Plano</label>
            <select name="plano" id="plano-emp">
                <option value="free" <?= $emp['plano']==='free'?'selected':'' ?>>Free (até 10 funcs)</option>
                <option value="basic" <?= $emp['plano']==='basic'?'selected':'' ?>>Basic</option>
                <option value="pro" <?= $emp['plano']==='pro'?'selected':'' ?>>Pro</option>
                <option value="enterprise" <?= $emp['plano']==='enterprise'?'selected':'' ?>>Enterprise</option>
            </select>
            <button type="submit" class="btn btn-secondary"><?= icon('wallet', 16) ?>Alterar plano</button>
        </form>
    </div>

    <div class="zona-perigo">
        <h3><?= icon('trash', 16) ?>Apagar empresa permanentemente</h3>
        <p>Apaga a empresa e tudo dela: funcionários, batidas, expedientes, configurações e fila de e-mails. Não dá para desfazer.</p>
        <form method="post" onsubmit="return confirm('Tem certeza? Vai apagar TUDO (funcionários, batidas, sessões, certificado). Não tem volta!')">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $emp['id'] ?>">
            <input type="hidden" name="acao" value="deletar">
            <button type="submit" class="btn btn-danger"><?= icon('trash', 16) ?>Apagar empresa permanentemente</button>
        </form>
    </div>
</div>

<?php } else { 
    // === MODO LISTA ===
    $filtro = $_GET['filtro'] ?? 'todas';
    $where = "1=1";
    if ($filtro === 'ativas') $where = "ativo = 1";
    if ($filtro === 'inativas') $where = "ativo = 0";
    if ($filtro === 'trial') $where = "trial_expira >= CURDATE() AND plano = 'free'";
    if ($filtro === 'pagas') $where = "plano IN ('basic','pro','enterprise')";

    $empresas = $pdo->query("SELECT e.*, 
        (SELECT COUNT(*) FROM dot_usuarios WHERE empresa_id = e.id AND perfil='funcionario') AS qtd_funcs,
        (SELECT MAX(momento) FROM dot_batidas WHERE empresa_id = e.id) AS ultima_batida
        FROM dot_empresas e WHERE $where ORDER BY id DESC")->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>Empresas</h1>
        <p class="page-sub">Todas as contas do DOT-ON. Abra uma empresa para ativar, estender o teste ou mudar o plano.</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert <?= $msg_tipo === 'success' ? 'alert-ok' : 'alert-erro' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<nav class="filtros" aria-label="Filtrar empresas">
    <?php foreach (['todas' => 'Todas', 'ativas' => 'Ativas', 'inativas' => 'Inativas', 'trial' => 'Em teste grátis', 'pagas' => 'Pagantes'] as $f => $rot): ?>
    <a href="?filtro=<?= $f ?>" class="btn btn-sm <?= $filtro === $f ? 'btn-primary' : 'btn-secondary' ?>"<?= $filtro === $f ? ' aria-current="page"' : '' ?>><?= $rot ?><?= $filtro === $f ? ' <span class="mono">(' . count($empresas) . ')</span>' : '' ?></a>
    <?php endforeach; ?>
</nav>

<div class="panel">
    <?php if ($empresas): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead>
            <tr>
                <th>#</th>
                <th>Empresa</th>
                <th>CNPJ</th>
                <th>Plano</th>
                <th>Funcionários</th>
                <th>Última batida</th>
                <th>Teste grátis</th>
                <th>Status</th>
                <th>Cadastro</th>
                <th><span class="sr-only">Ações</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($empresas as $e): ?>
            <tr>
                <td class="t sec">#<?= $e['id'] ?></td>
                <td>
                    <strong><a href="?id=<?= $e['id'] ?>"><?= htmlspecialchars($e['nome_fantasia'] ?: $e['razao_social']) ?></a></strong>
                    <?php if ($e['razao_social'] && $e['nome_fantasia']): ?>
                        <div class="sec"><?= htmlspecialchars($e['razao_social']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="t sec"><?= htmlspecialchars($e['cnpj']) ?></td>
                <td><span class="tag"><?= htmlspecialchars($e['plano']) ?></span></td>
                <td class="t"><?= $e['qtd_funcs'] ?></td>
                <td class="t sec"><?= $e['ultima_batida'] ? date('d/m H:i', strtotime($e['ultima_batida'])) : '—' ?></td>
                <td class="t sec"><?= $e['trial_expira'] ? date('d/m/Y', strtotime($e['trial_expira'])) : '—' ?></td>
                <td>
                    <?php if ($e['ativo']): ?>
                        <span class="tag tag-aprovada">Ativa</span>
                    <?php else: ?>
                        <span class="tag tag-rejeitada">Inativa</span>
                    <?php endif; ?>
                </td>
                <td class="t sec"><?= date('d/m/Y', strtotime($e['criado_em'])) ?></td>
                <td class="acoes"><a href="?id=<?= $e['id'] ?>" class="btn btn-secondary btn-sm">Detalhes</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('filter', 28) ?>
        <h3>Nenhuma empresa neste filtro</h3>
        <p>Troque o filtro acima ou veja todas as empresas.</p>
        <p style="margin-top:14px"><a href="?filtro=todas" class="btn btn-secondary">Ver todas</a></p>
    </div>
    <?php endif; ?>
</div>

<?php } require_once __DIR__ . '/_footer.php'; ?>
