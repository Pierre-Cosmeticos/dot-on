<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $u = autenticar($email, $senha);
    if (!$u) {
        $erro = 'Credenciais inválidas.';
    } elseif ($u['perfil'] !== 'super_admin') {
        $erro = 'Acesso restrito a Super Administradores SyscomAI.';
    } else {
        login_sessao($u);
        // Log de acesso
        db()->prepare("INSERT INTO dot_sysadmin_log (super_admin_id, acao, ip) VALUES (?, 'login', ?)")
            ->execute([$u['id'], $_SERVER['REMOTE_ADDR'] ?? '']);
        header('Location: index.php');
        exit;
    }
}
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<meta name="robots" content="noindex">
<title>SuperAdmin · DOT-ON</title>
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
    <div class="logo-big"><?= icon_logo(30) ?><span>DOT-ON</span><span class="tag" style="margin-left:auto"><?= icon('shield', 13) ?>Restrito</span></div>
    <h2>SuperAdmin</h2>
    <p class="sub">Acesso exclusivo da equipe SyscomAI. Cada entrada fica registrada no log de auditoria.</p>

    <?php if ($erro): ?><div class="alert alert-erro" role="alert"><?= icon('alert', 18) ?><span><?= htmlspecialchars($erro) ?></span></div><?php endif; ?>

    <form method="post">
        <label for="email">E-mail
            <input type="email" id="email" name="email" required autofocus autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" placeholder="voce@syscomai.com.br" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </label>
        <label for="senha">Senha
            <input type="password" id="senha" name="senha" required autocomplete="current-password">
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= icon('certificado', 17) ?><span>Entrar como SuperAdmin</span></button>
    </form>
</main>
<a class="voltar" href="../"><?= icon('arrow-right', 15) ?>Voltar ao site</a>
</div>
</body>
</html>
