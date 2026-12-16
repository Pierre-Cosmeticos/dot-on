<?php
/**
 * Tela obrigatória de troca de senha no 1º login
 */
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

$user = requer_login(true); // permite acessar nesta tela mesmo com flag

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $senha_atual = $_POST['senha_atual'] ?? '';
    $nova = $_POST['nova_senha'] ?? '';
    $conf = $_POST['confirma_senha'] ?? '';

    // Busca senha hash atual
    $st = db()->prepare("SELECT senha_hash FROM dot_usuarios WHERE id = ?");
    $st->execute([$user['id']]);
    $row = $st->fetch();

    if (!password_verify($senha_atual, $row['senha_hash'])) {
        $erro = 'Senha atual incorreta';
    } elseif (strlen($nova) < 8) {
        $erro = 'A nova senha precisa ter no mínimo 8 caracteres';
    } elseif ($nova !== $conf) {
        $erro = 'As senhas não coincidem';
    } elseif ($nova === $senha_atual) {
        $erro = 'A nova senha deve ser diferente da atual';
    } else {
        trocar_senha_usuario($user['id'], $nova);
        $_SESSION['dot_user']['precisa_trocar_senha'] = 0;
        header('Location: ' . destino_pos_login($user) . '?msg=senha_trocada');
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
<title>Trocar senha · DOT-ON</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="../assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
/* telas de acesso: complementos locais de .login-page/.login-box */
.login-page{padding:max(24px,env(safe-area-inset-top)) 16px max(24px,env(safe-area-inset-bottom))}
.auth-wrap{width:100%;max-width:420px;display:flex;flex-direction:column;align-items:center}
.login-box{max-width:none}
.login-box input{min-height:46px;font-size:16px}
.login-box .btn-block{min-height:48px;font-size:15px;margin-top:4px}
.login-box .alert{margin:0 0 16px}
.login-box .alert .ic{margin-top:1px}
.login-box label small{display:block;font-weight:400;color:var(--muted);margin-top:6px;font-size:12.5px}
.voltar{display:inline-flex;align-items:center;gap:6px;margin-top:18px;font-size:13.5px;color:var(--muted);min-height:44px}
.voltar .ic{transform:scaleX(-1)}
.requisitos{list-style:none;margin:-4px 0 16px;display:grid;gap:4px;font-size:13px;color:var(--muted)}
.requisitos li{display:flex;align-items:center;gap:8px;transition:color .15s}
.requisitos li::before{content:"";width:14px;height:14px;border-radius:50%;border:1.5px solid var(--border-strong);flex-shrink:0;box-sizing:border-box;transition:background-color .15s,border-color .15s}
.requisitos li.ok{color:var(--success)}
.requisitos li.ok::before{background:var(--success);border-color:var(--success);box-shadow:inset 0 0 0 3px var(--card)}
</style>
</head>
<?php $primeiro_acesso = !empty($user['precisa_trocar_senha']); ?>
<body class="login-page">
<div class="auth-wrap">
<main class="login-box">
    <div class="logo-big"><?= icon_logo(30) ?><span>DOT-ON</span></div>
<?php if ($primeiro_acesso): ?>
    <h2>Crie sua senha pessoal</h2>
    <p class="sub">Olá, <strong><?= htmlspecialchars($user['nome_completo']) ?></strong>. Este é o seu primeiro acesso: troque a senha temporária que chegou por e-mail por uma só sua.</p>
<?php else: ?>
    <h2>Trocar senha</h2>
    <p class="sub">Confirme a senha atual e escolha uma nova.</p>
<?php endif; ?>

    <?php if ($erro): ?><div class="alert alert-erro" role="alert"><?= icon('alert', 18) ?><span><?= htmlspecialchars($erro) ?></span></div><?php endif; ?>

    <form method="post" id="form">
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= htmlspecialchars($user['email'] ?? '') ?>" autocomplete="username" hidden aria-hidden="true" tabindex="-1">
        <label for="atual"><?= $primeiro_acesso ? 'Senha temporária (a do e-mail)' : 'Senha atual' ?>
            <input type="password" id="atual" name="senha_atual" required autofocus autocomplete="current-password">
        </label>
        <label for="nova">Nova senha
            <input type="password" name="nova_senha" id="nova" required minlength="8" autocomplete="new-password" aria-describedby="requisitos">
        </label>
        <ul class="requisitos" id="requisitos" aria-live="polite">
            <li id="r_len">Pelo menos 8 caracteres</li>
            <li id="r_num">Pelo menos 1 número</li>
            <li id="r_letra">Pelo menos 1 letra</li>
        </ul>
        <label for="conf">Repita a nova senha
            <input type="password" name="confirma_senha" id="conf" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 18) ?><span>Salvar nova senha</span></button>
    </form>
</main>
<?php if (!$primeiro_acesso): ?>
<a class="voltar" href="<?= htmlspecialchars(destino_pos_login($user)) ?>"><?= icon('arrow-right', 15) ?>Voltar sem trocar</a>
<?php else: ?>
<a class="voltar" href="logout.php"><?= icon('arrow-right', 15) ?>Sair</a>
<?php endif; ?>
</div>

<script>
const nova = document.getElementById('nova');
const r_len = document.getElementById('r_len');
const r_num = document.getElementById('r_num');
const r_letra = document.getElementById('r_letra');
nova.addEventListener('input', () => {
    const v = nova.value;
    r_len.classList.toggle('ok', v.length >= 8);
    r_num.classList.toggle('ok', /\d/.test(v));
    r_letra.classList.toggle('ok', /[a-zA-Z]/.test(v));
});
</script>
</body>
</html>
