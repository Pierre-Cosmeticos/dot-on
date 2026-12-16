<?php
$pagina = 'usuarios';
$titulo = 'Usuários';
$subtitulo = 'Usuários de todas as empresas (até 500 por consulta). Filtre por empresa ou perfil.';
require_once __DIR__ . '/_layout.php';

$pdo = db();
$perfil = $_GET['perfil'] ?? 'todos';
$empresa = (int)($_GET['empresa'] ?? 0);

$where = ["u.perfil != 'super_admin'"];
$params = [];
if ($perfil !== 'todos') { $where[] = "u.perfil = ?"; $params[] = $perfil; }
if ($empresa)            { $where[] = "u.empresa_id = ?"; $params[] = $empresa; }
$where_sql = implode(' AND ', $where);

$users = $pdo->prepare("SELECT u.*, e.nome_fantasia, e.razao_social 
    FROM dot_usuarios u 
    LEFT JOIN dot_empresas e ON e.id = u.empresa_id 
    WHERE $where_sql 
    ORDER BY u.empresa_id, u.perfil DESC, u.id 
    LIMIT 500");
$users->execute($params);
$users = $users->fetchAll();

$empresas_list = $pdo->query("SELECT id, nome_fantasia, razao_social FROM dot_empresas ORDER BY nome_fantasia")->fetchAll();
?>

<form method="get" class="form-inline" aria-label="Filtrar usuários">
    <label>Empresa
        <select name="empresa" onchange="this.form.submit()">
            <option value="0">Todas</option>
            <?php foreach ($empresas_list as $e): ?>
                <option value="<?= $e['id'] ?>" <?= $empresa==$e['id']?'selected':'' ?>>
                    <?= htmlspecialchars($e['nome_fantasia'] ?: $e['razao_social']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Perfil
        <select name="perfil" onchange="this.form.submit()">
            <option value="todos">Todos</option>
            <option value="admin" <?= $perfil==='admin'?'selected':'' ?>>Admin empresa</option>
            <option value="gestor" <?= $perfil==='gestor'?'selected':'' ?>>Gestor</option>
            <option value="rh" <?= $perfil==='rh'?'selected':'' ?>>RH</option>
            <option value="funcionario" <?= $perfil==='funcionario'?'selected':'' ?>>Funcionário</option>
        </select>
    </label>
    <noscript><button class="btn btn-secondary">Filtrar</button></noscript>
</form>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('funcionarios', 18) ?>Usuários</h2>
        <span class="sec mono"><?= count($users) ?> usuário(s)</span>
    </div>
    <?php if ($users): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead>
            <tr>
                <th>#</th>
                <th>Empresa</th>
                <th>Matrícula</th>
                <th>Nome</th>
                <th>E-mail</th>
                <th>Perfil</th>
                <th>Último login</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td class="t sec">#<?= $u['id'] ?></td>
                <td>
                    <a href="empresas.php?id=<?= $u['empresa_id'] ?>">
                        <?= htmlspecialchars($u['nome_fantasia'] ?: $u['razao_social'] ?: '—') ?>
                    </a>
                </td>
                <td><code><?= htmlspecialchars($u['matricula'] ?: '—') ?></code></td>
                <td><strong><?= htmlspecialchars($u['nome_completo']) ?></strong></td>
                <td class="sec"><?= htmlspecialchars($u['email']) ?></td>
                <td><span class="tag<?= $u['perfil']==='admin' ? ' tag-aberta' : '' ?>"><?= htmlspecialchars($u['perfil']) ?></span></td>
                <td class="t sec"><?= $u['ultimo_login'] ? date('d/m H:i', strtotime($u['ultimo_login'])) : 'nunca' ?></td>
                <td><?= $u['ativo'] ? '<span class="tag tag-aprovada">Ativo</span>' : '<span class="tag tag-rejeitada">Inativo</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('filter', 28) ?>
        <h3>Nenhum usuário com esses filtros</h3>
        <p>Troque a empresa ou o perfil acima.</p>
        <p style="margin-top:14px"><a href="usuarios.php" class="btn btn-secondary">Limpar filtros</a></p>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
