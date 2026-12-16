<?php
/**
 * Exibe o CRP (HTML imprimível) de uma batida específica.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/crp.php';

/** Página de erro curta, no visual do sistema (mesmo status HTTP e mensagem de antes). */
function crp_erro(int $status, string $msg, string $dica): void {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    $m = htmlspecialchars($msg); $d = htmlspecialchars($dica);
    echo <<<HTML
<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>DOT-ON · {$m}</title>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css"></head>
<body class="login-page"><main class="login-box" role="alert">
<div class="logo-big"><svg width="28" height="28" viewBox="0 0 32 32" fill="none" aria-hidden="true"><circle cx="16" cy="16" r="12" stroke="var(--primary)" stroke-width="4.5"/><circle cx="16" cy="16" r="5" fill="var(--accent)"/></svg>DOT-ON</div>
<h2>{$m}</h2><p class="sub">{$d}</p>
<button type="button" class="btn btn-secondary btn-block" onclick="if(history.length>1){history.back()}else{window.close()}">Voltar</button>
</main></body></html>
HTML;
    exit;
}
$user = requer_login();

$batida_id = (int)($_GET['id'] ?? 0);
if (!$batida_id) crp_erro(200, 'Batida não informada', 'Abra o comprovante a partir da lista de batidas.');

// Permissão: dono da batida OU admin/RH — sempre da MESMA empresa
$stmt = db()->prepare("SELECT b.usuario_id, u.empresa_id
    FROM dot_batidas b JOIN dot_usuarios u ON u.id=b.usuario_id
    WHERE b.id=?");
$stmt->execute([$batida_id]);
$b = $stmt->fetch();
if (!$b || (int)$b['empresa_id'] !== (int)$user['empresa_id']) {
    crp_erro(404, 'Batida não encontrada', 'O registro não existe ou pertence a outra empresa.');
}
if ((int)$b['usuario_id'] !== (int)$user['id'] && !in_array($user['perfil'], ['admin','rh','gestor'])) {
    crp_erro(403, 'Acesso negado', 'Só o próprio funcionário e os gestores da empresa podem ver este comprovante.');
}

echo crp_html($batida_id);
