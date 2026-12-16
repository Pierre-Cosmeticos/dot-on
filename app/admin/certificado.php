<?php
$titulo = 'Certificado digital'; $pagina = 'certificado';
$subtitulo = 'Certificado ICP-Brasil A1 que assina os arquivos AFD e AEJ entregues à fiscalização (Portaria MTP 671/2021).';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/repp.php';

if (!in_array($user['perfil'], ['admin','rh'])) {
    echo '<div class="alert alert-erro">Só o administrador ou o RH podem gerenciar o certificado digital.</div></main></body></html>'; exit;
}

$msg = ''; $erro = '';
$cert_dir = __DIR__ . '/../config/';
$cert_filename = 'cert_empresa_' . $user['empresa_id'] . '.pfx';

// Toda alteração do certificado exige token CSRF (remover e enviar).
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();

// REMOVER certificado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remover'])) {
    if (file_exists($cert_dir . $cert_filename)) @unlink($cert_dir . $cert_filename);
    db()->prepare("UPDATE dot_empresas SET cert_arquivo=NULL, cert_senha_cifrada=NULL, cert_validade=NULL, cert_subject=NULL WHERE id=?")
        ->execute([$user['empresa_id']]);
    auditar($user['id'], 'cert_removido', 'empresa', $user['empresa_id']);
    $msg = "Certificado removido.";
}

// UPLOAD
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_FILES['pfx']['tmp_name'])) {
    $senha = $_POST['senha'] ?? '';
    if (!$senha) {
        $erro = "Senha do certificado é obrigatória.";
    } else {
        // Move arquivo
        $tmp = $_FILES['pfx']['tmp_name'];
        $size = filesize($tmp);
        if ($size > 2*1024*1024) {
            $erro = "Arquivo .pfx muito grande (limite 2MB).";
        } else {
            // Tenta abrir com a senha
            $pfx_content = file_get_contents($tmp);
            $certs = [];
            if (!openssl_pkcs12_read($pfx_content, $certs, $senha)) {
                $erro = "Falha ao abrir o .pfx. Senha incorreta ou arquivo inválido.";
            } else {
                // Salva no disco
                if (!is_dir($cert_dir)) mkdir($cert_dir, 0700, true);
                $destino = $cert_dir . $cert_filename;
                if (move_uploaded_file($tmp, $destino)) {
                    chmod($destino, 0600);
                    $info = repp_info_certificado($certs['cert']);
                    $senha_cifrada = repp_cifrar($senha, repp_chave_mestra());
                    db()->prepare("UPDATE dot_empresas SET cert_arquivo=?, cert_senha_cifrada=?, cert_validade=?, cert_subject=? WHERE id=?")
                        ->execute([$cert_filename, $senha_cifrada, $info['validade_ate'], substr($info['subject_cn'] ?? '', 0, 255), $user['empresa_id']]);
                    auditar($user['id'], 'cert_instalado', 'empresa', $user['empresa_id'], [
                        'subject' => $info['subject_cn'],
                        'validade' => $info['validade_ate'],
                        'cnpj_cert' => $info['cnpj'],
                    ]);
                    $msg = "Certificado instalado com sucesso. Subject: <code>" . htmlspecialchars($info['subject_cn']) . "</code>";
                } else {
                    $erro = "Falha ao salvar o arquivo no servidor.";
                }
            }
        }
    }
}

$stmt = db()->prepare("SELECT cnpj, cert_arquivo, cert_validade, cert_subject FROM dot_empresas WHERE id=?");
$stmt->execute([$user['empresa_id']]);
$e = $stmt->fetch();
$tem_cert = !empty($e['cert_arquivo']) && file_exists($cert_dir . $e['cert_arquivo']);

$dias_validade = null;
if ($tem_cert && $e['cert_validade']) {
    $dias_validade = (strtotime($e['cert_validade']) - time()) / 86400;
}
?>
<style>
.cert-status{display:flex;flex-wrap:wrap;gap:12px 28px;align-items:flex-start;padding:16px;border:1px solid var(--border);border-radius:var(--r-md);background:var(--subtle);margin:4px 0 16px}
.cert-status .item{min-width:0}
.cert-status .item.largo{flex:1 1 260px}
.cert-status .rot{font-size:12.5px;color:var(--muted);font-weight:600}
.cert-status .val{margin-top:3px;color:var(--heading);font-weight:600;overflow-wrap:anywhere}
.cert-status .val code{background:var(--card)}
.cert-form{display:grid;gap:2px;max-width:520px}
.cert-form .field input{width:100%}
.cert-form input[type=file]{padding:10px;border:1.5px dashed var(--border-strong);border-radius:var(--r-md);background:var(--subtle);font-size:14px;cursor:pointer}
.cert-nota{display:flex;gap:6px;align-items:flex-start;color:var(--muted);font-size:13px;margin:2px 0 14px}
.cert-nota .ic{margin-top:2px}
.cert-sub{margin:22px 0 12px;padding-top:18px;border-top:1px solid var(--border);font-size:15px;display:flex;align-items:center;gap:8px}
.cert-sub .ic{color:var(--muted)}
.cert-lista{margin-left:20px;font-size:14px;line-height:1.75;max-width:80ch}
.cert-lista li::marker{color:var(--faint)}
.cert-intro{color:var(--muted);font-size:14px;margin-bottom:14px;max-width:75ch}
</style>
<?php if ($msg): ?><div class="alert alert-ok"><div><?= $msg ?></div></div><?php endif; ?>
<?php if ($erro): ?><div class="alert alert-erro"><?= htmlspecialchars($erro) ?></div><?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('certificado', 18) ?>Certificado ICP-Brasil (A1)</h2>
        <?php if ($tem_cert && $dias_validade !== null && $dias_validade >= 0): ?><span class="stamp"><?= icon('check', 13) ?>ICP-Brasil</span><?php endif; ?>
    </div>
    <p class="cert-intro">Aceita certificados <code>.pfx</code> ou <code>.p12</code> (formato PKCS#12).</p>

    <?php if ($tem_cert): ?>
        <div class="cert-status">
            <div class="item">
                <div class="rot">Situação</div>
                <div class="val">
                <?php if ($dias_validade === null): ?>
                    <span class="tag tag-aprovada">Instalado</span>
                <?php elseif ($dias_validade < 0): ?>
                    <span class="tag tag-rejeitada">Expirado há <?= abs((int)$dias_validade) ?> dias</span>
                <?php elseif ($dias_validade < 30): ?>
                    <span class="tag tag-pendente">Expira em <?= (int)$dias_validade ?> dias</span>
                <?php else: ?>
                    <span class="tag tag-aprovada">Válido · <?= (int)$dias_validade ?> dias restantes</span>
                <?php endif; ?>
                </div>
            </div>
            <div class="item">
                <div class="rot">Válido até</div>
                <div class="val mono"><?= date('d/m/Y', strtotime($e['cert_validade'])) ?></div>
            </div>
            <div class="item largo">
                <div class="rot">Titular (subject)</div>
                <div class="val"><code><?= htmlspecialchars($e['cert_subject']) ?></code></div>
            </div>
        </div>
        <?php if ($dias_validade !== null && $dias_validade < 30): ?>
        <div class="alert <?= $dias_validade < 0 ? 'alert-erro' : 'alert-warn' ?>"><?= icon('alert', 17) ?><span><?= $dias_validade < 0
            ? 'O certificado venceu. Os próximos AFD/AEJ saem sem assinatura ICP-Brasil até você enviar um certificado novo abaixo.'
            : 'O certificado vence em breve. Renove com a sua certificadora e envie o novo arquivo abaixo.' ?></span></div>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('Remover certificado? As próximas assinaturas voltarão a ser SHA-256 sem ICP-Brasil.')">
            <?= csrf_field() ?>
            <button name="remover" value="1" class="btn btn-secondary"><?= icon('trash', 16) ?>Remover certificado</button>
        </form>
        <h3 class="cert-sub"><?= icon('upload', 17) ?>Substituir por outro certificado</h3>
    <?php else: ?>
        <div class="alert alert-warn"><?= icon('alert', 17) ?><span>Nenhum certificado instalado. As batidas continuam sendo registradas com hash SHA-256 íntegro,
            mas os arquivos AFD/AEJ não terão assinatura ICP-Brasil.</span></div>
        <h3 class="cert-sub"><?= icon('upload', 17) ?>Enviar certificado</h3>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="cert-form">
        <?= csrf_field() ?>
        <label class="field">Arquivo .pfx ou .p12
            <input type="file" name="pfx" accept=".pfx,.p12" required>
            <small>Até 2 MB.</small>
        </label>
        <label class="field">Senha do certificado
            <input type="password" name="senha" required autocomplete="new-password">
        </label>
        <p class="cert-nota"><?= icon('certificado', 14) ?><span>A senha é cifrada com AES-256-GCM antes de ser guardada. Só o servidor consegue decifrá-la.</span></p>
        <div><button class="btn btn-primary"><?= icon('upload', 17) ?>Enviar certificado</button></div>
    </form>
</div>

<div class="panel">
    <h2><?= icon('info', 18) ?>Sobre certificados ICP-Brasil</h2>
    <ul class="cert-lista">
        <li><strong>A1 (.pfx)</strong>: arquivo digital, válido por 1 ano. É o tipo aceito aqui.</li>
        <li><strong>A3 (token ou cartão)</strong>: hardware físico, válido até 5 anos. Não é suportado neste painel (exige leitor USB).</li>
        <li>O CN do certificado deve incluir o CNPJ da empresa no formato <code>NOME:CNPJ</code> (padrão e-CNPJ).</li>
        <li>Emissores aceitos: Serasa, Certisign, AC SOLUTI, Valid, AC Caixa, AC Receita Federal, entre outros.</li>
    </ul>
</div>

</main></body></html>
