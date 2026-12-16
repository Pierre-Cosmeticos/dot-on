<?php
/**
 * Entrada do app (/app/) - DOT-ON SaaS
 * Ponto de acesso rápido: funcionário bate ponto, gestor entra no painel,
 * empresa nova cria conta, qualquer pessoa valida um comprovante.
 * A página comercial completa fica na raiz do site (../).
 */
require_once __DIR__ . '/includes/icons.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<title>DOT-ON · Ponto eletrônico para escritório e home office</title>
<meta name="description" content="Acesse o DOT-ON: bata o ponto pelo celular ou computador, entre no painel do gestor, valide um comprovante ou crie a conta da sua empresa com 30 dias grátis.">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="assets/css/style.css">
<style>
body{background:var(--bg);min-height:100vh;min-height:100dvh;
    display:flex;flex-direction:column;padding:max(20px,env(safe-area-inset-top)) 16px max(24px,env(safe-area-inset-bottom))}
.wrap{width:100%;max-width:560px;margin:auto}
.marca{display:inline-flex;align-items:center;gap:10px;font-weight:600;font-size:21px;letter-spacing:-.025em;color:var(--heading)}
.marca:hover{text-decoration:none}
h1{font-size:32px;font-weight:600;letter-spacing:-.035em;line-height:1.1;margin-top:28px}
.lead{color:var(--muted);font-size:16px;margin-top:10px;max-width:46ch}
.acessos{list-style:none;margin-top:28px;background:var(--card);border:1px solid var(--border);border-radius:var(--r-xl);box-shadow:var(--shadow-lg);overflow:hidden}
.acessos li + li{border-top:1px solid var(--border)}
.acessos a{display:grid;grid-template-columns:44px 1fr 20px;align-items:center;gap:14px;padding:16px 18px;min-height:76px;color:var(--text);transition:background-color .12s}
.acessos a:hover{background:var(--subtle);text-decoration:none}
.acessos a:hover .seta{transform:translateX(2px);color:var(--primary)}
.acessos .ic-wrap{width:44px;height:44px;border-radius:var(--r-md);display:grid;place-items:center;background:var(--subtle);color:var(--muted);border:1px solid var(--border)}
.acessos strong{display:block;font-size:16px;font-weight:600;color:var(--heading);letter-spacing:-.01em}
.acessos small{display:block;font-size:13.5px;color:var(--muted);margin-top:2px}
.acessos .seta{color:var(--faint);transition:transform .15s var(--ease-out),color .15s}
.acessos .principal .ic-wrap{background:var(--primary);color:var(--on-primary);border-color:var(--primary)}
.acessos .selo .ic-wrap{color:var(--stamp);background:var(--stamp-soft);border-color:transparent}
.links{display:flex;flex-wrap:wrap;justify-content:center;gap:4px 18px;margin-top:22px;font-size:14px}
.links a{color:var(--muted);min-height:44px;display:inline-flex;align-items:center;gap:6px}
.links a:hover{color:var(--primary)}
.rodape{text-align:center;color:var(--muted);font-size:12.5px;margin-top:8px}
@media (max-width:480px){
    h1{font-size:27px;margin-top:22px}
    .acessos a{padding:14px 14px;gap:12px}
}
</style>
</head>
<body>
<main class="wrap">
    <a class="marca" href="../"><?= icon_logo(32) ?><span>DOT-ON</span></a>
    <h1>Ponto eletrônico para quem está no escritório e em casa</h1>
    <p class="lead">O funcionário bate o ponto pelo celular ou pelo computador. O gestor acompanha, aprova e exporta, tudo conforme a Portaria MTP 671/2021.</p>

    <ul class="acessos">
        <li class="principal"><a href="me/">
            <span class="ic-wrap"><?= icon('clock', 22) ?></span>
            <span><strong>Bater meu ponto</strong><small>Para funcionários: registre entrada, intervalo e saída</small></span>
            <span class="seta"><?= icon('arrow-right', 18) ?></span>
        </a></li>
        <li><a href="admin/login.php">
            <span class="ic-wrap"><?= icon('dashboard', 20) ?></span>
            <span><strong>Entrar no painel</strong><small>Para gestores e RH: equipe, espelho, aprovações</small></span>
            <span class="seta"><?= icon('arrow-right', 18) ?></span>
        </a></li>
        <li><a href="signup.php">
            <span class="ic-wrap"><?= icon('rocket', 20) ?></span>
            <span><strong>Criar conta para a minha empresa</strong><small>30 dias grátis, sem cartão de crédito</small></span>
            <span class="seta"><?= icon('arrow-right', 18) ?></span>
        </a></li>
        <li class="selo"><a href="validar.php">
            <span class="ic-wrap"><?= icon('shield', 20) ?></span>
            <span><strong>Validar um comprovante</strong><small>Confira se um registro de ponto é autêntico</small></span>
            <span class="seta"><?= icon('arrow-right', 18) ?></span>
        </a></li>
    </ul>

    <nav class="links" aria-label="Mais links">
        <a href="../">Conheça o DOT-ON</a>
        <a href="downloads/DOT-ON-Agent.exe"><?= icon('downloads', 16) ?>Agente para Windows</a>
        <a href="mailto:robo@syscomai.com.br"><?= icon('mail', 16) ?>Contato</a>
    </nav>
    <p class="rodape">© <?= date('Y') ?> SyscomAI · dot-on.com.br</p>
</main>
</body>
</html>
