<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/tenant.php';
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/billing.php';
require_once __DIR__ . '/../includes/novidades.php';
$user = requer_painel(); // painel só para admin/gestor/rh; funcionário vai para /me/
$empresa = tenant_empresa();
$pagina = $pagina ?? 'dashboard';

// Itens do menu, agrupados por tarefa: grupo => [[slug, arquivo, ícone, rótulo], ...]
$nav_grupos = [
    '' => [
        ['dashboard',      'index.php',         'dashboard',      'Visão geral'],
    ],
    'Ponto' => [
        ['batidas',        'batidas.php',       'batidas',        'Batidas'],
        ['ajuste_ponto',   'ajuste_ponto.php',  'ajuste',         'Ajuste de ponto'],
        ['justificativas', 'justificativas.php','justificativas', 'Justificativas'],
        ['extras',         'horas_extras.php',  'extras',         'Horas extras'],
        ['banco_horas',    'banco_horas.php',   'banco_horas',    'Banco de horas'],
    ],
    'Relatórios' => [
        ['espelho',        'espelho.php',       'espelho',        'Espelho de ponto'],
        ['relatorios',     'relatorios.php',    'relatorios',     'Relatórios e AFD/AEJ'],
        ['folha_envio',    'folha_envio.php',   'mail',           'Envio da folha'],
        ['auditoria',      'auditoria.php',     'auditoria',      'Auditoria fiscal'],
    ],
    'Equipe e empresa' => [
        ['funcionarios',   'funcionarios.php',  'funcionarios',   'Funcionários'],
        ['empresa',        'empresa.php',       'empresa',        'Empresa'],
        ['certificado',    'certificado.php',   'certificado',    'Certificado ICP'],
        ['downloads',      'downloads.php',     'downloads',      'Agente Windows'],
    ],
    'Conta' => [
        ['config',         'config.php',        'config',         'Configurações'],
        ['assinatura',     'assinatura.php',    'wallet',         'Assinatura'],
        ['novidades',      'novidades.php',     'sparkles',       'Novidades'],
    ],
];

// Badges de pendências (extras e justificativas)
$badges = ['extras' => 0, 'justificativas' => 0];
try {
    $stmt = db()->prepare("SELECT COUNT(*) FROM dot_horas_extras he
                           JOIN dot_usuarios u ON u.id = he.usuario_id
                           WHERE u.empresa_id = ? AND he.status='pendente' AND he.minutos_solicitados > 0");
    $stmt->execute([$user['empresa_id']]);
    $badges['extras'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) {}
try {
    require_once __DIR__ . '/../includes/justificativas.php';
    $badges['justificativas'] = (int)jus_contar_pendentes((int)$user['empresa_id']);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>DOT-ON · <?= htmlspecialchars($titulo ?? 'Painel') ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<meta name="theme-color" content="#f6f7f9">
<link rel="preload" href="../assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="admin-body">
<input type="checkbox" id="nav-toggle" class="nav-toggle">
<label for="nav-toggle" class="nav-burger" aria-label="Menu">
    <span></span><span></span><span></span>
</label>
<aside class="sidebar">
    <div class="brand"><?= icon_logo(30) ?><span>DOT-ON</span></div>
    <?php if ($empresa): ?>
    <div class="brand-company">
        <span class="lbl">Empresa</span>
        <div class="name"><?= icon('empresa', 15) ?><span><?= htmlspecialchars($empresa['nome_fantasia'] ?: $empresa['razao_social']) ?></span></div>
        <?php if (($empresa['assinatura_status'] ?? 'trial') === 'trial' && $empresa['trial_expira']):
            $dias = max(0, billing_dias_entre(billing_hoje(), substr($empresa['trial_expira'], 0, 10)));
        ?>
        <div class="trial"><?= icon('clock', 13) ?><?= round($dias) ?> dias de teste grátis</div>
        <div class="trial-bar" aria-hidden="true"><i style="width:<?= max(4, min(100, round($dias / 30 * 100))) ?>%"></i></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <nav aria-label="Menu principal">
        <?php foreach ($nav_grupos as $grupo => $itens): ?>
            <?php if ($grupo !== ''): ?><div class="nav-group"><?= $grupo ?></div><?php endif; ?>
            <?php foreach ($itens as [$slug, $arquivo, $ic, $rotulo]):
                $b = $badges[$slug] ?? 0; ?>
            <a href="<?= $arquivo ?>" class="<?= $pagina === $slug ? 'active' : '' ?>"<?= $pagina === $slug ? ' aria-current="page"' : '' ?>>
                <?= icon($ic, 18) ?><span class="nav-label"><?= $rotulo ?></span>
                <?php if ($b > 0): ?><span class="badge" title="<?= $b ?> pendente(s)"><?= $b ?></span><?php endif; ?>
                <?php if ($slug === 'novidades'): ?><span class="new-dot" data-wn-dot hidden></span><?php endif; ?>
            </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="theme-row">
        <span class="theme-lbl"><?= icon('moon', 16) ?><span>Modo escuro</span></span>
        <label class="switch">
            <input type="checkbox" id="theme-switch">
            <span class="slider"></span>
        </label>
    </div>
    <div class="userbox">
        <?php $ini = mb_strtoupper(mb_substr(trim($user['nome_completo']), 0, 1)); ?>
        <span class="avatar" aria-hidden="true"><?= htmlspecialchars($ini) ?></span>
        <div class="u-info">
            <strong><?= htmlspecialchars($user['nome_completo']) ?></strong>
            <small><?= htmlspecialchars($user['perfil']) ?></small>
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
    <div class="page-head">
        <div>
            <h1><?= htmlspecialchars($titulo ?? 'Painel') ?></h1>
            <?php if (!empty($subtitulo)): ?><p class="page-sub"><?= htmlspecialchars($subtitulo) ?></p><?php endif; ?>
        </div>
        <?php if (!empty($acoes_topo)) echo $acoes_topo; ?>
    </div>
<?php
// ---------------------------------------------------------------------------
// GATING DE FATURAMENTO
// Bloqueio RÍGIDO do painel quando a mensalidade estoura a carência (10 dias
// após o vencimento). A página de assinatura fica sempre acessível para o
// admin/rh conseguir pagar e reativar. O ponto do funcionário (portal /me e a
// API de batidas) NÃO é bloqueado — registro de ponto é obrigação legal.
// Antes do bloqueio, os admins são avisados com contagem regressiva.
// ---------------------------------------------------------------------------
$pg = $pagina ?? '';
// Falha no faturamento (ex.: banco sem permissão de DDL) NUNCA derruba o painel:
// registra no log e libera o acesso (fail-open).
try {
    $situacao_billing = $empresa ? billing_situacao($empresa) : ['liberado' => true, 'motivo' => null, 'dias_ate_bloqueio' => null];
} catch (Throwable $e) {
    error_log('DOT-ON billing gating: ' . $e->getMessage());
    $situacao_billing = ['liberado' => true, 'motivo' => null, 'dias_ate_bloqueio' => null];
}
if ($empresa && $pg !== 'assinatura' && !$situacao_billing['liberado']) {
    $pode_pagar = in_array($user['perfil'] ?? '', ['admin','rh'], true);
    $textos_bloqueio = [
        'trial_expirado' => ['Seu período de teste terminou',
            'O teste grátis do DOT-ON chegou ao fim. Assine para continuar usando o painel — leva menos de um minuto.'],
        'cancelada'      => ['Assinatura cancelada',
            'Sua assinatura foi cancelada e o período pago terminou. Assine novamente para voltar a usar o painel.'],
        'inadimplente'   => ['Acesso suspenso: mensalidade em atraso',
            'O período de carência da sua assinatura terminou e o acesso ao painel foi temporariamente suspenso. Assim que o pagamento for confirmado, tudo volta ao normal automaticamente.'],
    ];
    [$tit_bloq, $txt_bloq] = $textos_bloqueio[$situacao_billing['motivo']] ?? $textos_bloqueio['inadimplente'];
?>
    <div class="panel" style="max-width:640px">
        <h2><?= icon('certificado', 18) ?><?= $tit_bloq ?></h2>
        <p style="line-height:1.7;color:var(--muted)">
            <?= $txt_bloq ?> Seus dados e as batidas dos funcionários continuam
            registrados normalmente.
        </p>
        <?php if ($pode_pagar): ?>
            <a href="assinatura.php" class="btn btn-primary" style="margin-top:16px;"><?= $situacao_billing['motivo'] === 'inadimplente' ? 'Regularizar assinatura' : 'Assinar agora' ?></a>
        <?php else: ?>
            <p style="margin-top:8px;font-weight:600;">Peça ao administrador da conta para regularizar a assinatura.</p>
        <?php endif; ?>
    </div>
    </main></body></html>
<?php
    exit; // não renderiza o conteúdo da página bloqueada
}

// Aviso de assinatura (usa só dados já carregados de $empresa — sem query extra).
if ($empresa && $pg !== 'assinatura') {
    $ass_status = $empresa['assinatura_status'] ?? 'trial';
    $aviso = null;
    $faltam = $situacao_billing['dias_ate_bloqueio'];
    if ($ass_status === 'overdue') {
        // Ainda dentro da carência: avisa com quantos dias faltam para o bloqueio.
        $quando = ($faltam !== null && $faltam > 0)
            ? "Regularize em até {$faltam} dia(s) para não perder o acesso."
            : 'Regularize hoje para não perder o acesso.';
        $aviso = ['erro', 'alert', "Sua mensalidade está em atraso. {$quando}"];
    } elseif ($ass_status === 'pending' && $faltam !== null && $faltam <= 7) {
        $aviso = ['warn', 'clock', "Sua primeira mensalidade ainda não foi paga. Pague para manter o acesso."];
    } elseif ($ass_status === 'trial' && !empty($empresa['trial_expira'])) {
        $d = billing_dias_entre(billing_hoje(), substr($empresa['trial_expira'], 0, 10));
        if ($d <= 7) {
            $txt = $d <= 0 ? 'Seu período de teste terminou.' : "Seu teste grátis termina em {$d} dia(s).";
            $aviso = ['warn', 'clock', "{$txt} Assine para continuar usando o DOT-ON."];
        }
    }
    if ($aviso):
?>
    <div class="notice <?= $aviso[0] ?>" role="status">
        <span style="display:flex;align-items:center"><?= icon($aviso[1], 17) ?><?= $aviso[2] ?></span>
        <a href="assinatura.php" class="btn btn-primary btn-sm">Ver assinatura</a>
    </div>
<?php endif; }

// Comunicado das novidades (uma vez por navegador; não aparece na própria página de novidades)
if ($pg !== 'novidades') novidades_render('gestor', 'novidades.php');
?>
