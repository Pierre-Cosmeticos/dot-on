<?php
$titulo = 'Ajuste de ponto e jornada'; $pagina = 'ajuste_ponto';
$subtitulo = 'Corrija, anule ou inclua batidas de um funcionário e defina a jornada de cada dia da semana.';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/ajuste_ponto.php';

// Função restrita a gestores/admins
if (!in_array($user['perfil'], ['admin','gestor','rh'], true)) {
    echo '<div class="alert alert-erro">Acesso restrito a gestores e administradores.</div></main></body></html>';
    exit;
}

$emp_id = (int)$user['empresa_id'];
$msg = ''; $msg_tipo = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'add_batida') {
        $r = ap_adicionar_batida($emp_id, (int)$_POST['usuario_id'], $_POST['tipo'] ?? '',
            $_POST['data'] ?? '', $_POST['hora'] ?? '', (int)$user['id'], trim($_POST['motivo'] ?? ''));
    } elseif ($acao === 'anular') {
        $r = ap_anular_batida((int)$_POST['batida_id'], $emp_id, (int)$user['id'], trim($_POST['motivo'] ?? ''));
    } elseif ($acao === 'corrigir') {
        $r = ap_corrigir_horario((int)$_POST['batida_id'], $emp_id, $_POST['nova_hora'] ?? '', (int)$user['id'], trim($_POST['motivo'] ?? ''));
    } elseif ($acao === 'salvar_jornada') {
        $r = ap_salvar_jornada((int)$_POST['usuario_id'], $emp_id, $_POST, (int)$user['id']);
    } else {
        $r = ['ok'=>false, 'msg'=>'Ação inválida.'];
    }
    $msg = $r['msg']; $msg_tipo = $r['ok'] ? 'ok' : 'error';
}

// Filtros (mantém o funcionário/data selecionados após qualquer ação POST)
$func = (int)($_GET['func'] ?? $_POST['func'] ?? $_POST['usuario_id'] ?? 0);
$data = $_GET['data'] ?? $_POST['data'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) $data = date('Y-m-d');

$funcs = db()->prepare("SELECT id, nome_completo, matricula FROM dot_usuarios WHERE empresa_id=? AND ativo=1 ORDER BY nome_completo");
$funcs->execute([$emp_id]); $funcs = $funcs->fetchAll();

// Só aceita funcionário da própria empresa (a lista $funcs já é filtrada)
$func_nome = '';
foreach ($funcs as $f) if ((int)$f['id'] === $func) $func_nome = $f['nome_completo'];
if ($func && $func_nome === '') $func = 0;

$batidas = $func ? ap_batidas_do_dia($emp_id, $func, $data) : [];
$jornada_dias = $func ? jornada_listar($func) : [];

$ICON = ['entrada'=>icon('login',17),'saida_intervalo'=>icon('pause',17),'retorno_intervalo'=>icon('play',17),'saida'=>icon('logout',17)];
?>
<style>
/* Linha de batida = uma linha do cartão de ponto */
.ap-lista{border-top:1px solid var(--border)}
.ap-batida{display:grid;grid-template-columns:auto auto 1fr auto;align-items:center;gap:6px 14px;padding:12px 8px;border-bottom:1px solid var(--border)}
.ap-batida .ap-ic{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;border:1px solid var(--border-strong);color:var(--muted);flex-shrink:0}
.ap-ic.entrada{color:var(--success)}.ap-ic.saida{color:var(--danger)}
.ap-ic.saida_intervalo,.ap-ic.retorno_intervalo{color:var(--warn)}
.ap-batida .hora{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:20px;font-weight:500;color:var(--heading);letter-spacing:-.02em;min-width:4.2ch;text-align:right}
.ap-batida .det{min-width:0}
.ap-batida .tipo{font-weight:600;color:var(--heading);display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.ap-batida .sub{font-size:12.5px;color:var(--muted);margin-top:2px}
.ap-batida .sub .mono{color:var(--text)}
.ap-batida .acts{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end}
.ap-lista .ap-batida.anulada{background:color-mix(in srgb,var(--danger-soft) 55%,transparent);border-color:var(--border)}
.ap-lista .ap-batida.anulada .hora{text-decoration:line-through;text-decoration-thickness:1.5px;color:var(--muted)}
.ap-batida.anulada .ap-ic{color:var(--faint)}
.tag-anulada{color:var(--danger);background:var(--danger-soft);border-color:transparent;text-transform:none}
.mini-form{display:none;grid-column:2 / -1;gap:8px;align-items:center;flex-wrap:wrap;padding:12px;margin-top:4px;background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md)}
.mini-form.show{display:flex}
.mini-form .mf-lbl{font-size:12.5px;font-weight:600;color:var(--muted);width:100%}
.mini-form input[type=text]{flex:1;min-width:200px}
.ap-batida .btn-anular:hover{color:var(--danger);border-color:color-mix(in srgb,var(--danger) 45%,transparent);background:var(--danger-soft)}
.panel .form-inline{background:none;border:0;box-shadow:none;padding:0;margin:0}
.panel .form-inline .grow{flex:1;min-width:220px}
.panel .form-inline .grow input{width:100%}
.panel-sub{color:var(--muted);font-size:13.5px;margin:-6px 0 14px;max-width:72ch}
.jornada-tbl td,.jornada-tbl th{vertical-align:middle;padding:8px 10px}
.jornada-tbl th.c,.jornada-tbl td.c{text-align:center}
.jornada-tbl input[type=time],.jornada-tbl input[type=number]{min-height:36px;padding:6px 9px;font-family:var(--font-mono);font-size:13.5px}
.jornada-tbl input[type=number]{width:90px}
.jrow.folga td{background:var(--subtle)}
.jrow.folga input[type=time],.jrow.folga input[type=number]{opacity:.55}
.jrow.folga td:first-child strong{color:var(--muted)}
.jornada-foot{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:14px}
.jornada-foot p{font-size:13px;color:var(--muted);max-width:70ch}
@media(max-width:600px){
    .ap-batida{grid-template-columns:auto 1fr auto}
    .ap-batida .det{grid-column:1 / -1;order:3}
    .mini-form{grid-column:1 / -1}
    .ap-batida .acts .lbl{display:none}
    .ap-batida .hora{text-align:left}
}
</style>

<?php if ($msg): ?><div class="alert alert-<?= $msg_tipo==='ok'?'ok':'erro' ?>" role="status"><?= icon($msg_tipo==='ok' ? 'check' : 'alert', 17) ?><span><?= htmlspecialchars($msg) ?></span></div><?php endif; ?>

<div class="alert alert-info">
    <?= icon('shield', 17) ?>
    <span>Todo ajuste fica <strong>registrado na auditoria</strong>. Anular uma batida <strong>não a apaga</strong>: ela sai do espelho e do cálculo de horas, mas continua no arquivo fiscal (AFD) para preservar a integridade legal (Portaria MTP 671).</span>
</div>

<form method="get" class="form-inline">
    <label>Funcionário
        <select name="func" required>
            <option value="0">Selecione um funcionário</option>
            <?php foreach ($funcs as $f): ?>
                <option value="<?= $f['id'] ?>" <?= $func===(int)$f['id']?'selected':'' ?>><?= htmlspecialchars($f['nome_completo']) ?> (<?= htmlspecialchars($f['matricula']) ?>)</option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Data <input type="date" name="data" value="<?= htmlspecialchars($data) ?>" max="<?= date('Y-m-d') ?>"></label>
    <button class="btn btn-primary"><?= icon('search', 16) ?>Ver batidas</button>
</form>

<?php if ($func): ?>

    <!-- BATIDAS DO DIA -->
    <div class="panel">
        <h2><?= icon('batidas', 18) ?><span>Batidas de <?= htmlspecialchars($func_nome) ?> em <time class="mono"><?= date('d/m/Y', strtotime($data)) ?></time></span></h2>

        <?php if (!$batidas): ?>
            <div class="empty-state">
                <?= icon('batidas', 28) ?>
                <h3>Nenhuma batida neste dia</h3>
                <p>Se o funcionário esqueceu de bater o ponto, inclua o horário abaixo em “Adicionar batida”.</p>
            </div>
        <?php else: ?>
        <div class="ap-lista">
        <?php foreach ($batidas as $b):
            $anulada = (int)($b['cancelada'] ?? 0) === 1; ?>
            <div class="ap-batida <?= $anulada?'anulada':'' ?>">
                <div class="ap-ic <?= htmlspecialchars($b['tipo']) ?>"><?= $ICON[$b['tipo']] ?? icon('clock', 17) ?></div>
                <time class="hora" datetime="<?= htmlspecialchars($b['momento']) ?>"><?= date('H:i', strtotime($b['momento'])) ?></time>
                <div class="det">
                    <div class="tipo"><?= jus_label_tipo($b['tipo']) ?><?php if ($anulada): ?> <span class="tag tag-anulada">Anulada</span><?php endif; ?><?php if ($b['extemporanea']): ?> <span class="tag tag-pendente">Extemporânea</span><?php endif; ?></div>
                    <div class="sub">NSR <span class="mono"><?= str_pad($b['nsr'],6,'0',STR_PAD_LEFT) ?></span> · origem <?= htmlspecialchars($b['origem']) ?>
                        <?php if ($anulada): ?><br>Motivo da anulação: <?= htmlspecialchars($b['cancelada_motivo']) ?><?php if ($b['cancelada_em']): ?> · <span class="mono"><?= date('d/m H:i',strtotime($b['cancelada_em'])) ?></span><?php endif; ?><?php endif; ?>
                    </div>
                </div>
                <?php if (!$anulada): ?>
                <div class="acts">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="toggle('corr-<?= $b['id'] ?>')" title="Corrigir horário" aria-controls="corr-<?= $b['id'] ?>"><?= icon('edit', 15) ?><span class="lbl">Corrigir</span></button>
                    <button type="button" class="btn btn-secondary btn-sm btn-anular" onclick="toggle('anul-<?= $b['id'] ?>')" title="Anular (bateu por engano)" aria-controls="anul-<?= $b['id'] ?>"><?= icon('x', 15) ?><span class="lbl">Anular</span></button>
                </div>
                <form method="post" class="mini-form" id="corr-<?= $b['id'] ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="acao" value="corrigir">
                    <input type="hidden" name="batida_id" value="<?= $b['id'] ?>">
                    <input type="hidden" name="func" value="<?= $func ?>"><input type="hidden" name="data" value="<?= $data ?>">
                    <span class="mf-lbl">Corrigir o horário desta batida</span>
                    <input type="time" name="nova_hora" value="<?= date('H:i', strtotime($b['momento'])) ?>" required aria-label="Novo horário">
                    <input type="text" name="motivo" placeholder="Motivo da correção" required aria-label="Motivo da correção">
                    <button class="btn btn-sm btn-primary"><?= icon('save', 15) ?>Salvar horário</button>
                </form>
                <form method="post" class="mini-form" id="anul-<?= $b['id'] ?>" onsubmit="return confirm('Anular esta batida? Ela sairá do espelho e do cálculo de horas.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="acao" value="anular">
                    <input type="hidden" name="batida_id" value="<?= $b['id'] ?>">
                    <input type="hidden" name="func" value="<?= $func ?>"><input type="hidden" name="data" value="<?= $data ?>">
                    <span class="mf-lbl">Anular esta batida (continua no AFD, sai do espelho)</span>
                    <input type="text" name="motivo" placeholder="Motivo da anulação (bateu por engano, etc.)" required aria-label="Motivo da anulação">
                    <button class="btn btn-sm btn-danger">Confirmar anulação</button>
                </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ADICIONAR BATIDA -->
    <div class="panel">
        <h2><?= icon('plus', 18) ?>Adicionar batida</h2>
        <p class="panel-sub">Para quando o funcionário esqueceu de bater. A batida entra na cadeia fiscal com um novo NSR e fica marcada como ajuste do gestor.</p>
        <form method="post" class="form-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="add_batida">
            <input type="hidden" name="usuario_id" value="<?= $func ?>">
            <input type="hidden" name="func" value="<?= $func ?>">
            <label>Data <input type="date" name="data" value="<?= htmlspecialchars($data) ?>" max="<?= date('Y-m-d') ?>" required></label>
            <label>Batida
                <select name="tipo" required>
                    <option value="entrada">Entrada</option>
                    <option value="saida_intervalo">Saída p/ intervalo</option>
                    <option value="retorno_intervalo">Retorno do intervalo</option>
                    <option value="saida">Saída</option>
                </select>
            </label>
            <label>Horário <input type="time" name="hora" required></label>
            <label class="grow">Motivo <input type="text" name="motivo" placeholder="Esqueceu de bater, etc." required></label>
            <button class="btn btn-primary"><?= icon('plus', 16) ?>Adicionar batida</button>
        </form>
    </div>

    <!-- JORNADA DO FUNCIONÁRIO POR DIA DA SEMANA -->
    <div class="panel">
        <h2><?= icon('clock', 18) ?>Jornada de <?= htmlspecialchars($func_nome) ?></h2>
        <p class="panel-sub">Cada funcionário tem a sua jornada. O <strong>almoço é uma duração</strong> em minutos: o funcionário cumpre o tempo quando quiser, sem horário fixo.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_jornada">
            <input type="hidden" name="usuario_id" value="<?= $func ?>">
            <input type="hidden" name="func" value="<?= $func ?>"><input type="hidden" name="data" value="<?= $data ?>">
            <div class="tbl-wrap">
            <table class="tbl jornada-tbl">
                <thead><tr>
                    <th>Dia</th><th class="c">Trabalha</th><th>Entrada</th><th>Saída</th><th>Almoço (min)</th><th>Carga (min)</th>
                </tr></thead>
                <tbody>
                <?php foreach (AP_DOW_ORDEM as $dow): $d = $jornada_dias[$dow] ?? []; $trab = (int)($d['trabalha'] ?? 0) === 1;
                    $v = fn($k) => !empty($d[$k]) ? substr($d[$k],0,5) : ''; ?>
                    <tr class="jrow <?= $trab?'':'folga' ?>">
                        <td><strong><?= AP_DOW_LABEL[$dow] ?></strong></td>
                        <td class="c"><input type="checkbox" class="chk-trab" name="d_trab[<?= $dow ?>]" value="1" <?= $trab?'checked':'' ?> aria-label="<?= AP_DOW_LABEL[$dow] ?>: trabalha" onchange="this.closest('tr').classList.toggle('folga',!this.checked)"></td>
                        <td><input type="time" name="d_ent[<?= $dow ?>]" value="<?= $v('entrada') ?>" aria-label="<?= AP_DOW_LABEL[$dow] ?>: entrada"></td>
                        <td><input type="time" name="d_sai[<?= $dow ?>]" value="<?= $v('saida') ?>" aria-label="<?= AP_DOW_LABEL[$dow] ?>: saída"></td>
                        <td><input type="number" name="d_almoco[<?= $dow ?>]" value="<?= isset($d['almoco_minutos'])&&$d['almoco_minutos']!==null?(int)$d['almoco_minutos']:'' ?>" min="0" max="480" placeholder="60" aria-label="<?= AP_DOW_LABEL[$dow] ?>: almoço em minutos"></td>
                        <td><input type="number" name="d_carga[<?= $dow ?>]" value="<?= isset($d['carga_minutos'])&&$d['carga_minutos']!==null?(int)$d['carga_minutos']:'' ?>" min="0" max="1440" placeholder="auto" aria-label="<?= AP_DOW_LABEL[$dow] ?>: carga em minutos"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="jornada-foot">
                <p>Desmarque <strong>Trabalha</strong> nos dias de folga. Carga em branco é calculada como saída − entrada − almoço.</p>
                <button class="btn btn-primary"><?= icon('save', 16) ?>Salvar jornada</button>
            </div>
        </form>
    </div>

<?php else: ?>
<div class="panel">
    <div class="empty-state">
        <?= icon('ajuste', 28) ?>
        <h3>Escolha um funcionário para começar</h3>
        <p>Selecione o funcionário e a data acima para ver as batidas do dia, corrigir horários, anular registros feitos por engano ou ajustar a jornada.</p>
    </div>
</div>
<?php endif; ?>

<script>
function toggle(id){ var el=document.getElementById(id); if(el) el.classList.toggle('show'); }
</script>

</main></body></html>
