<?php
$titulo = 'Auditoria fiscal'; $pagina = 'auditoria';
$subtitulo = 'Integridade da cadeia de hashes das batidas (REP-P, Portaria MTP 671/2021).';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/repp.php';
require_once __DIR__ . '/../includes/justificativas.php'; // jus_label_tipo (só rótulos)

$validacao = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validar'])) {
    csrf_check();
    $validacao = repp_validar_cadeia($user['empresa_id']);
    auditar($user['id'], 'auditoria_cadeia', 'empresa', $user['empresa_id'], [
        'verificadas' => $validacao['verificadas'],
        'divergencias' => count($validacao['divergencias']),
    ]);
}

// Estatísticas
$stmt = db()->prepare("SELECT
    COUNT(*) AS total_batidas,
    MIN(nsr) AS primeiro_nsr,
    MAX(nsr) AS ultimo_nsr,
    SUM(CASE WHEN extemporanea=1 THEN 1 ELSE 0 END) AS extemporaneas,
    SUM(CASE WHEN crp_emitido=1 THEN 1 ELSE 0 END) AS com_crp
    FROM dot_batidas WHERE empresa_id=?");
$stmt->execute([$user['empresa_id']]);
$stat = $stmt->fetch();

$stmt = db()->prepare("SELECT b.nsr, b.tipo, b.momento, b.hash_registro, b.hash_anterior, b.extemporanea, b.crp_emitido,
    u.nome_completo, c.qr_token
    FROM dot_batidas b
    JOIN dot_usuarios u ON u.id=b.usuario_id
    LEFT JOIN dot_crp c ON c.batida_id=b.id
    WHERE b.empresa_id=?
    ORDER BY b.nsr DESC LIMIT 50");
$stmt->execute([$user['empresa_id']]);
$batidas = $stmt->fetchAll();

// ---- só apresentação ----
$prob_rotulo = ['hash_anterior diverge' => 'Elo com a batida anterior quebrado', 'hash_registro adulterado' => 'Conteúdo da batida alterado'];
?>
<style>
.aud .tag{text-transform:none}
.aud td{vertical-align:middle}
.aud .col-nsr{white-space:nowrap}
.aud .col-nsr code{color:var(--text)}
.aud .quando{white-space:nowrap}
.aud .nome{white-space:nowrap}
.aud .quando time{color:var(--heading)}
.aud .hash{color:var(--muted)}
.aud .c{text-align:center}
.aud .crp-ok{display:inline-flex;align-items:center;gap:4px;color:var(--success);font-size:12.5px;font-weight:600}
.aud .vazio{color:var(--faint)}
.tag.extemp{color:var(--warn);background:var(--warn-soft);border-color:transparent;margin-left:6px}
.cadeia-desc{color:var(--muted);font-size:13.5px;margin:-6px 0 16px;max-width:72ch}
.resultado{margin-top:18px;padding:16px 18px;border:1px solid;border-radius:var(--r-lg)}
.resultado.ok{background:var(--success-soft);border-color:color-mix(in srgb,var(--success) 30%,transparent);color:var(--text)}
.resultado.erro{background:var(--danger-soft);border-color:color-mix(in srgb,var(--danger) 30%,transparent);color:var(--text)}
.resultado .linha{display:flex;align-items:center;gap:12px 16px;flex-wrap:wrap}
.resultado .stamp{font-size:12.5px;padding:5px 10px}
.resultado.erro .stamp{color:var(--danger)}
.resultado p{font-size:14px}
.resultado .ult{margin-top:10px;font-size:12.5px;color:var(--muted);overflow-wrap:anywhere}
.resultado .ult code{font-size:11.5px;background:var(--card);color:var(--text)}
.resultado .tbl-wrap{margin:14px 0 0;padding:0;background:var(--card);border:1px solid var(--border);border-radius:var(--r-md)}
.resultado .tbl code{font-size:11.5px}
.panel-head{flex-wrap:wrap}
.panel-head .sub{color:var(--muted);font-size:13px}
.ic-tag{vertical-align:-2px}
</style>

<div class="cards">
    <div class="card"><div class="num"><?= (int)$stat['total_batidas'] ?></div><div class="lbl">Batidas registradas</div></div>
    <div class="card"><div class="num"><?= str_pad($stat['ultimo_nsr'] ?? 0, 6, '0', STR_PAD_LEFT) ?></div><div class="lbl">Último NSR</div></div>
    <div class="card"><div class="num"><?= (int)$stat['extemporaneas'] ?></div><div class="lbl">Extemporâneas</div></div>
    <div class="card"><div class="num"><?= (int)$stat['com_crp'] ?></div><div class="lbl">Com comprovante (CRP)</div></div>
</div>

<div class="panel">
    <h2><?= icon('auditoria', 18) ?>Validação da cadeia de hashes</h2>
    <p class="cadeia-desc">
        Recalcula o hash SHA-256 de todas as batidas e confere se cada uma aponta para o hash da anterior.
        Qualquer alteração feita direto no banco de dados é detectada.
    </p>
    <form method="post">
        <?= csrf_field() ?>
        <button name="validar" value="1" class="btn btn-primary"><?= icon('shield', 16) ?>Executar verificação completa</button>
    </form>

    <?php if ($validacao): ?>
        <div class="resultado <?= $validacao['ok'] ? 'ok' : 'erro' ?>" role="status">
            <?php if ($validacao['ok']): ?>
                <div class="linha">
                    <span class="stamp"><?= icon('check', 14) ?>Cadeia íntegra</span>
                    <p>Todas as <strong class="mono"><?= $validacao['verificadas'] ?></strong> batidas foram verificadas com sucesso.</p>
                </div>
                <p class="ult">Último hash: <code><?= htmlspecialchars((string)$validacao['ultimo_hash']) ?></code></p>
            <?php else: ?>
                <div class="linha">
                    <span class="stamp"><?= icon('alert', 14) ?>Cadeia comprometida</span>
                    <p><strong class="mono"><?= count($validacao['divergencias']) ?></strong> divergência(s) em <span class="mono"><?= $validacao['verificadas'] ?></span> batidas verificadas.</p>
                </div>
                <div class="tbl-wrap">
                <table class="tbl aud">
                    <thead><tr><th>NSR</th><th>Problema</th><th>Esperado</th><th>Encontrado</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($validacao['divergencias'], 0, 20) as $d): ?>
                    <tr>
                        <td class="col-nsr"><code class="t"><?= str_pad($d['nsr'], 9, '0', STR_PAD_LEFT) ?></code></td>
                        <td><?= htmlspecialchars($prob_rotulo[$d['problema']] ?? (string)$d['problema']) ?></td>
                        <td><code><?= htmlspecialchars(substr($d['esperado'], 0, 24)) ?>…</code></td>
                        <td><code><?= htmlspecialchars(substr($d['encontrado'] ?? '', 0, 24)) ?>…</code></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('espelho', 18) ?>Últimas 50 batidas da cadeia</h2>
        <span class="sub">Da mais recente para a mais antiga</span>
    </div>
    <?php if ($batidas): ?>
    <div class="tbl-wrap">
    <table class="tbl aud">
        <thead><tr>
            <th>NSR</th><th>Funcionário</th><th>Tipo</th><th>Momento</th>
            <th>Hash</th><th>Validador</th><th class="c">CRP</th>
        </tr></thead>
        <tbody>
        <?php foreach ($batidas as $b):
            $url_val = $b['qr_token'] ? "../validar.php?nsr={$b['nsr']}&t={$b['qr_token']}" : "../validar.php?nsr={$b['nsr']}";
        ?>
            <tr>
                <td class="col-nsr"><code class="t"><?= str_pad($b['nsr'], 9, '0', STR_PAD_LEFT) ?></code></td>
                <td class="nome"><?= htmlspecialchars($b['nome_completo']) ?></td>
                <td><span class="tag tag-<?= htmlspecialchars($b['tipo']) ?>"><?= htmlspecialchars(jus_label_tipo($b['tipo'])) ?></span></td>
                <td class="quando"><time class="t" datetime="<?= htmlspecialchars($b['momento']) ?>"><?= date('d/m H:i:s', strtotime($b['momento'])) ?></time><?php if ($b['extemporanea']): ?><span class="tag extemp" title="Registrada fora do horário (extemporânea)">Extemporânea</span><?php endif; ?></td>
                <td><code class="token hash" title="<?= htmlspecialchars($b['hash_registro']) ?>"><?= htmlspecialchars(substr($b['hash_registro'], 0, 10)) ?>…</code></td>
                <td><a href="<?= htmlspecialchars($url_val) ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><?= icon('search', 14) ?>Validar</a></td>
                <td class="c"><?= $b['crp_emitido'] ? '<span class="crp-ok">' . icon('check', 15) . 'Emitido</span>' : '<span class="vazio" aria-label="Não emitido">—</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('auditoria', 28) ?>
        <h3>A cadeia ainda está vazia</h3>
        <p>A primeira batida registrada pela equipe abre a cadeia de hashes. Depois disso, cada nova batida se encadeia à anterior.</p>
    </div>
    <?php endif; ?>
</div>

</main></body></html>
