<?php
/**
 * Esqueci minha senha - envia link de reset por e-mail
 */
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/icons.php';

$erro = '';
$ok = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'E-mail inválido';
    } else {
        $info = criar_token_reset($email);
        if ($info) {
            // Envia e-mail
            $base = 'https://dot-on.com.br/app';
            $link = "$base/admin/redefinir_senha.php?token=" . urlencode($info['token']);

            $html = email_moldura("
<h1 style='font-size:22px;margin:16px 0 8px;color:#0c111d'>Olá, " . htmlspecialchars($info['nome']) . "</h1>
<p style='margin:0 0 18px'>Recebemos um pedido para redefinir a senha da sua conta DOT-ON. Clique no botão para criar uma nova senha:</p>
<p style='margin:0 0 18px'>" . email_botao($link, 'Redefinir minha senha') . "</p>
<p style='font-size:13px;color:#5b6472;margin:0'>Ou copie e cole este link no navegador:<br><code style='font-family:Consolas,monospace;word-break:break-all'>" . htmlspecialchars($link) . "</code></p>
<p style='font-size:13px;color:#5b6472;margin:18px 0 0'>O link vale por 1 hora. Se você não pediu esta alteração, ignore este e-mail: sua senha continua a mesma.</p>");

            $texto = "Olá " . $info['nome'] . "\nClique no link para redefinir sua senha:\n$link\nVálido por 1 hora.";

            email_enviar($email, $info['nome'], 'DOT-ON · Redefinição de senha', $html, $texto);
            $ok = true;
        } else {
            // Por segurança, não revelamos se o e-mail existe ou não
            $ok = true;
        }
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
<title>Esqueci minha senha · DOT-ON</title>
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
<?php if ($ok): ?>
    <h2>Confira seu e-mail</h2>
    <div class="alert alert-ok" role="status"><?= icon('mail', 18) ?><span>Se este e-mail estiver cadastrado, você vai receber um link em alguns minutos. O link vale por 1 hora.</span></div>
    <p class="sub" style="margin-bottom:18px">Não chegou? Veja a caixa de spam ou peça um novo link daqui a pouco.</p>
    <a class="btn btn-primary btn-block" href="login.php">Voltar para o login</a>
<?php else: ?>
    <h2>Esqueceu sua senha?</h2>
    <p class="sub">Informe o e-mail que você usa para entrar. Enviamos um link para você criar uma senha nova.</p>

    <?php if ($erro): ?><div class="alert alert-erro" role="alert"><?= icon('alert', 18) ?><span><?= htmlspecialchars($erro) ?>. Confira se digitou o endereço completo, como nome@empresa.com.br.</span></div><?php endif; ?>

    <form method="post">
        <label for="email">E-mail cadastrado
            <input type="email" id="email" name="email" required autofocus autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" placeholder="voce@empresa.com.br" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </label>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('mail', 17) ?><span>Enviar link</span></button>
    </form>
<?php endif; ?>
</main>
<a class="voltar" href="login.php"><?= icon('arrow-right', 15) ?>Voltar para o login</a>
</div>
</body>
</html>
