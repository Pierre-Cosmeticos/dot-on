<?php
$pagina = 'smtp'; $titulo = 'E-mail do sistema (SMTP)';
$subtitulo = 'Servidor que envia CRPs, boas-vindas e avisos de todas as empresas, e a fila de envio.';
require_once __DIR__ . '/_layout.php';

$pdo = db();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'testar') {
    csrf_check();
    require_once __DIR__ . '/../includes/mailer.php';
    $para = $_POST['destinatario'] ?? '';
    if (filter_var($para, FILTER_VALIDATE_EMAIL)) {
        $ok = email_enviar($para, 'Administrador', 'Teste SMTP — DOT-ON SyscomAI', '<h2>✓ SMTP funcionando!</h2><p>Este é um teste enviado pelo Painel SuperAdmin do DOT-ON em ' . date('d/m/Y H:i:s') . '.</p>');
        $msg = $ok ? "✓ E-mail de teste enviado para $para com sucesso." : "✗ Falha no envio do e-mail.";
    } else {
        $msg = "✗ E-mail inválido.";
    }
}

$smtp = $pdo->query("SELECT * FROM dot_smtp_config WHERE ativo=1 LIMIT 1")->fetch();
$fila_pendente = $pdo->query("SELECT COUNT(*) FROM dot_email_fila WHERE enviado=0")->fetchColumn();
$fila_enviado = $pdo->query("SELECT COUNT(*) FROM dot_email_fila WHERE enviado=1")->fetchColumn();
$ultimos = $pdo->query("SELECT * FROM dot_email_fila ORDER BY id DESC LIMIT 20")->fetchAll();
?>

<?php if ($msg): ?><div class="alert <?= strpos($msg,'✓')===0 ? 'alert-ok' : 'alert-erro' ?>"><?= htmlspecialchars(preg_replace('/^[✓✗]\s*/u', '', $msg)) ?></div><?php endif; ?>

<div class="cards">
    <div class="card">
        <div class="card-ic"><?= icon('send', 16) ?><span class="lbl">E-mails enviados</span></div>
        <div class="num"><?= $fila_enviado ?></div>
    </div>
    <div class="card <?= $fila_pendente ? 'alert-card' : '' ?>">
        <div class="card-ic"><?= icon('inbox', 16) ?><span class="lbl">Pendentes na fila</span></div>
        <div class="num"><?= $fila_pendente ?></div>
    </div>
</div>

<div class="panel">
    <h2><?= icon('config', 18) ?>Configuração ativa</h2>
    <?php if ($smtp): ?>
        <div class="tbl-wrap">
        <table class="tbl kv">
            <tr><th>Host</th><td class="t"><?= htmlspecialchars($smtp['host']) ?></td></tr>
            <tr><th>Porta</th><td class="t"><?= htmlspecialchars($smtp['port']) ?></td></tr>
            <tr><th>Usuário</th><td><?= htmlspecialchars($smtp['username']) ?></td></tr>
            <tr><th>Senha</th><td class="t">••••••••</td></tr>
            <tr><th>Criptografia</th><td><?= htmlspecialchars($smtp['encryption']) ?></td></tr>
            <tr><th>Remetente</th><td><?= htmlspecialchars($smtp['from_name'] . ' <' . $smtp['from_email'] . '>') ?></td></tr>
            <tr><th>Status</th><td><?= $smtp['ativo']?'<span class="tag tag-aprovada">Ativo</span>':'<span class="tag tag-rejeitada">Inativo</span>' ?></td></tr>
        </table>
        </div>
    <?php else: ?>
        <div class="alert alert-erro"><?= icon('alert', 17) ?><span>Nenhuma configuração SMTP ativa. Os e-mails ficam parados na fila até um servidor ser configurado na tabela <code>dot_smtp_config</code>.</span></div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('mail', 18) ?>Testar envio</h2>
    <form method="post" class="row-acoes">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="testar">
        <label class="field" style="margin:0;flex:1;min-width:240px;max-width:340px">Enviar para
            <input type="email" name="destinatario" placeholder="seu@email.com.br" required>
        </label>
        <button class="btn btn-primary" style="align-self:flex-end"><?= icon('send', 16) ?>Enviar e-mail de teste</button>
    </form>
</div>

<div class="panel">
    <h2><?= icon('inbox', 18) ?>Últimos 20 e-mails da fila</h2>
    <?php if ($ultimos): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>#</th><th>Para</th><th>Assunto</th><th>Status</th><th>Tentativas</th><th>Quando</th></tr></thead>
        <tbody>
        <?php foreach ($ultimos as $e): ?>
            <tr>
                <td class="t sec">#<?= $e['id'] ?></td>
                <td><?= htmlspecialchars($e['para_email']) ?></td>
                <td><?= htmlspecialchars(substr($e['assunto'], 0, 60)) ?></td>
                <td><?= $e['enviado'] ? '<span class="tag tag-aprovada">Enviado</span>' : '<span class="tag tag-pendente">Pendente</span>' ?></td>
                <td class="t"><?= $e['tentativas'] ?></td>
                <td class="t sec"><?= date('d/m H:i', strtotime($e['criado_em'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state"><?= icon('inbox', 28) ?><h3>Fila vazia</h3><p>Os e-mails do sistema aparecem aqui assim que entram na fila de envio.</p></div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
