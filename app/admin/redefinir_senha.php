<?php
/**
 * Redefinir senha via token recebido por e-mail
 */
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$user = validar_token_reset($token);
$erro = '';

if (!$user) {
    $erro = 'Link inválido ou expirado. Solicite outro link.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nova = $_POST['nova_senha'] ?? '';
    $conf = $_POST['confirma_senha'] ?? '';
    if (strlen($nova) < 8) {
        $erro = 'Senha precisa ter no mínimo 8 caracteres';
    } elseif ($nova !== $conf) {
        $erro = 'As senhas não coincidem';
    } else {
        trocar_senha_usuario($user['id'], $nova);
        header('Location: login.php?msg=senha_alterada');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<meta name="robots" content="noindex">
<title>Criar nova senha · DOT-ON</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="../assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
/* telas de acesso: complementos locais de .login-page/.login-box */
.login-page{padding:max(24px,env(safe-area-inset-top)) 16px max(24px,env(safe-area-inset-bottom))}
.auth-wrap{width:100%;max-width:400px;display:flex;flex-direction:column;align-items:center}
.login-box{max-width:none}
.login-box input{min-height:46px;font-size:16px}
.login-box .btn-block{min-height:48px;font-size:15px;margin-top:4px}
.login-box .alert{margin:0 0 16px}
.login-box .alert .ic{margin-top:1px}
.login-box label small{display:block;font-weight:400;color:var(--muted);margin-top:6px;font-size:12.5px}
.voltar{display:inline-flex;align-items:center;gap:6px;margin-top:18px;font-size:13.5px;color:var(--muted);min-height:44px}
.voltar .ic{transform:scaleX(-1)}

</style>
</head>
<body class="login-page">
<div class="auth-wrap">
<main class="login-box">
    <div class="logo-big"><?= icon_logo(30) ?><span>DOT-ON</span></div>
<?php if ($user): ?>
    <h2>Crie sua nova senha</h2>
    <p class="sub">Olá, <strong><?= htmlspecialchars($user['nome_completo']) ?></strong>. Escolha uma senha com pelo menos 8 caracteres.</p>
<?php else: ?>
    <h2>Este link não vale mais</h2>
<?php endif; ?>

    <?php if ($erro): ?><div class="alert alert-erro" role="alert"><?= icon('alert', 18) ?><span><?= htmlspecialchars($erro) ?></span></div><?php endif; ?>

<?php if ($user): ?>
    <form method="post">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <input type="text" name="username" value="<?= htmlspecialchars($user['email'] ?? '') ?>" autocomplete="username" hidden aria-hidden="true" tabindex="-1">
        <label for="nova">Nova senha
            <input type="password" id="nova" name="nova_senha" required autofocus minlength="8" autocomplete="new-password" aria-describedby="nova-dica">
            <small id="nova-dica">Mínimo de 8 caracteres.</small>
        </label>
        <label for="conf">Repita a nova senha
            <input type="password" id="conf" name="confirma_senha" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 18) ?><span>Salvar nova senha</span></button>
    </form>
<?php else: ?>
    <p class="sub">Os links de redefinição valem por 1 hora e só podem ser usados uma vez.</p>
    <a class="btn btn-primary btn-block" href="esqueci_senha.php"><?= icon('mail', 17) ?>Pedir um novo link</a>
<?php endif; ?>
</main>
<a class="voltar" href="login.php"><?= icon('arrow-right', 15) ?>Voltar para o login</a>
</div>
</body>
</html>
