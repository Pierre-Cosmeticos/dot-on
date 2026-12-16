<?php
/**
 * Servidor de comprovantes (gated).
 * Acesso permitido a:
 *   - admin / gestor / rh da MESMA empresa (sessão web)
 *   - o próprio funcionário dono da solicitação (via ?token=api_token)
 * Os arquivos ficam fora do alcance direto (uploads/.htaccess Require all denied).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/justificativas.php';

/** Página de erro curta, no visual do sistema (mesmo status HTTP e mensagem de antes). */
function anexo_erro(int $status, string $msg, string $dica): void {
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

$id = (int)($_GET['id'] ?? 0);
if (!$id) anexo_erro(400, 'Requisição inválida.', 'O link do comprovante está incompleto. Abra-o de novo pela solicitação.');

// Quem está pedindo?
$empresa_id = null; $usuario_id = null; $perfil = null;

$token = $_GET['token'] ?? null;
if ($token) {
    $u = autenticar_token($token);
    if ($u) { $empresa_id = (int)$u['empresa_id']; $usuario_id = (int)$u['id']; $perfil = $u['perfil']; }
} else {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (!empty($_SESSION['dot_user'])) {
        $s = $_SESSION['dot_user'];
        $empresa_id = (int)$s['empresa_id']; $usuario_id = (int)$s['id']; $perfil = $s['perfil'];
    }
}

if (!$empresa_id) anexo_erro(401, 'Não autenticado.', 'Entre no DOT-ON e abra o comprovante de novo.');

jus_garantir_schema();
$st = db()->prepare("SELECT usuario_id, empresa_id, anexo_arquivo, anexo_nome_original, anexo_mime
                     FROM dot_justificativas WHERE id=? LIMIT 1");
$st->execute([$id]);
$j = $st->fetch();

if (!$j || (int)$j['empresa_id'] !== $empresa_id) anexo_erro(404, 'Comprovante não encontrado.', 'A solicitação pode ter sido removida ou pertence a outra empresa.');
if (!$j['anexo_arquivo']) anexo_erro(404, 'Esta solicitação não possui comprovante.', 'O funcionário enviou o pedido sem anexar arquivo.');

$gestor = in_array($perfil, ['admin','gestor','rh'], true);
$dono   = ((int)$j['usuario_id'] === $usuario_id);
if (!$gestor && !$dono) anexo_erro(403, 'Acesso negado.', 'Só o funcionário que enviou e os gestores da empresa podem ver este comprovante.');

// Impede path traversal: usa só o basename do nome guardado
$arquivo = basename($j['anexo_arquivo']);
$caminho = jus_dir_uploads() . '/' . $arquivo;
if (!is_file($caminho)) anexo_erro(404, 'Arquivo ausente no servidor.', 'O arquivo não foi encontrado no armazenamento. Peça ao funcionário para reenviar o comprovante.');

$mime = $j['anexo_mime'] ?: 'application/octet-stream';
$nome = $j['anexo_nome_original'] ?: $arquivo;

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $nome) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, no-store');
readfile($caminho);
