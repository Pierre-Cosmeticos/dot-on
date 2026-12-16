<?php
$titulo = 'Banco de horas'; $pagina = 'banco_horas';
$subtitulo = 'Saldo de horas a favor e em débito por dia, conforme a jornada de cada funcionário.';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/banco_horas.php'; // apuração compartilhada (bh_apurar)

$emp_id = $user['empresa_id'];
$func = (int)($_GET['func'] ?? $user['id']);
// Perfis comuns só veem o próprio banco de horas.
if (!in_array($user['perfil'], ['admin','rh','gestor'])) { $func = (int)$user['id']; }
$periodo_inicio = $_GET['inicio'] ?? date('Y-m-01', strtotime('-2 months'));
$periodo_fim    = $_GET['fim']    ?? date('Y-m-t');

// Colunas de âncora do banco de horas (auto-migração idempotente).
bh_garantir_schema();

// RH/gestor define a data-âncora e o saldo herdado do funcionário. É isso que
// impede a apuração de contar dias anteriores à entrada da pessoa no sistema
// (débito falso: trabalhado=0 vs. carga>0 em todo dia antes de ela existir).
$aviso_salvo = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($user['perfil'], ['admin','rh','gestor'])) {
    csrf_check();
    $nova_data = trim($_POST['data_inicio_banco'] ?? '');
    $nova_data = preg_match('/^\d{4}-\d{2}-\d{2}$/', $nova_data) ? $nova_data : null;
    $saldo_ini = bh_parse_hhmm($_POST['saldo_inicial'] ?? '');
    db()->prepare("UPDATE dot_usuarios SET data_inicio_banco=?, saldo_inicial_minutos=? WHERE id=? AND empresa_id=?")
        ->execute([$nova_data, $saldo_ini, $func, $emp_id]);
    $aviso_salvo = true;
}

// Apuração compartilhada (mesma usada no Espelho de Ponto e no portal /me).
// carry=true: o acumulado considera também o trecho entre a âncora e o início
// do filtro — o "Saldo final" não muda quando se filtra um período menor.
$ap = bh_apurar($func, $emp_id, $periodo_inicio, $periodo_fim, true, true);
$f = $ap['funcionario'];
if (!$f) { echo "<p>Funcionário não encontrado.</p></main></body></html>"; exit; }

$data_inicio_banco = $ap['data_inicio_banco'];
$data_inicio_fonte = $ap['data_inicio_fonte'];
$saldo_inicial     = $ap['saldo_inicial'];
$saldo_anterior    = $ap['saldo_anterior'];
$inicio_efetivo    = $ap['inicio_efetivo'];
$dias              = $ap['dias'];
$total_positivo    = $ap['total_positivo'];
$total_negativo    = $ap['total_negativo'];
$saldo_acumulado   = $ap['saldo_acumulado'];

$stmt = db()->prepare("SELECT id, nome_completo FROM dot_usuarios WHERE empresa_id=? AND ativo=1 ORDER BY nome_completo");
$stmt->execute([$user['empresa_id']]);
$funcs = $stmt->fetchAll();
?>
<?php
// ---- só apresentação ----
$dsem   = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
$fmt_d  = fn($iso) => ($t = strtotime((string)$iso)) ? date('d/m/Y', $t) : (string)$iso;
$saldo  = fn(int $m) => ($m > 0 ? '+' : '') . fmt_minutos($m);          // sinal explícito, não depende só da cor
$cls    = fn(int $m) => $m > 0 ? 'pos' : ($m < 0 ? 'neg' : 'zero');
$sit_cls = ['Falta' => 'sit-falta', 'Falta abonada' => 'sit-abonada', 'Feriado' => 'sit-feriado', 'Folga trab.' => 'sit-folga'];
$sit_rot = ['Folga trab.' => 'Folga trabalhada'];
$gestor = in_array($user['perfil'], ['admin','rh','gestor']);
?>
<style>
.pos{color:var(--success)}.neg{color:var(--danger)}.zero{color:var(--muted)}
.cards.bh{grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}
.cards .card .num.pos{color:var(--success);font-weight:600}.cards .card .num.neg{color:var(--danger);font-weight:600}
.cards .card.destaque{background:var(--subtle)}
.cartao td,.cartao th{white-space:nowrap}
.cartao .r{text-align:right}
.cartao td.r{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13px}
.cartao .dia{font-family:var(--font-mono);font-size:13px;color:var(--heading)}
.cartao .dia small{font-family:var(--font-sans);color:var(--muted);font-size:12px;margin-left:6px}
.cartao tr.fds td{background:color-mix(in srgb,var(--subtle) 55%,transparent)}
.cartao .vazio{color:var(--faint)}
.cartao td.acum{font-weight:600;border-left:1px solid var(--border)}
.cartao th.acum{border-left:1px solid var(--border)}
.cartao .tag{text-transform:none}
.cartao .sit-normal{color:var(--muted);font-size:13px}
.cartao .abono{display:block;font-size:12px;color:var(--muted);margin-top:3px;white-space:normal}
.tag.sit-falta{color:var(--danger);background:var(--danger-soft);border-color:transparent}
.tag.sit-abonada{color:var(--success);background:var(--success-soft);border-color:transparent}
.tag.sit-feriado{color:var(--primary);background:var(--primary-soft);border-color:transparent}
.tag.sit-folga{color:var(--primary)}
.ancora .form-inline{background:none;border:0;box-shadow:none;padding:0;margin:0}
.ancora .form-inline input[name=saldo_inicial]{font-family:var(--font-mono);width:150px}
.ancora .panel-sub{color:var(--muted);font-size:13.5px;margin:-6px 0 14px;max-width:72ch}
.ancora .efetivo{color:var(--muted);font-size:13px;margin-top:12px;padding-top:12px;border-top:1px solid var(--border)}
.ancora .efetivo .mono{color:var(--text)}
.panel-head{flex-wrap:wrap}
.panel-head .sub{color:var(--muted);font-size:13px;font-weight:400}
</style>

<form method="get" class="form-inline">
    <label>Funcionário
        <select name="func">
            <?php foreach ($funcs as $ff): ?>
                <option value="<?= $ff['id'] ?>" <?= $func===(int)$ff['id']?'selected':'' ?>><?= htmlspecialchars($ff['nome_completo']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Início <input type="date" name="inicio" value="<?= htmlspecialchars($periodo_inicio) ?>"></label>
    <label>Fim <input type="date" name="fim" value="<?= htmlspecialchars($periodo_fim) ?>"></label>
    <button class="btn btn-primary"><?= icon('filter', 16) ?>Filtrar</button>
</form>

<?php if ($aviso_salvo): ?>
    <div class="alert alert-ok" role="status"><?= icon('check', 17) ?><span>Âncora do banco de horas atualizada.</span></div>
<?php endif; ?>

<div class="cards bh">
    <?php if ($saldo_inicial): ?>
    <div class="card"><div class="num <?= $cls($saldo_inicial) ?>"><?= $saldo($saldo_inicial) ?></div><div class="lbl">Saldo inicial herdado</div></div>
    <?php endif; ?>
    <?php if ($saldo_anterior): ?>
    <div class="card"><div class="num <?= $cls($saldo_anterior) ?>"><?= $saldo($saldo_anterior) ?></div><div class="lbl">Saldo antes do período</div></div>
    <?php endif; ?>
    <div class="card"><div class="num"><?= fmt_minutos($total_positivo) ?></div><div class="lbl">Horas a favor</div></div>
    <div class="card"><div class="num"><?= fmt_minutos($total_negativo) ?></div><div class="lbl">Horas em débito</div></div>
    <div class="card destaque"><div class="num <?= $cls($saldo_acumulado) ?>"><?= $saldo($saldo_acumulado) ?></div><div class="lbl">Saldo final</div></div>
    <div class="card"><div class="num"><?= count($dias) ?></div><div class="lbl">Dias apurados</div></div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('banco_horas', 18) ?>Apuração diária · <?= htmlspecialchars($f['nome_completo']) ?></h2>
        <span class="sub">Carga conforme a jornada do funcionário</span>
    </div>
    <?php if ($dias): ?>
    <div class="tbl-wrap">
    <table class="tbl cartao">
        <thead><tr><th>Data</th><th class="r">Carga</th><th class="r">Trabalhado</th><th>Situação</th><th class="r">Ocioso</th><th class="r">Extra</th><th class="r">Saldo do dia</th><th class="r acum">Acumulado</th></tr></thead>
        <tbody>
        <?php foreach ($dias as $d):
            $ts = strtotime($d['data_ref']); $w = (int)date('w', $ts);
            $ab = $d['abono'] ?? null; ?>
            <tr class="<?= ($w === 0 || $w === 6) ? 'fds' : '' ?>">
                <td class="dia"><?= date('d/m/Y', $ts) ?><small><?= $dsem[$w] ?></small></td>
                <td class="r"><?= $d['carga'] ? fmt_minutos($d['carga']) : '<span class="vazio">—</span>' ?></td>
                <td class="r"><?= fmt_minutos($d['minutos_trabalhados']) ?></td>
                <td>
                    <?php if (isset($sit_cls[$d['situacao']])): ?>
                        <span class="tag <?= $sit_cls[$d['situacao']] ?>"><?= htmlspecialchars($sit_rot[$d['situacao']] ?? $d['situacao']) ?></span>
                    <?php else: ?>
                        <span class="sit-normal"><?= htmlspecialchars($d['situacao']) ?></span>
                    <?php endif; ?>
                    <?php if ($ab): ?>
                        <span class="abono" title="<?= htmlspecialchars($ab['motivo']) ?>">
                            <?= htmlspecialchars(jus_label_tipo($ab['tipo'])) ?>
                            <?php if (!empty($ab['anexo_arquivo'])): ?>
                                · <a href="anexo.php?id=<?= (int)$ab['id'] ?>" target="_blank" rel="noopener">comprovação</a>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                </td>
                <td class="r"><?= fmt_minutos($d['minutos_ociosos']) ?></td>
                <td class="r"><?= fmt_minutos($d['minutos_extras']) ?></td>
                <td class="r <?= $cls($d['saldo']) ?>"><?= $saldo($d['saldo']) ?></td>
                <td class="r acum <?= $cls($d['saldo_acumulado']) ?>"><?= $saldo($d['saldo_acumulado']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('banco_horas', 28) ?>
        <h3>Nada a apurar neste período</h3>
        <p>Nenhum dia apurado entre <?= htmlspecialchars($fmt_d($periodo_inicio)) ?> e <?= htmlspecialchars($fmt_d($periodo_fim)) ?>. Amplie o período<?= $gestor ? ' ou confira a âncora do banco abaixo' : '' ?>.</p>
    </div>
    <?php endif; ?>
</div>

<?php if ($gestor): ?>
<div class="panel ancora">
    <h2><?= icon('config', 18) ?>Âncora do banco de horas · <?= htmlspecialchars($f['nome_completo']) ?></h2>
    <p class="panel-sub">
        A apuração não conta nenhum dia anterior a esta data. É o que evita débito falso
        no período em que a pessoa ainda não registrava ponto. Em branco, o sistema usa a
        <strong>primeira batida</strong> como início.
    </p>
    <form method="post" class="form-inline">
        <?= csrf_field() ?>
        <label>Início do banco (admissão)
            <input type="date" name="data_inicio_banco" value="<?= htmlspecialchars($f['data_inicio_banco'] ?? '') ?>">
        </label>
        <label>Saldo inicial herdado (±HH:MM)
            <input type="text" name="saldo_inicial" placeholder="ex.: -12:30" value="<?= $saldo_inicial ? htmlspecialchars(fmt_minutos($saldo_inicial)) : '' ?>">
        </label>
        <button class="btn btn-secondary"><?= icon('save', 16) ?>Salvar âncora</button>
    </form>
    <p class="efetivo">
        Apurando a partir de <strong class="mono"><?= htmlspecialchars($fmt_d($inicio_efetivo)) ?></strong>
        (âncora: <?= $data_inicio_banco ? '<span class="mono">' . htmlspecialchars($fmt_d($data_inicio_banco)) . '</span>' : '—' ?>, <?= htmlspecialchars($data_inicio_fonte) ?>).
    </p>
</div>
<?php endif; ?>

</main></body></html>
