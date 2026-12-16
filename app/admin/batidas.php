<?php
$titulo = 'Batidas'; $pagina = 'batidas';
$subtitulo = 'Cada registro de ponto do dia, na ordem da cadeia fiscal (NSR e hash).';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/justificativas.php'; // jus_label_tipo (só rótulos)

$emp_id = $user['empresa_id'];
$data = $_GET['data'] ?? date('Y-m-d');
$func = (int)($_GET['func'] ?? 0);

$where = "b.empresa_id = ? AND DATE(b.momento) = ?";
$params = [$emp_id, $data];
if ($func) { $where .= " AND b.usuario_id = ?"; $params[] = $func; }

$stmt = db()->prepare("SELECT b.*, u.nome_completo, u.matricula
    FROM dot_batidas b JOIN dot_usuarios u ON u.id=b.usuario_id
    WHERE $where ORDER BY b.momento DESC");
$stmt->execute($params);
$batidas = $stmt->fetchAll();

$stmt = db()->prepare("SELECT id, nome_completo FROM dot_usuarios WHERE empresa_id=? AND ativo=1 ORDER BY nome_completo");
$stmt->execute([$emp_id]);
$funcs = $stmt->fetchAll();

// ---- só apresentação ----
$ts_data   = strtotime($data) ?: time();
$data_fmt  = date('d/m/Y', $ts_data);
$dias_sem  = ['domingo','segunda-feira','terça-feira','quarta-feira','quinta-feira','sexta-feira','sábado'];
$dia_sem   = $dias_sem[(int)date('w', $ts_data)];
$e_hoje    = date('Y-m-d', $ts_data) === date('Y-m-d');
$q_func    = $func ? '&func=' . $func : '';
$url_dia   = fn(int $delta) => '?data=' . date('Y-m-d', strtotime(($delta > 0 ? '+' : '') . $delta . ' day', $ts_data)) . $q_func;
$origem_rotulo = ['web' => 'Navegador', 'desktop' => 'Agente Windows', 'agent' => 'Agente Windows', 'manual' => 'Ajuste manual'];
$contagem = [];
foreach ($batidas as $b) $contagem[$b['tipo']] = ($contagem[$b['tipo']] ?? 0) + 1;
?>
<style>
.ponto-tbl .tag{text-transform:none}
.ponto-tbl td{vertical-align:middle}
.ponto-tbl .col-hora{text-align:right;width:1%;white-space:nowrap;padding-right:20px}
.ponto-tbl .col-hora time{font-size:15px;font-weight:500;color:var(--heading)}
.ponto-tbl .quem strong{display:block;font-weight:600;color:var(--heading)}
.ponto-tbl .quem small,.ponto-tbl .origem small{color:var(--muted);font-size:12.5px}
.ponto-tbl .origem{color:var(--text);font-size:13.5px;white-space:nowrap}
.ponto-tbl .origem a{display:inline-flex;align-items:center;gap:3px}
.ponto-tbl .col-nsr{text-align:right;white-space:nowrap}
.ponto-tbl .col-nsr code{color:var(--text)}
.ponto-tbl .hash{color:var(--muted)}
.dia-nav{display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.dia-nav .prev .ic{transform:scaleX(-1)}
.resumo-tipos{display:flex;gap:6px;flex-wrap:wrap;margin:-4px 0 14px}
.resumo-tipos .tag{text-transform:none}
.resumo-tipos .tag b{font-family:var(--font-mono);font-weight:600}
.panel-head{flex-wrap:wrap}
.ponto-tbl .quem strong{white-space:nowrap}
@media(max-width:600px){.ponto-tbl .col-hash{display:none}.ponto-tbl{min-width:560px}.dia-nav{margin-left:-10px}}
</style>

<form method="get" class="form-inline">
    <label>Data <input type="date" name="data" value="<?= htmlspecialchars($data) ?>"></label>
    <label>Funcionário
        <select name="func">
            <option value="0">Todos os funcionários</option>
            <?php foreach ($funcs as $f): ?>
                <option value="<?= $f['id'] ?>" <?= $func===(int)$f['id']?'selected':'' ?>><?= htmlspecialchars($f['nome_completo']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn btn-primary"><?= icon('filter', 16) ?>Filtrar</button>
</form>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('batidas', 18) ?><span><span class="mono"><?= count($batidas) ?></span> <?= count($batidas) === 1 ? 'batida' : 'batidas' ?> · <?= $e_hoje ? 'hoje, ' : '' ?><?= $dia_sem ?>, <time><?= $data_fmt ?></time></span></h2>
        <nav class="dia-nav" aria-label="Navegar entre dias">
            <a class="btn btn-ghost btn-sm prev" href="<?= htmlspecialchars($url_dia(-1)) ?>"><?= icon('arrow-right', 15) ?>Dia anterior</a>
            <?php if (!$e_hoje): ?><a class="btn btn-ghost btn-sm" href="?data=<?= date('Y-m-d') . $q_func ?>">Hoje</a><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= htmlspecialchars($url_dia(1)) ?>">Próximo dia<?= icon('arrow-right', 15) ?></a>
        </nav>
    </div>

    <?php if ($batidas): ?>
    <div class="resumo-tipos" aria-label="Batidas por tipo">
        <?php foreach (['entrada','saida_intervalo','retorno_intervalo','saida','extra_inicio','extra_fim'] as $t): if (empty($contagem[$t])) continue; ?>
            <span class="tag tag-<?= $t ?>"><?= htmlspecialchars(jus_label_tipo($t)) ?> <b><?= $contagem[$t] ?></b></span>
        <?php endforeach; ?>
    </div>
    <div class="tbl-wrap">
    <table class="tbl ponto-tbl">
        <thead><tr><th class="col-hora">Horário</th><th>Funcionário</th><th>Tipo</th><th>Origem</th><th class="col-nsr">NSR</th><th class="col-hash">Hash</th></tr></thead>
        <tbody>
        <?php foreach ($batidas as $b): ?>
            <tr>
                <td class="col-hora"><time class="t" datetime="<?= htmlspecialchars($b['momento']) ?>"><?= date('H:i:s', strtotime($b['momento'])) ?></time></td>
                <td class="quem"><strong><?= htmlspecialchars($b['nome_completo']) ?></strong><small>Matrícula <?= htmlspecialchars((string)$b['matricula']) ?></small></td>
                <td><span class="tag tag-<?= htmlspecialchars($b['tipo']) ?>"><?= htmlspecialchars(jus_label_tipo($b['tipo'])) ?></span></td>
                <td class="origem">
                    <?= htmlspecialchars($origem_rotulo[$b['origem']] ?? (string)$b['origem']) ?>
                    <?php if (!empty($b['hostname']) || !empty($b['latitude'])): ?><br><small>
                        <?= htmlspecialchars($b['hostname'] ?? '') ?>
                        <?php if (!empty($b['latitude'])): ?><?= !empty($b['hostname']) ? ' · ' : '' ?><a href="https://www.google.com/maps?q=<?= (float)$b['latitude'] ?>,<?= (float)$b['longitude'] ?>" target="_blank" rel="noopener" title="Ver localização no mapa (precisão ~<?= (int)($b['precisao_metros'] ?? 0) ?> m)"><?= icon('map-pin', 13) ?>mapa</a><?php endif; ?>
                    </small><?php endif; ?>
                </td>
                <td class="col-nsr"><code class="t"><?= str_pad($b['nsr'], 9, '0', STR_PAD_LEFT) ?></code></td>
                <td class="col-hash"><code class="token hash" title="<?= htmlspecialchars($b['hash_registro']) ?>"><?= htmlspecialchars(substr($b['hash_registro'], 0, 12)) ?>…</code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('batidas', 28) ?>
        <h3>Nenhuma batida em <?= $data_fmt ?></h3>
        <p><?= $func ? 'Este funcionário não registrou ponto neste dia.' : 'Ninguém registrou ponto neste dia.' ?> As batidas aparecem aqui assim que são feitas pelo navegador ou pelo agente Windows.</p>
    </div>
    <?php endif; ?>
</div>

</main></body></html>
