<?php
/**
 * DOT-ON Mailer - SMTP via fila + biblioteca PHPMailer-like minimalista
 */

require_once __DIR__ . '/db.php';

/**
 * Codifica um nome de exibição (From/To) conforme RFC 2047 quando há
 * caracteres não-ASCII (acentos). Sem isso, os bytes UTF-8 chegam crus
 * no cabeçalho e o cliente de e-mail os lê como Latin-1 → "IntegraÃ§Ã£o".
 * Encoded-word NÃO pode ficar entre aspas; nomes ASCII vão entre aspas.
 */
function mime_display_name($nome) {
    $nome = (string)$nome;
    if (preg_match('/[^\x20-\x7E]/', $nome)) {
        return '=?UTF-8?B?' . base64_encode($nome) . '?=';
    }
    return '"' . str_replace('"', '', $nome) . '"';
}

function smtp_config() {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $st = db()->query("SELECT * FROM dot_smtp_config WHERE ativo=1 ORDER BY id LIMIT 1");
    $cfg = $st->fetch();
    return $cfg ?: null;
}

/**
 * Coloca e-mail na fila (envio em background ou imediato)
 */
function email_enfileirar($para_email, $para_nome, $assunto, $html, $texto = '', $empresa_id = null) {
    $st = db()->prepare("INSERT INTO dot_email_fila (empresa_id, para_email, para_nome, assunto, corpo_html, corpo_texto) VALUES (?,?,?,?,?,?)");
    $st->execute([$empresa_id, $para_email, $para_nome, $assunto, $html, $texto]);
    return (int)db()->lastInsertId();
}

/**
 * Envio direto via SMTP (síncrono)
 * Implementação SMTP RAW para evitar dependências externas
 */
function email_enviar_smtp($para_email, $para_nome, $assunto, $html, $texto = '') {
    $cfg = smtp_config();
    if (!$cfg) return [false, 'SMTP não configurado'];

    $host = $cfg['host'];
    $port = (int)$cfg['port'];
    $enc  = $cfg['encryption'];
    $user = $cfg['username'];
    $pass = $cfg['password'];
    $from_email = $cfg['from_email'];
    $from_name  = $cfg['from_name'];

    $prefix = ($enc === 'ssl') ? 'ssl://' : '';
    $errno = 0; $errstr = '';
    $sock = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, 15);
    if (!$sock) return [false, "Conexão SMTP falhou: $errstr ($errno)"];

    stream_set_timeout($sock, 30);

    $read = function() use ($sock) {
        $r = '';
        while ($l = fgets($sock, 1024)) {
            $r .= $l;
            if (preg_match('/^\d{3} /', $l)) break;
        }
        return $r;
    };
    $send = function($cmd) use ($sock) { fwrite($sock, $cmd . "\r\n"); };

    $log = [];
    $log[] = $read();
    $send("EHLO " . $host); $log[] = $read();

    if ($enc === 'tls') {
        $send("STARTTLS"); $log[] = $read();
        stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $send("EHLO " . $host); $log[] = $read();
    }

    $send("AUTH LOGIN"); $log[] = $read();
    $send(base64_encode($user)); $log[] = $read();
    $send(base64_encode($pass)); $r = $read(); $log[] = $r;
    if (strpos($r, '235') === false) {
        fclose($sock);
        return [false, "Auth falhou: " . trim($r)];
    }

    $send("MAIL FROM:<$from_email>"); $log[] = $read();
    $send("RCPT TO:<$para_email>"); $r = $read(); $log[] = $r;
    if (strpos($r, '250') === false) {
        fclose($sock);
        return [false, "RCPT TO recusado: " . trim($r)];
    }
    $send("DATA"); $log[] = $read();

    $boundary = 'BND' . md5(uniqid());
    $headers = [
        "From: " . mime_display_name($from_name) . " <$from_email>",
        "To: " . mime_display_name($para_nome) . " <$para_email>",
        "Subject: =?UTF-8?B?" . base64_encode($assunto) . "?=",
        "MIME-Version: 1.0",
        "Content-Type: multipart/alternative; boundary=\"$boundary\"",
        "Date: " . date('r'),
        "Message-ID: <" . uniqid('dot-on.', true) . "@" . $host . ">",
        "X-Mailer: DOT-ON 1.0",
    ];
    $body = implode("\r\n", $headers) . "\r\n\r\n";
    if ($texto) {
        $body .= "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto)) . "\r\n";
    }
    $body .= "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n";
    $body .= "--$boundary--\r\n";
    $body .= ".";

    $send($body); $r = $read(); $log[] = $r;
    $send("QUIT"); $log[] = $read();
    fclose($sock);

    if (strpos($r, '250') !== false) return [true, 'OK'];
    return [false, "DATA recusado: " . trim($r)];
}

/**
 * Processa fila: envia até N e-mails pendentes
 */
function email_processar_fila($limite = 10) {
    $st = db()->prepare("SELECT * FROM dot_email_fila WHERE enviado=0 AND tentativas<5 ORDER BY id LIMIT $limite");
    $st->execute();
    $emails = $st->fetchAll();
    $sucesso = 0; $erro = 0;
    foreach ($emails as $em) {
        [$ok, $msg] = email_enviar_smtp($em['para_email'], $em['para_nome'], $em['assunto'], $em['corpo_html'], $em['corpo_texto'] ?: '');
        if ($ok) {
            db()->prepare("UPDATE dot_email_fila SET enviado=1, enviado_em=NOW() WHERE id=?")->execute([$em['id']]);
            $sucesso++;
        } else {
            db()->prepare("UPDATE dot_email_fila SET tentativas=tentativas+1, erro=? WHERE id=?")->execute([$msg, $em['id']]);
            $erro++;
        }
    }
    return ['sucesso' => $sucesso, 'erro' => $erro];
}

/**
 * Envio imediato + enfileirar como backup
 */
function email_enviar($para_email, $para_nome, $assunto, $html, $texto = '', $empresa_id = null) {
    $id = email_enfileirar($para_email, $para_nome, $assunto, $html, $texto, $empresa_id);
    [$ok, $msg] = email_enviar_smtp($para_email, $para_nome, $assunto, $html, $texto);
    if ($ok) {
        db()->prepare("UPDATE dot_email_fila SET enviado=1, enviado_em=NOW() WHERE id=?")->execute([$id]);
    } else {
        db()->prepare("UPDATE dot_email_fila SET tentativas=1, erro=? WHERE id=?")->execute([$msg, $id]);
    }
    return $ok;
}

/* ============ TEMPLATES ============ */

/** Moldura comum dos e-mails (fundo cinza claro, cartão branco, botão azul; sem gradientes). */
function email_moldura(string $conteudo, string $rodape = 'Ponto eletrônico conforme a Portaria MTP 671/2021'): string {
    return "<!DOCTYPE html><html lang='pt-BR'><head><meta charset='UTF-8'></head>
<body style='margin:0;padding:24px 12px;background:#f6f7f9;font-family:Segoe UI,Arial,sans-serif;color:#1d2433'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='max-width:580px;margin:auto;background:#ffffff;border:1px solid #e6e8ec;border-radius:12px'>
<tr><td style='padding:24px 28px 0'><span style='display:inline-block;width:14px;height:14px;border:4px solid #2457f5;border-radius:50%;vertical-align:-4px'></span>
<strong style='font-size:18px;color:#0c111d;margin-left:6px'>DOT-ON</strong></td></tr>
<tr><td style='padding:8px 28px 28px;line-height:1.6'>$conteudo</td></tr>
<tr><td style='padding:14px 28px;border-top:1px solid #e6e8ec;font-size:12px;color:#6c7483'>$rodape</td></tr>
</table></body></html>";
}

function email_caixa_credenciais(string $email, string $senha_temp): string {
    return "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background:#f4f5f7;border:1px solid #e6e8ec;border-radius:8px;margin:16px 0'>
<tr><td style='padding:14px 18px;font-size:14px'><span style='color:#5b6472'>E-mail</span><br><strong>" . htmlspecialchars($email) . "</strong></td></tr>
<tr><td style='padding:0 18px 14px;font-size:14px'><span style='color:#5b6472'>Senha temporária</span><br><code style='font-family:Consolas,monospace;font-size:15px;background:#ffffff;border:1px solid #d5d9e0;padding:3px 8px;border-radius:6px'>" . htmlspecialchars($senha_temp) . "</code></td></tr></table>";
}

function email_botao(string $url, string $rotulo): string {
    return "<a href='$url' style='display:inline-block;background:#2457f5;color:#ffffff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:600;margin:4px 6px 4px 0'>$rotulo</a>";
}

function email_template_boasvindas_gestor($nome, $empresa, $email, $senha_temp, $url_painel) {
    $assunto = "Bem-vindo ao DOT-ON · $empresa";
    $html = email_moldura("
<h1 style='font-size:22px;margin:16px 0 8px;color:#0c111d'>Bem-vindo(a), " . htmlspecialchars($nome) . "!</h1>
<p style='margin:0'>A empresa <strong>" . htmlspecialchars($empresa) . "</strong> foi cadastrada no DOT-ON. Seus dados de acesso de gestor:</p>
" . email_caixa_credenciais($email, $senha_temp) . "
<p style='margin:0 0 18px'>" . email_botao($url_painel, 'Acessar o painel') . "</p>
<p style='font-size:13px;color:#5b6472;margin:0 0 18px'>No primeiro acesso você vai criar uma nova senha, por segurança.</p>
<h2 style='font-size:16px;color:#0c111d;margin:0 0 6px'>Próximos passos</h2>
<ol style='margin:0;padding-left:20px;color:#1d2433'>
<li>Entre no painel e troque sua senha</li>
<li>Cadastre seus funcionários (ou importe de uma planilha)</li>
<li>Configure horários e jornadas</li>
<li>Cada funcionário recebe um e-mail com o acesso</li>
<li>No escritório, use o agente Windows; em home office, o portal pelo navegador</li>
</ol>
<p style='font-size:13px;color:#5b6472;margin:20px 0 0'>Atendimento: <a href='mailto:robo@syscomai.com.br' style='color:#2457f5'>robo@syscomai.com.br</a></p>");

    $texto = "Bem-vindo ao DOT-ON, $nome!\nEmpresa: $empresa\nE-mail: $email\nSenha temporária: $senha_temp\nAcesse: $url_painel";
    return [$assunto, $html, $texto];
}

function email_template_boasvindas_funcionario($nome, $empresa, $email, $senha_temp, $url_download_exe, $url_painel) {
    $assunto = "DOT-ON · Acesso ao Registro de Ponto · $empresa";
    // Funcionário entra pelo portal (/me), que leva ao login e volta para o portal.
    $url_portal = str_replace('/admin/login.php', '/me/login.php', $url_painel);
    $html = email_moldura("
<h1 style='font-size:22px;margin:16px 0 8px;color:#0c111d'>Olá, " . htmlspecialchars($nome) . "!</h1>
<p style='margin:0'>A <strong>" . htmlspecialchars($empresa) . "</strong> adotou o <strong>DOT-ON</strong> para o registro de ponto eletrônico. Seus dados de acesso:</p>
" . email_caixa_credenciais($email, $senha_temp) . "
<h2 style='font-size:16px;color:#0c111d;margin:22px 0 6px'>Em home office ou pelo celular</h2>
<p style='margin:0 0 10px'>Entre pelo navegador com o seu e-mail e a senha acima. A batida pelo navegador pede a sua localização.</p>
<p style='margin:0 0 4px'>" . email_botao($url_portal, 'Bater ponto pelo navegador') . "</p>
<h2 style='font-size:16px;color:#0c111d;margin:22px 0 6px'>No computador do trabalho (Windows)</h2>
<ol style='margin:0 0 10px;padding-left:20px'>
<li><strong>Baixe</strong> o <a href='$url_download_exe' style='color:#2457f5'>DOT-ON-Agent.exe</a> (60 MB)</li>
<li><strong>Execute</strong> o arquivo. Se o Windows pedir confirmação, clique em \"Mais informações\" e depois em \"Executar assim mesmo\"</li>
<li><strong>Entre</strong> com seu e-mail e a senha temporária. No primeiro acesso você cria uma nova senha</li>
</ol>
<p style='margin:0 0 10px'>Depois disso, o DOT-ON fica perto do relógio do Windows: clique com o botão direito e escolha Entrada, Saída para intervalo, Retorno do intervalo ou Saída.</p>
<p style='margin:0'><a href='$url_download_exe' style='display:inline-block;background:#ffffff;color:#2457f5;border:1px solid #d5d9e0;padding:11px 20px;border-radius:8px;text-decoration:none;font-weight:600'>Baixar o agente Windows</a></p>
<p style='font-size:13px;color:#5b6472;margin:22px 0 0'>Em caso de dúvida, fale com o seu gestor.</p>");
    $texto = "Olá, $nome!\nSua empresa $empresa adotou o DOT-ON.\n\nE-mail: $email\nSenha temporária: $senha_temp\nPelo navegador: $url_portal\nAgente Windows: $url_download_exe";
    return [$assunto, $html, $texto];
}
