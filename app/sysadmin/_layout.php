<?php
/**
 * Layout do painel Super Admin SyscomAI
 * Mesmo design system do painel do gestor (app/assets/css/style.css), com o
 * selo "SuperAdmin" sob a marca. Páginas definem $titulo, $pagina e,
 * opcionalmente, $subtitulo, $acoes_topo (HTML à direita do título) e
 * $cabecalho_proprio = true (a página desenha o próprio .page-head).
 */
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

// Exige super_admin
function requer_super_admin() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $u = $_SESSION['dot_user'] ?? null;
    if (!$u || $u['perfil'] !== 'super_admin') {
        header('Location: login.php');
        exit;
    }
    return $u;
}

function sysadmin_log($acao, $empresa_id = null, $detalhes = []) {
    $u = $_SESSION['dot_user'] ?? null;
    if (!$u) return;
    db()->prepare("INSERT INTO dot_sysadmin_log (super_admin_id, acao, empresa_id, detalhes, ip) VALUES (?,?,?,?,?)")
        ->execute([$u['id'], $acao, $empresa_id, json_encode($detalhes), $_SERVER['REMOTE_ADDR'] ?? '']);
}

$sa = requer_super_admin();
$pagina = $pagina ?? 'dashboard';
$titulo = $titulo ?? 'Super Admin SyscomAI';

// Menu agrupado: grupo => [[slug, arquivo, ícone, rótulo], ...]
$sa_nav = [
    '' => [
        ['dashboard',    'index.php',        'dashboard',    'Visão geral'],
    ],
    'Clientes' => [
        ['empresas',     'empresas.php',     'empresa',      'Empresas'],
        ['usuarios',     'usuarios.php',     'funcionarios', 'Usuários'],
        ['metricas',     'metricas.php',     'relatorios',   'Métricas'],
    ],
    'Receita' => [
        ['faturamento',  'faturamento.php',  'wallet',       'Faturamento'],
        ['planos',       'planos.php',       'layout',       'Plano e preço'],
    ],
    'Sistema' => [
        ['instaladores', 'instaladores.php', 'downloads',    'Instaladores'],
        ['smtp',         'smtp.php',         'mail',         'E-mail (SMTP)'],
        ['auditoria',    'auditoria.php',    'auditoria',    'Auditoria'],
    ],
];
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($titulo) ?> · SuperAdmin DOT-ON</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%236941c6'/></svg>">
<link rel="preload" href="../assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
/* Complementos só do SuperAdmin (tokens do design system; nada de cor solta). */
.sidebar .sa-head{display:flex;flex-direction:column}
.sidebar .sa-stamp{margin:-8px 0 12px 22px;align-self:flex-start}
.cards .card .sub{color:var(--muted);font-size:12.5px;margin-top:4px}
.card .card-ic .lbl{margin:0}
.page-acoes{display:flex;gap:8px;flex-wrap:wrap}
.tbl-wrap{position:relative} /* contém o .sr-only dos cabeçalhos: sem isso ele escapa da rolagem e alarga a página no celular */
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.empty-state .ic{color:var(--faint)}
.empty-state p{max-width:52ch;margin:0 auto}
.tbl.kv th{width:210px;font-size:13px;font-weight:600;border-bottom:1px solid var(--border);white-space:normal;vertical-align:top}
.tbl.kv tr:last-child th{border-bottom:none}
.tbl .sec{color:var(--muted);font-size:12.5px}
.tbl td.t{white-space:nowrap}
.tbl td.acoes{white-space:nowrap;text-align:right}
.row-acoes{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.row-acoes form{display:flex;gap:8px;align-items:center;margin:0}
.row-acoes.nowrap{gap:8px;flex-wrap:nowrap}
.tbl tbody tr.destaque{background:var(--primary-soft)}
.panel .lead{color:var(--muted);line-height:1.65;margin-bottom:14px;max-width:75ch}
.panel .nota{color:var(--muted);font-size:13px;line-height:1.6;margin-top:12px;max-width:80ch}
.panel ul.lista,.panel ol.lista{margin:0 0 4px 20px;line-height:1.75;color:var(--text)}
.panel ul.lista li,.panel ol.lista li{padding-left:2px}
.zona-perigo{margin-top:18px;padding:16px;border:1px solid color-mix(in srgb,var(--danger) 35%,transparent);background:color-mix(in srgb,var(--danger-soft) 45%,var(--card));border-radius:var(--r-md)}
.zona-perigo h3{color:var(--danger);font-size:15px;display:flex;align-items:center;gap:6px;margin-bottom:6px}
.zona-perigo p{color:var(--muted);font-size:13.5px;margin-bottom:12px}
.code-pill{font-family:var(--font-mono);font-size:13px;background:var(--code-bg);padding:2px 8px;border-radius:var(--r-sm);word-break:break-all}
.det{font-family:var(--font-mono);font-size:12px;color:var(--muted);word-break:break-word;max-width:420px}
@media(max-width:600px){
    .cfg-row{flex-direction:column;align-items:stretch;gap:8px}
    .cfg-row input,.cfg-row select{width:100% !important}
    .tbl.kv th{width:38%}
}
</style>
</head>
<body class="admin-body">
<input type="checkbox" id="nav-toggle" class="nav-toggle">
<label for="nav-toggle" class="nav-burger" aria-label="Menu">
    <span></span><span></span><span></span>
</label>
<aside class="sidebar">
    <div class="sa-head">
        <div class="brand"><?= icon_logo(30) ?><span>DOT-ON</span></div>
        <span class="stamp sa-stamp" title="Área restrita da equipe SyscomAI"><?= icon('shield', 13) ?>SuperAdmin</span>
    </div>
    <nav aria-label="Menu do SuperAdmin">
        <?php foreach ($sa_nav as $grupo => $itens): ?>
            <?php if ($grupo !== ''): ?><div class="nav-group"><?= $grupo ?></div><?php endif; ?>
            <?php foreach ($itens as [$slug, $arquivo, $ic, $rotulo]): ?>
            <a href="<?= $arquivo ?>" class="<?= $pagina === $slug ? 'active' : '' ?>"<?= $pagina === $slug ? ' aria-current="page"' : '' ?>>
                <?= icon($ic, 18) ?><span class="nav-label"><?= $rotulo ?></span>
            </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="theme-row">
        <span class="theme-lbl"><?= icon('moon', 16) ?><span>Modo escuro</span></span>
        <label class="switch">
            <input type="checkbox" id="theme-switch" aria-label="Modo escuro">
            <span class="slider"></span>
        </label>
    </div>
    <div class="userbox">
        <?php $ini = mb_strtoupper(mb_substr(trim($sa['nome_completo'] ?? 'S'), 0, 1)); ?>
        <span class="avatar" aria-hidden="true"><?= htmlspecialchars($ini) ?></span>
        <div class="u-info">
            <strong><?= htmlspecialchars($sa['nome_completo'] ?? 'SysAdmin') ?></strong>
            <small>Super admin</small>
        </div>
        <a class="logout" href="logout.php" title="Sair" aria-label="Sair"><?= icon('logout', 17) ?></a>
    </div>
</aside>
<script>
(function(){
    var sw = document.getElementById('theme-switch');
    if (!sw) return;
    sw.checked = document.documentElement.getAttribute('data-theme') === 'dark';
    sw.addEventListener('change', function(){
        if (sw.checked) { document.documentElement.setAttribute('data-theme','dark'); }
        else { document.documentElement.removeAttribute('data-theme'); }
        try { localStorage.setItem('dot-theme', sw.checked ? 'dark' : 'light'); } catch(e){}
    });
})();
</script>
<main class="content">
<?php if (empty($cabecalho_proprio)): ?>
    <div class="page-head">
        <div>
            <h1><?= htmlspecialchars($titulo) ?></h1>
            <?php if (!empty($subtitulo)): ?><p class="page-sub"><?= htmlspecialchars($subtitulo) ?></p><?php endif; ?>
        </div>
        <?php if (!empty($acoes_topo)) echo $acoes_topo; ?>
    </div>
<?php endif; ?>
