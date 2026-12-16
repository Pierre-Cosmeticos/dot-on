<?php
$pagina = 'instaladores';
$titulo = 'Instaladores personalizados';
$subtitulo = 'Link de instalação do agente Windows por empresa e versão publicada para o auto-update.';
require_once __DIR__ . '/_layout.php';

$pdo = db();
$msg = ''; $msg_tipo = '';
$empresa_id = (int)($_GET['empresa'] ?? 0);

// Gerar novo slug/link
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'gerar') {
    csrf_check();
    $emp_id = (int)$_POST['empresa_id'];
    $stmt = $pdo->prepare("SELECT id, slug, nome_fantasia, razao_social FROM dot_empresas WHERE id=?");
    $stmt->execute([$emp_id]);
    $emp = $stmt->fetch();
    if ($emp) {
        $slug = $emp['slug'];
        if (!$slug) {
            // Gera slug a partir do nome
            $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $emp['nome_fantasia'] ?: $emp['razao_social']));
            $base = trim($base, '-');
            $slug = $base;
            $i = 1;
            while (true) {
                $check = $pdo->prepare("SELECT id FROM dot_empresas WHERE slug=? AND id<>?");
                $check->execute([$slug, $emp_id]);
                if (!$check->fetch()) break;
                $slug = $base . '-' . (++$i);
            }
            $pdo->prepare("UPDATE dot_empresas SET slug=? WHERE id=?")->execute([$slug, $emp_id]);
            sysadmin_log('gerar_instalador', $emp_id, ['slug'=>$slug]);
        }
        $msg = "Link de instalação gerado: /app/install/$slug";
        $msg_tipo = 'success';
    }
}

// Listar empresas com slug
$empresas = $pdo->query("SELECT id, slug, nome_fantasia, razao_social, plano, ativo,
    (SELECT COUNT(*) FROM dot_usuarios WHERE empresa_id=dot_empresas.id AND perfil='funcionario') AS qtd_funcs
    FROM dot_empresas ORDER BY id DESC")->fetchAll();

$base_url = (($_SERVER['HTTPS']??'')==='on'?'https':'http') . '://' . $_SERVER['HTTP_HOST'] . '/app';

// Versão publicada do agent (auto-update)
require_once __DIR__ . '/../includes/helpers.php';
$agent_mf = agent_manifest();
$agent_exe = __DIR__ . '/../downloads/DOT-ON-Agent.exe';
$agent_exe_ok = is_file($agent_exe);
$agent_exe_data = $agent_exe_ok ? date('d/m/Y H:i', filemtime($agent_exe)) : '—';
$agent_exe_mb = $agent_exe_ok ? number_format(filesize($agent_exe)/1048576, 1, ',', '.') : '0';
?>

<?php if ($msg): ?><div class="alert <?= $msg_tipo === 'success' ? 'alert-ok' : 'alert-erro' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="panel">
    <h2><?= icon('downloads', 18) ?>Versão do agente (auto-update)</h2>
    <p class="lead">Os agentes já instalados conferem esta versão ao iniciar e se atualizam sozinhos quando há uma mais nova.</p>
    <div class="tbl-wrap">
    <table class="tbl kv">
        <tr><th>Versão publicada</th>
            <td><span class="code-pill"><?= htmlspecialchars($agent_mf['versao']) ?></span>
                <?php if ($agent_mf['obrigatoria']): ?> <span class="tag tag-pendente">Obrigatória</span><?php endif; ?></td></tr>
        <tr><th>Executável</th>
            <td><?php if ($agent_exe_ok): ?>
                <span class="tag tag-aprovada"><?= icon('check', 12) ?>Publicado</span>
                <span class="sec t"><?= $agent_exe_mb ?> MB · atualizado em <?= $agent_exe_data ?></span>
            <?php else: ?>
                <span class="tag tag-rejeitada">Ausente</span>
            <?php endif; ?></td></tr>
        <tr><th>Notas da versão</th><td><?= htmlspecialchars($agent_mf['notas']) ?></td></tr>
    </table>
    </div>
    <p class="nota">
        <strong>Para publicar uma nova versão:</strong> (1) incremente <code>AGENT_VERSION</code> em <code>agent.py</code> e gere o novo <code>.exe</code>;
        (2) envie-o para <code>app/downloads/DOT-ON-Agent.exe</code>;
        (3) atualize a versão em <code>app/downloads/agent-version.json</code> para o mesmo número.
        O checksum é calculado automaticamente pelo servidor.
    </p>
</div>

<div class="panel">
    <h2><?= icon('info', 18) ?>Como funciona</h2>
    <p class="lead">
        Cada empresa tem uma <strong>página única de instalação</strong> que entrega o agente Windows
        (<code>DOT-ON-Agent.exe</code>) com o endereço do servidor de produção já embutido.
    </p>
    <ul class="lista">
        <li>Entrega <strong>apenas o executável</strong>: o funcionário não vê código nem configura nada.</li>
        <li>URL da API embutida no app (<code>https://dot-on.com.br/app/api/</code>).</li>
        <li>A empresa do funcionário é identificada no <strong>login</strong> (e-mail → empresa).</li>
        <li>Logo e cores da empresa: previsto para uma próxima versão.</li>
    </ul>
    <p class="nota">Quem acessa o link da empresa baixa o <code>.exe</code> e dá dois cliques. Não precisa configurar URL nem empresa: só fazer login.</p>
</div>

<div class="panel">
    <h2><?= icon('empresa', 18) ?>Empresas e seus instaladores</h2>
    <?php if ($empresas): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead>
            <tr>
                <th>#</th>
                <th>Empresa</th>
                <th>Slug</th>
                <th>Link de instalação</th>
                <th>Funcionários</th>
                <th><span class="sr-only">Ações</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($empresas as $e): ?>
            <tr<?= $empresa_id === (int)$e['id'] ? ' class="destaque" id="empresa-' . (int)$e['id'] . '"' : '' ?>>
                <td class="t sec">#<?= $e['id'] ?></td>
                <td><strong><?= htmlspecialchars($e['nome_fantasia'] ?: $e['razao_social']) ?></strong></td>
                <td>
                    <?php if ($e['slug']): ?>
                        <code><?= htmlspecialchars($e['slug']) ?></code>
                    <?php else: ?>
                        <span class="sec">Não gerado</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($e['slug']): ?>
                        <div class="row-acoes nowrap">
                        <a href="<?= htmlspecialchars($base_url) ?>/install/<?= htmlspecialchars($e['slug']) ?>" target="_blank" rel="noopener">
                            <?= htmlspecialchars($base_url) ?>/install/<?= htmlspecialchars($e['slug']) ?>
                        </a>
                        <button type="button" onclick="navigator.clipboard.writeText(<?= htmlspecialchars(json_encode($base_url . '/install/' . $e['slug']), ENT_QUOTES) ?>); this.textContent='Copiado'" class="btn btn-sm btn-ghost">Copiar</button>
                        </div>
                    <?php else: ?>
                        <span class="sec">—</span>
                    <?php endif; ?>
                </td>
                <td class="t"><?= $e['qtd_funcs'] ?></td>
                <td class="acoes">
                    <form method="post" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="acao" value="gerar">
                        <input type="hidden" name="empresa_id" value="<?= $e['id'] ?>">
                        <button class="btn btn-sm <?= $e['slug'] ? 'btn-secondary' : 'btn-primary' ?>">
                            <?= $e['slug'] ? 'Regenerar' : 'Gerar link' ?>
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('empresa', 28) ?>
        <h3>Nenhuma empresa cadastrada</h3>
        <p>O link de instalação é gerado por empresa. Assim que houver empresas, elas aparecem aqui.</p>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('lightbulb', 18) ?>O que o funcionário recebe</h2>
    <p class="lead">Ao acessar o link (ex.: <code>/app/install/m4b-cosmeticos</code>):</p>
    <ol class="lista">
        <li>Página com instruções e o nome da empresa em destaque.</li>
        <li>Botão “Baixar DOT-ON-Agent.exe”.</li>
        <li>Recebe <strong>apenas o executável</strong> (<code>.exe</code>): sem código Python, sem configurar nada.</li>
        <li>Dá dois cliques no <code>.exe</code> (se aparecer o SmartScreen: “Mais informações” → “Executar assim mesmo”).</li>
        <li>Vê a tela de login do DOT-ON (a empresa é identificada pelo login).</li>
        <li>Entra com o e-mail e a senha temporária recebida por e-mail.</li>
        <li>O sistema pede a troca de senha e pronto: já pode bater ponto.</li>
    </ol>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
