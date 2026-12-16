<?php
/**
 * DOT-ON · Comunicado por e-mail das novidades de design/usabilidade
 * ------------------------------------------------------------------
 * Complementa o aviso que já aparece dentro do sistema (app/includes/novidades.php).
 * SÓ RODA PELA LINHA DE COMANDO e, por padrão, NÃO ENVIA NADA (simulação):
 *
 *   php app/cron/comunicado_novidades.php                      # simula: lista quantos receberiam
 *   php app/cron/comunicado_novidades.php --enviar             # envia aos gestores (admin/rh/gestor)
 *   php app/cron/comunicado_novidades.php --enviar --todos     # envia também aos funcionários
 *   php app/cron/comunicado_novidades.php --enviar --limite=50 # envia em lotes
 *
 * Idempotente: grava quem já recebeu em app/logs/comunicado_<versao>.log e não repete.
 */
if (php_sapi_name() !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/novidades.php';
$cfg = require __DIR__ . '/../config/app.php';

$args    = array_slice($argv, 1);
$enviar  = in_array('--enviar', $args, true);
$todos   = in_array('--todos', $args, true);
$limite  = 0;
foreach ($args as $a) if (preg_match('/^--limite=(\d+)$/', $a, $m)) $limite = (int)$m[1];

$base    = rtrim($cfg['base_url'] ?? 'https://dot-on.com.br/app', '/');
$logFile = __DIR__ . '/../logs/comunicado_' . NOVIDADES_VERSAO . '.log';
$jaEnviados = is_file($logFile) ? array_flip(array_map('trim', file($logFile))) : [];

$perfis = $todos ? "('admin','rh','gestor','funcionario')" : "('admin','rh','gestor')";
$rows = db()->query("SELECT u.id, u.nome_completo, u.email, u.perfil, u.empresa_id,
        COALESCE(NULLIF(e.nome_fantasia,''), e.razao_social) AS empresa
    FROM dot_usuarios u JOIN dot_empresas e ON e.id = u.empresa_id
    WHERE u.ativo = 1 AND e.ativo = 1 AND u.perfil IN $perfis AND u.email LIKE '%@%'
    ORDER BY u.empresa_id, u.id")->fetchAll();

$pendentes = array_values(array_filter($rows, fn($r) => !isset($jaEnviados[strtolower($r['email'])])));
if ($limite > 0) $pendentes = array_slice($pendentes, 0, $limite);

function comunicado_email(array $u, string $base): array {
    $gestor = $u['perfil'] !== 'funcionario';
    $itens  = novidades_itens($gestor ? 'gestor' : 'funcionario');
    $url    = $gestor ? "$base/admin/novidades.php" : "$base/me/";
    $nome   = htmlspecialchars(explode(' ', trim($u['nome_completo']))[0]);
    $assunto = 'O DOT-ON está de cara nova';
    $li = '';
    $txt = '';
    foreach ($itens as [, $t, $d]) {
        $li  .= "<tr><td style='padding:12px 0;border-bottom:1px solid #e6e8ec'><strong style='color:#0c111d'>" . htmlspecialchars($t) . "</strong><br><span style='color:#5b6472;font-size:14px'>" . htmlspecialchars($d) . "</span></td></tr>";
        $txt .= "- $t: $d\n";
    }
    $html = "<!DOCTYPE html><html lang='pt-BR'><head><meta charset='UTF-8'></head>
<body style='margin:0;padding:24px 12px;background:#f6f7f9;font-family:Segoe UI,Arial,sans-serif;color:#1d2433'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='max-width:560px;margin:auto;background:#ffffff;border:1px solid #e6e8ec;border-radius:12px'>
<tr><td style='padding:28px 28px 8px'>
  <div style='font-weight:600;font-size:18px;color:#0c111d'>DOT-ON</div>
  <h1 style='font-size:22px;margin:18px 0 8px;color:#0c111d'>Olá, $nome. O DOT-ON está de cara nova.</h1>
  <p style='margin:0;color:#5b6472;line-height:1.6'>Redesenhamos o sistema para deixar o dia a dia mais rápido. Nada mudou nas batidas, nos dados nem nas regras de " . htmlspecialchars($u['empresa']) . ": só a forma de ver e usar.</p>
</td></tr>
<tr><td style='padding:8px 28px'><table role='presentation' width='100%' cellspacing='0' cellpadding='0'>$li</table></td></tr>
<tr><td style='padding:20px 28px 28px'>
  <a href='$url' style='display:inline-block;background:#2457f5;color:#ffffff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:600'>Ver o novo DOT-ON</a>
  <p style='font-size:12px;color:#6c7483;margin:22px 0 0'>Você recebe este aviso porque tem acesso ao DOT-ON. Ponto eletrônico conforme a Portaria MTP 671/2021.</p>
</td></tr></table></body></html>";
    $texto = "Olá, $nome. O DOT-ON está de cara nova.\n\nNada mudou nas batidas, nos dados nem nas regras: só a forma de ver e usar.\n\n$txt\nVeja: $url\n";
    return [$assunto, $html, $texto];
}

$porPerfil = array_count_values(array_column($pendentes, 'perfil'));
fwrite(STDOUT, sprintf("Comunicado %s · %d destinatário(s) pendente(s) %s · já enviados antes: %d\n",
    NOVIDADES_VERSAO, count($pendentes), json_encode($porPerfil), count($jaEnviados)));

if (!$enviar) {
    fwrite(STDOUT, "SIMULAÇÃO: nada foi enviado. Rode com --enviar para disparar.\n");
    exit(0);
}

$ok = $falha = 0;
foreach ($pendentes as $u) {
    [$assunto, $html, $texto] = comunicado_email($u, $base);
    if (email_enviar($u['email'], $u['nome_completo'], $assunto, $html, $texto, (int)$u['empresa_id'])) {
        file_put_contents($logFile, strtolower($u['email']) . "\n", FILE_APPEND | LOCK_EX);
        $ok++;
    } else {
        $falha++;
    }
    usleep(200000); // não sobrecarrega o SMTP
}
fwrite(STDOUT, "Enviados: $ok · falhas: $falha (falhas ficam na fila dot_email_fila e podem ser reenviadas rodando de novo)\n");
