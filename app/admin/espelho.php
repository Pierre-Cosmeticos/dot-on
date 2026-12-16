<?php
$titulo = 'Espelho de ponto'; $pagina = 'espelho';
$subtitulo = 'O cartão de ponto do mês: batidas, horas trabalhadas e saldo de cada dia.';
// Botão de impressão no topo. O espelho_pdf.php refaz as mesmas checagens de
// empresa/perfil, então o link só repassa os parâmetros da URL.
require_once __DIR__ . '/../includes/icons.php';
$acoes_topo = '<a href="espelho_pdf.php?' . htmlspecialchars(http_build_query(array_filter([
        'func' => (int)($_GET['func'] ?? 0) ?: null,
        'mes'  => (string)($_GET['mes'] ?? date('Y-m')),
    ]))) . '" class="btn btn-secondary" target="_blank" rel="noopener">' . icon('print', 16) . 'Imprimir / PDF</a>';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/banco_horas.php'; // apuração compartilhada (bh_apurar)

$emp_id = $user['empresa_id'];
$func = (int)($_GET['func'] ?? $user['id']);
// Perfis comuns só veem o próprio espelho (dados pessoais de colegas).
if (!in_array($user['perfil'], ['admin','rh','gestor'])) { $func = (int)$user['id']; }
// Garante que o funcionário pertence à empresa do usuário logado
$st = db()->prepare("SELECT id FROM dot_usuarios WHERE id=? AND empresa_id=?");
$st->execute([$func, $emp_id]);
if (!$st->fetch()) { $func = $user['id']; }
$mes = $_GET['mes'] ?? date('Y-m');
[$ano, $m] = explode('-', $mes);
$inicio = "$ano-$m-01";
$fim = date('Y-m-t', strtotime($inicio));

// Horas a favor / em débito do mês — mesma apuração do Banco de Horas
// (jornada por dia da semana, faltas geram débito, abonos neutralizam).
// Roda antes da consulta abaixo porque também recalcula os minutos das sessões.
$ap = bh_apurar($func, $emp_id, $inicio, $fim);

$stmt = db()->prepare("SELECT s.*, u.nome_completo, u.matricula, e.entrada, e.intervalo_inicio, e.intervalo_fim, e.saida, e.carga_diaria_minutos
    FROM dot_sessoes s
    JOIN dot_usuarios u ON u.id = s.usuario_id
    LEFT JOIN dot_escalas e ON e.id = u.escala_id
    WHERE s.usuario_id = ? AND s.data_ref BETWEEN ? AND ?
    ORDER BY s.data_ref");
$stmt->execute([$func, $inicio, $fim]);
$sessoes = $stmt->fetchAll();

// batidas (espelho = visão tratada: ignora batidas anuladas)
batidas_garantir_cancelamento();
$stmt = db()->prepare("SELECT * FROM dot_batidas WHERE usuario_id=? AND DATE(momento) BETWEEN ? AND ? AND COALESCE(cancelada,0)=0 ORDER BY momento");
$stmt->execute([$func, $inicio, $fim]);
$batidas_por_dia = [];
foreach ($stmt->fetchAll() as $b) {
    $batidas_por_dia[substr($b['momento'],0,10)][] = $b;
}

$stmt = db()->prepare("SELECT id, nome_completo FROM dot_usuarios WHERE empresa_id=? AND ativo=1 ORDER BY nome_completo");
$stmt->execute([$emp_id]);
$funcs = $stmt->fetchAll();

$total_trab = array_sum(array_column($sessoes, 'minutos_trabalhados'));
$total_extra = array_sum(array_column($sessoes, 'minutos_extras'));
$total_ocioso = array_sum(array_column($sessoes, 'minutos_ociosos'));

// Mescla sessões com a apuração: dias sem batida (falta, falta abonada,
// feriado) também viram linha do espelho, em vez de sumir da tabela.
$linhas = [];
foreach ($sessoes as $s) $linhas[$s['data_ref']]['sessao'] = $s;
foreach ($ap['dias'] as $d) $linhas[$d['data_ref']]['ap'] = $d;
ksort($linhas);

// ---- só apresentação ----
$dsem    = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
$saldo   = fn(int $m) => ($m > 0 ? '+' : '') . fmt_minutos($m);          // sinal explícito, não depende só da cor
$cls     = fn(int $m) => $m > 0 ? 'pos' : ($m < 0 ? 'neg' : 'zero');
$sit_cls = ['Falta' => 'sit-falta', 'Falta abonada' => 'sit-abonada', 'Feriado' => 'sit-feriado', 'Folga trab.' => 'sit-folga'];
$sit_rot = ['Folga trab.' => 'Folga trabalhada'];
$st_rot  = ['aberta' => 'Em aberto', 'encerrada' => 'Encerrada'];
$nome_func = $sessoes[0]['nome_completo'] ?? (array_column($funcs, 'nome_completo', 'id')[$func] ?? '');
$hora    = fn($r) => $r ? '<time class="t">' . date('H:i', strtotime($r['momento'])) . '</time>' : '<span class="vazio">—</span>';
?>
<style>
.pos{color:var(--success)}.neg{color:var(--danger)}.zero{color:var(--muted)}
.cards.esp{grid-template-columns:repeat(auto-fit,minmax(132px,1fr))}
.cards.esp .num{font-size:26px}
.cards .card .num.pos{color:var(--success);font-weight:600}.cards .card .num.neg{color:var(--danger);font-weight:600}
.cards .card.destaque{background:var(--subtle)}
.cartao td,.cartao th{white-space:nowrap}
.cartao thead tr:first-child th{border-bottom:1px solid var(--border)}
.cartao th.grp{text-align:center;color:var(--heading);font-weight:600;letter-spacing:.01em}
.cartao .r{text-align:right}
.cartao td.r{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13px}
.cartao td.r time{font-size:13.5px;color:var(--heading)}
.cartao .ini{border-left:1px solid var(--border)}
.cartao .dia{font-family:var(--font-mono);font-size:13px;color:var(--heading)}
.cartao .dia small{font-family:var(--font-sans);color:var(--muted);font-size:12px;margin-left:6px}
.cartao tr.fds td{background:color-mix(in srgb,var(--subtle) 55%,transparent)}
.cartao .vazio{color:var(--faint)}
.cartao td.saldo{font-weight:600}
.cartao td.extra{color:var(--primary);font-weight:600}
.cartao td.ocioso{color:var(--warn);font-weight:600}
.cartao td.zero{color:var(--muted);font-weight:400}
.cartao td.sem{color:var(--muted);font-size:13px;text-align:center;font-style:italic}
.cartao .tag{text-transform:none}
.cartao .status{display:flex;gap:4px;flex-wrap:wrap;align-items:center}
.cartao .abono{display:block;font-size:12px;color:var(--muted);margin-top:3px;white-space:normal}
.tag.sit-falta{color:var(--danger);background:var(--danger-soft);border-color:transparent}
.tag.sit-abonada{color:var(--success);background:var(--success-soft);border-color:transparent}
.tag.sit-feriado{color:var(--primary);background:var(--primary-soft);border-color:transparent}
.tag.sit-folga{color:var(--primary)}
.panel-head{flex-wrap:wrap}
.panel-head .sub{color:var(--muted);font-size:13px}
</style>

<form method="get" class="form-inline">
    <label>Funcionário
        <select name="func">
            <?php foreach ($funcs as $f): ?>
                <option value="<?= $f['id'] ?>" <?= $func===(int)$f['id']?'selected':'' ?>><?= htmlspecialchars($f['nome_completo']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Mês <input type="month" name="mes" value="<?= htmlspecialchars($mes) ?>"></label>
    <button class="btn btn-primary"><?= icon('espelho', 16) ?>Gerar espelho</button>
</form>

<div class="cards esp">
    <div class="card"><div class="num"><?= fmt_minutos($total_trab) ?></div><div class="lbl">Trabalhadas</div></div>
    <div class="card"><div class="num"><?= fmt_minutos($total_extra) ?></div><div class="lbl">Extras</div></div>
    <div class="card"><div class="num"><?= fmt_minutos($total_ocioso) ?></div><div class="lbl">Ociosas</div></div>
    <div class="card"><div class="num"><?= fmt_minutos($ap['total_positivo']) ?></div><div class="lbl">Horas a favor</div></div>
    <div class="card"><div class="num"><?= fmt_minutos($ap['total_negativo']) ?></div><div class="lbl">Horas em débito</div></div>
    <div class="card destaque"><div class="num <?= $cls($ap['saldo_periodo']) ?>"><?= $saldo($ap['saldo_periodo']) ?></div><div class="lbl">Saldo do mês</div></div>
    <div class="card"><div class="num"><?= count($sessoes) ?></div><div class="lbl">Dias trabalhados</div></div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('espelho', 18) ?>Cartão de ponto<?= $nome_func !== '' ? ' · ' . htmlspecialchars($nome_func) : '' ?></h2>
        <span class="sub mono"><?= date('d/m/Y', strtotime($inicio)) ?> a <?= date('d/m/Y', strtotime($fim)) ?></span>
    </div>
    <?php if ($linhas): ?>
    <div class="tbl-wrap">
    <table class="tbl espelho cartao">
        <thead>
            <tr>
                <th rowspan="2">Data</th>
                <th colspan="4" class="grp ini">Batidas</th>
                <th colspan="4" class="grp ini">Apuração do dia</th>
                <th rowspan="2" class="ini">Status</th>
            </tr>
            <tr>
                <th class="r ini">Entrada</th><th class="r">Saída interv.</th><th class="r">Retorno</th><th class="r">Saída</th>
                <th class="r ini">Trabalhado</th><th class="r">Ocioso</th><th class="r">Extra</th><th class="r">Saldo</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($linhas as $data_ref => $ln):
            $s  = $ln['sessao'] ?? null;
            $sd = $ln['ap'] ?? null;
            $ts = strtotime($data_ref); $w = (int)date('w', $ts);
            $sit = $sd['situacao'] ?? null;
        ?>
            <?php if ($s):
                $b = $batidas_por_dia[$data_ref] ?? [];
                $busca = fn($t) => current(array_filter($b, fn($x) => $x['tipo'] === $t));
            ?>
            <tr class="<?= ($w === 0 || $w === 6) ? 'fds' : '' ?>">
                <td class="dia"><?= date('d/m', $ts) ?><small><?= $dsem[$w] ?></small></td>
                <td class="r ini"><?= $hora($busca('entrada')) ?></td>
                <td class="r"><?= $hora($busca('saida_intervalo')) ?></td>
                <td class="r"><?= $hora($busca('retorno_intervalo')) ?></td>
                <td class="r"><?= $hora($busca('saida')) ?></td>
                <td class="r ini"><?= fmt_minutos($s['minutos_trabalhados']) ?></td>
                <td class="r <?= $s['minutos_ociosos'] > 0 ? 'ocioso' : 'zero' ?>"><?= fmt_minutos($s['minutos_ociosos']) ?></td>
                <td class="r <?= $s['minutos_extras'] > 0 ? 'extra' : 'zero' ?>"><?= fmt_minutos($s['minutos_extras']) ?></td>
                <td class="r saldo <?= $sd ? $cls($sd['saldo']) : '' ?>"><?= $sd ? $saldo($sd['saldo']) : '<span class="vazio">—</span>' ?></td>
                <td class="ini"><span class="status">
                    <span class="tag tag-<?= htmlspecialchars($s['status']) ?>"><?= $st_rot[$s['status']] ?? htmlspecialchars($s['status']) ?></span>
                    <?php if ($sit && isset($sit_cls[$sit])): ?><span class="tag <?= $sit_cls[$sit] ?>"><?= htmlspecialchars($sit_rot[$sit] ?? $sit) ?></span><?php endif; ?>
                </span></td>
            </tr>
            <?php else: // dia apurado sem batida: falta, falta abonada ou feriado ?>
            <tr class="<?= ($w === 0 || $w === 6) ? 'fds' : '' ?>">
                <td class="dia"><?= date('d/m', $ts) ?><small><?= $dsem[$w] ?></small></td>
                <td colspan="4" class="sem ini">sem batidas</td>
                <td class="r ini"><?= fmt_minutos($sd['minutos_trabalhados']) ?></td>
                <td class="r"><span class="vazio">—</span></td>
                <td class="r"><span class="vazio">—</span></td>
                <td class="r saldo <?= $cls($sd['saldo']) ?>"><?= $saldo($sd['saldo']) ?></td>
                <td class="ini">
                    <?php if (isset($sit_cls[$sit])): ?><span class="tag <?= $sit_cls[$sit] ?>"><?= htmlspecialchars($sit_rot[$sit] ?? $sit) ?></span><?php else: ?><span class="vazio"><?= htmlspecialchars((string)$sit) ?></span><?php endif; ?>
                    <?php if (!empty($sd['abono'])): ?>
                        <span class="abono" title="<?= htmlspecialchars($sd['abono']['motivo']) ?>"><?= htmlspecialchars(jus_label_tipo($sd['abono']['tipo'])) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('espelho', 28) ?>
        <h3>Sem registros neste mês</h3>
        <p>Nenhuma batida, falta ou feriado apurado no período. Escolha outro mês ou outro funcionário acima.</p>
    </div>
    <?php endif; ?>
</div>

</main></body></html>
