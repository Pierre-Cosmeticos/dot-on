<?php
/**
 * Tela de login web - DOT-ON SaaS
 */
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

$erro = '';
// Evita open redirect: só aceita caminhos locais relativos (sem host/esquema).
$back = $_GET['back'] ?? 'index.php';
if (!is_string($back) || $back === '' || preg_match('#^(?:[a-z]+:)?//#i', $back) || $back[0] === '/' || strpos($back, "\\") !== false) {
    $back = 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $user = autenticar($email, $senha);
    if ($user) {
        login_sessao($user);
        // Se precisa trocar senha, vai para tela de troca
        if (!empty($user['precisa_trocar_senha'])) {
            header('Location: trocar_senha.php');
            exit;
        }
        // Funcionário comum sempre vai para o portal /me/ (nunca para o painel,
        // mesmo que o ?back aponte para uma página do admin). Gestor/RH/admin
        // seguem o ?back — inclusive ../me/ quando vieram do portal.
        if (!pode_acessar_painel($user)) {
            header('Location: ../me/');
            exit;
        }
        header('Location: ' . $back);
        exit;
    }
    $erro = 'E-mail ou senha incorretos';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<title>Entrar · DOT-ON</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="../assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
/* telas de acesso: complementos locais de .login-page/.login-box */
.login-page{padding:max(24px,env(safe-area-inset-top)) 16px max(24px,env(safe-area-inset-bottom))}
.login-box input{min-height:46px;font-size:16px}
.login-box .btn-block{min-height:48px;font-size:15px;margin-top:4px}
.login-box .alert{margin:0 0 16px}
.login-box .alert .ic{margin-top:1px}
.senha-wrap{position:relative;display:block}
.senha-wrap input{padding-right:84px}
.senha-ver{position:absolute;right:4px;top:calc(50% + 3px);transform:translateY(-50%);min-height:38px;padding:0 10px;border:0;background:transparent;color:var(--primary);font:inherit;font-size:13px;font-weight:600;border-radius:var(--r-sm);cursor:pointer}
.senha-ver:hover{background:var(--primary-soft)}
.campo-senha{margin-bottom:18px}
.label-row{display:flex;justify-content:space-between;align-items:baseline;gap:8px}
.login-box .label-row label{margin:0}
.label-row a{font-weight:600;font-size:13px}
.auth-foot{margin-top:22px;padding-top:18px;border-top:1px solid var(--border);display:flex;flex-direction:column;gap:10px;align-items:center;text-align:center;font-size:14px;color:var(--muted)}
.auth-foot .btn{width:100%}
.voltar{display:inline-flex;align-items:center;gap:6px;margin-top:18px;font-size:13.5px;color:var(--muted)}
.voltar .ic{transform:scaleX(-1)}
.auth-wrap{width:100%;max-width:400px;display:flex;flex-direction:column;align-items:center}
</style>
</head>
<body class="login-page">
<div class="auth-wrap">
<main class="login-box">
    <div class="logo-big"><?= icon_logo(30) ?><span>DOT-ON</span></div>
    <h2>Entrar</h2>
    <p class="sub">Funcionários e gestores usam o mesmo acesso. Depois de entrar, cada um vai para a sua tela.</p>

    <?php if ($erro): ?><div class="alert alert-erro" role="alert"><?= icon('alert', 18) ?><span><?= htmlspecialchars($erro) ?>. Confira e tente de novo.</span></div><?php endif; ?>
    <?php if (!empty($_GET['msg']) && $_GET['msg']==='senha_alterada'): ?><div class="alert alert-ok" role="status"><?= icon('check', 18) ?><span>Senha alterada. Entre com a nova senha.</span></div><?php endif; ?>
    <?php if (!empty($_GET['msg']) && $_GET['msg']==='reset_enviado'): ?><div class="alert alert-ok" role="status"><?= icon('mail', 18) ?><span>Enviamos um link para o seu e-mail. Abra-o para criar uma nova senha.</span></div><?php endif; ?>

    <form method="post">
        <label for="email">E-mail
            <input type="email" id="email" name="email" required autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" placeholder="voce@empresa.com.br" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"<?= empty($_POST['email']) ? ' autofocus' : '' ?>>
        </label>
        <div class="campo-senha">
            <div class="label-row"><label for="senha">Senha</label><a href="esqueci_senha.php">Esqueci minha senha</a></div>
            <span class="senha-wrap">
                <input type="password" id="senha" name="senha" required autocomplete="current-password"<?= !empty($_POST['email']) ? ' autofocus' : '' ?>>
                <button type="button" class="senha-ver" aria-controls="senha" aria-pressed="false">Mostrar</button>
            </span>
        </div>
        <button class="btn btn-primary btn-block" type="submit"><span>Entrar</span><?= icon('arrow-right', 18) ?></button>
    </form>

    <div class="auth-foot">
        <span>Sua empresa ainda não usa o DOT-ON?</span>
        <a href="../signup.php" class="btn btn-secondary"><?= icon('rocket', 17) ?><span>Criar conta grátis por 30 dias</span></a>
    </div>
</main>
<a class="voltar" href="../"><?= icon('arrow-right', 15) ?>Voltar ao site</a>
</div>
<script>
document.querySelectorAll('.senha-ver').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.getAttribute('aria-controls'));
        var ver = i.type === 'password';
        i.type = ver ? 'text' : 'password';
        b.textContent = ver ? 'Ocultar' : 'Mostrar';
        b.setAttribute('aria-pressed', ver ? 'true' : 'false');
    });
});
</script>
</body>
</html>
