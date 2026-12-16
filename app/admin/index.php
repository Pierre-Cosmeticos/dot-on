<?php
$titulo = 'Visão geral'; $pagina = 'dashboard';
$dias_semana = ['domingo','segunda-feira','terça-feira','quarta-feira','quinta-feira','sexta-feira','sábado'];
$meses = [1=>'janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
$subtitulo = ucfirst($dias_semana[(int)date('w')]) . ', ' . date('j') . ' de ' . $meses[(int)date('n')] . ' de ' . date('Y');
$acoes_topo = '<div style="display:flex;gap:8px;flex-wrap:wrap">'
    . '<a href="espelho.php" class="btn btn-secondary">Espelho de ponto</a>'
    . '<a href="funcionarios.php" class="btn btn-primary">Cadastrar funcionário</a></div>';
require __DIR__ . '/_layout.php';

$emp_id = $user['empresa_id'];
$hoje = date('Y-m-d');

// Todas as queries filtram por empresa
$st = db()->prepare("SELECT COUNT(*) FROM dot_usuarios WHERE empresa_id=? AND perfil='funcionario' AND ativo=1");
$st->execute([$emp_id]);
$total_func = (int)$st->fetchColumn();

$st = db()->prepare("SELECT COUNT(*) FROM dot_batidas WHERE empresa_id=? AND DATE(momento)=? AND cancelada=0");
$st->execute([$emp_id, $hoje]);
$batidas_hoje = (int)$st->fetchColumn();

$st = db()->prepare("SELECT COUNT(*) FROM dot_horas_extras he JOIN dot_usuarios u ON u.id=he.usuario_id WHERE u.empresa_id=? AND he.status='pendente'");
$st->execute([$emp_id]);
$extras_pend = (int)$st->fetchColumn();
$jus_pend = (int)($badges['justificativas'] ?? 0);

// Situação de cada funcionário hoje: última batida do dia
$st = db()->prepare("SELECT u.id, u.nome_completo, u.funcao, b.tipo, b.momento, b.origem
    FROM dot_usuarios u
    LEFT JOIN dot_batidas b ON b.id = (
        SELECT b2.id FROM dot_batidas b2
        WHERE b2.usuario_id=u.id AND b2.empresa_id=u.empresa_id AND DATE(b2.momento)=? AND b2.cancelada=0
        ORDER BY b2.momento DESC LIMIT 1)
    WHERE u.empresa_id=? AND u.perfil='funcionario' AND u.ativo=1
    ORDER BY (b.id IS NULL), b.momento DESC, u.nome_completo
    LIMIT 12");
$st->execute([$hoje, $emp_id]);
$equipe = $st->fetchAll();

$st = db()->prepare("SELECT COUNT(DISTINCT usuario_id) FROM dot_batidas WHERE empresa_id=? AND DATE(momento)=? AND cancelada=0");
$st->execute([$emp_id, $hoje]);
$presentes = (int)$st->fetchColumn();

$st = db()->prepare("SELECT b.nsr, b.tipo, b.momento, b.origem, u.nome_completo
    FROM dot_batidas b JOIN dot_usuarios u ON u.id=b.usuario_id
    WHERE b.empresa_id=?
    ORDER BY b.momento DESC LIMIT 10");
$st->execute([$emp_id]);
$ultimas = $st->fetchAll();

// Batidas por dia nos últimos 14 dias (dados reais da empresa)
$st = db()->prepare("SELECT DATE(momento) AS dia, COUNT(*) AS n FROM dot_batidas
    WHERE empresa_id=? AND cancelada=0 AND momento >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
    GROUP BY DATE(momento)");
$st->execute([$emp_id]);
$por_dia = array_column($st->fetchAll(), 'n', 'dia');
$serie = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $serie[$d] = (int)($por_dia[$d] ?? 0);
}
$serie_max = max(1, max($serie));
$serie_total = array_sum($serie);

// Situação a partir da última batida do dia
$situacao = [
    'entrada'           => ['Trabalhando',   'tag-entrada'],
    'retorno_intervalo' => ['Trabalhando',   'tag-entrada'],
    'extra_inicio'      => ['Em hora extra', 'tag-extra_inicio'],
    'extra_fim'         => ['Trabalhando',   'tag-entrada'],
    'saida_intervalo'   => ['Em intervalo',  'tag-saida_intervalo'],
    'saida'             => ['Encerrou o dia','tag-saida'],
];
$origem_rotulo = ['web' => 'Navegador', 'desktop' => 'Agente Windows', 'agent' => 'Agente Windows', 'manual' => 'Ajuste manual'];

// Implantação (próximos passos) a partir de dados reais
$empresa_completa = $empresa && !empty($empresa['cnpj']) && !empty($empresa['endereco']) && !empty($empresa['cidade']);
$st = db()->prepare("SELECT COUNT(*) FROM dot_batidas WHERE empresa_id=?");
$st->execute([$emp_id]);
$tem_batidas = (int)$st->fetchColumn() > 0;
$passos = [
    [$total_func > 0,             'funcionarios.php', 'Cadastre seus funcionários', 'ou importe todos de uma planilha'],
    [$empresa_completa,           'empresa.php',      'Complete os dados da empresa', 'CNPJ e endereço saem no espelho e no AFD'],
    [!empty($empresa['cert_arquivo'] ?? null), 'certificado.php', 'Envie o certificado ICP', 'assina os arquivos fiscais'],
    [$tem_batidas,                'downloads.php',    'Registre a primeira batida', 'pelo portal no navegador ou pelo agente Windows'],
];
$passos_ok = count(array_filter(array_column($passos, 0)));
?>
<style>
.dash-grid{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(280px,1fr);gap:16px;align-items:start}
.dash-grid>div{min-width:0}
.team-list{list-style:none}
.team-list li{display:grid;grid-template-columns:32px 1fr auto;gap:12px;align-items:center;padding:9px 0;border-bottom:1px solid var(--border)}
.team-list li:last-child{border-bottom:none}
.team-list .av{width:32px;height:32px;border-radius:50%;background:var(--subtle);color:var(--muted);display:grid;place-items:center;font-weight:600;font-size:12.5px}
.team-list .nm{font-weight:500;color:var(--heading);line-height:1.3}
.team-list .sub{font-size:12.5px;color:var(--muted)}
.team-list .right{display:flex;align-items:center;gap:10px}
.team-list .right time{font-size:13px;color:var(--muted);font-variant-numeric:tabular-nums}
.team-list .ausente .nm{color:var(--muted);font-weight:400}
.meter{display:flex;align-items:baseline;gap:6px}
.meter small{font-size:14px;color:var(--muted);font-variant-numeric:tabular-nums}
.pend a{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--border);color:var(--text)}
.pend a:last-child{border-bottom:none}
.pend a:hover{text-decoration:none;color:var(--primary)}
.pend .count{font-weight:600;color:var(--violet);background:var(--violet-soft);border-radius:var(--r-pill);padding:0 8px;line-height:20px;font-size:12px;font-variant-numeric:tabular-nums}
.pend .zero{color:var(--faint);font-variant-numeric:tabular-nums}
.steps a{font-weight:500}
.steps small{display:block;color:var(--muted);font-size:12.5px}
.chart{display:grid;grid-template-columns:repeat(14,1fr);gap:6px;align-items:end;height:132px;padding-top:4px}
.chart .col{display:flex;flex-direction:column;align-items:center;height:100%;gap:6px;min-width:0}
.chart .bar-wrap{flex:1;width:100%;display:flex;align-items:flex-end;justify-content:center;min-height:0}
.chart .bar{width:100%;max-width:28px;border-radius:4px 4px 2px 2px;background:var(--primary);min-height:2px}
.chart .bar.zero{background:var(--border)}
.chart .col:hover .bar{background:var(--primary-dark)}
.chart .col:hover .bar.zero{background:var(--border-strong)}
.chart .d{font-size:11px;color:var(--faint);font-variant-numeric:tabular-nums;white-space:nowrap}
.chart .col.hoje .d{color:var(--heading);font-weight:600}
.chart-total{font-size:13px;color:var(--muted)}
.chart-total strong{color:var(--heading);font-weight:600;font-variant-numeric:tabular-nums}
@media(max-width:1100px){.dash-grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:600px){.hide-sm{display:none}.chart{gap:3px}.chart .col:nth-child(odd) .d{visibility:hidden}}
</style>

<?php if (!empty($_GET['msg']) && $_GET['msg']==='senha_trocada'): ?>
<div class="notice ok" role="status"><span style="display:flex;align-items:center"><?= icon('check', 17) ?><span><strong>Senha alterada.</strong> Você já está usando a nova senha.</span></span></div>
<?php endif; ?>

<div class="cards">
    <div class="card">
        <div class="card-ic"><?= icon('funcionarios', 16) ?><span class="lbl" style="margin:0">Bateram ponto hoje</span></div>
        <div class="meter"><span class="num"><?= $presentes ?></span><small>/ <?= $total_func ?></small></div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('batidas', 16) ?><span class="lbl" style="margin:0">Batidas hoje</span></div>
        <div class="num"><?= $batidas_hoje ?></div>
    </div>
    <div class="card <?= $extras_pend ? 'alert-card' : '' ?>">
        <div class="card-ic"><?= icon('extras', 16) ?><span class="lbl" style="margin:0">Horas extras a aprovar</span></div>
        <div class="num"><?= $extras_pend ?></div>
    </div>
    <div class="card <?= $jus_pend ? 'alert-card' : '' ?>">
        <div class="card-ic"><?= icon('justificativas', 16) ?><span class="lbl" style="margin:0">Justificativas a analisar</span></div>
        <div class="num"><?= $jus_pend ?></div>
    </div>
</div>

<div class="dash-grid">
    <div>
        <section class="panel">
            <div class="panel-head">
                <h2><?= icon('relatorios', 18) ?>Batidas nos últimos 14 dias</h2>
                <span class="chart-total"><strong><?= $serie_total ?></strong> no período</span>
            </div>
            <div class="chart" role="img" aria-label="Batidas por dia nos últimos 14 dias, total de <?= $serie_total ?>">
                <?php foreach ($serie as $d => $n): ?>
                <div class="col <?= $d === $hoje ? 'hoje' : '' ?>" title="<?= date('d/m', strtotime($d)) ?>: <?= $n ?> batida(s)">
                    <div class="bar-wrap"><div class="bar <?= $n ? '' : 'zero' ?>" style="height:<?= $n ? max(4, round($n / $serie_max * 100)) : 2 ?>%"></div></div>
                    <span class="d"><?= date('d/m', strtotime($d)) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2><?= icon('funcionarios', 18) ?>Equipe hoje</h2>
                <a href="batidas.php" class="btn btn-ghost btn-sm">Ver batidas <?= icon('arrow-right', 15) ?></a>
            </div>
            <?php if ($equipe): ?>
            <ul class="team-list">
                <?php foreach ($equipe as $f):
                    $ini = mb_strtoupper(mb_substr(trim($f['nome_completo']), 0, 1));
                    $sit = $f['tipo'] ? ($situacao[$f['tipo']] ?? ['Registrou ponto', 'tag-aberta']) : null; ?>
                <li class="<?= $sit ? '' : 'ausente' ?>">
                    <span class="av" aria-hidden="true"><?= htmlspecialchars($ini) ?></span>
                    <div>
                        <div class="nm"><?= htmlspecialchars($f['nome_completo']) ?></div>
                        <div class="sub"><?= $sit ? htmlspecialchars($origem_rotulo[$f['origem']] ?? $f['origem']) : htmlspecialchars($f['funcao'] ?: 'Sem registro hoje') ?></div>
                    </div>
                    <div class="right">
                        <?php if ($sit): ?>
                            <span class="tag <?= $sit[1] ?>"><?= $sit[0] ?></span>
                            <time datetime="<?= date('c', strtotime($f['momento'])) ?>"><?= date('H:i', strtotime($f['momento'])) ?></time>
                        <?php else: ?>
                            <span class="tag tag-encerrada">Sem registro</span>
                        <?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($total_func > count($equipe)): ?><p style="margin-top:10px;font-size:13px;color:var(--muted)">Mostrando <?= count($equipe) ?> de <?= $total_func ?>. <a href="funcionarios.php">Ver todos</a></p><?php endif; ?>
            <?php else: ?>
            <div class="empty-state">
                <?= icon('funcionarios', 28) ?>
                <h3>Nenhum funcionário ainda</h3>
                <p>Cadastre a equipe para acompanhar quem já bateu ponto, presencial ou em home office.</p>
                <p style="margin-top:14px"><a class="btn btn-primary" href="funcionarios.php">Cadastrar funcionário</a></p>
            </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><h2><?= icon('batidas', 18) ?>Últimas batidas</h2></div>
            <div class="tbl-wrap">
            <table class="tbl">
                <thead><tr><th>Funcionário</th><th>Tipo</th><th class="hide-sm">Origem</th><th style="text-align:right">Momento</th><th class="hide-sm" style="text-align:right">NSR</th></tr></thead>
                <tbody>
                <?php foreach ($ultimas as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars($b['nome_completo']) ?></td>
                        <td><span class="tag tag-<?= htmlspecialchars($b['tipo']) ?>"><?= str_replace('_',' ',htmlspecialchars($b['tipo'])) ?></span></td>
                        <td class="hide-sm" style="color:var(--muted)"><?= htmlspecialchars($origem_rotulo[$b['origem']] ?? $b['origem']) ?></td>
                        <td style="text-align:right;white-space:nowrap"><time class="t" datetime="<?= date('c', strtotime($b['momento'])) ?>"><?= date('d/m H:i', strtotime($b['momento'])) ?></time></td>
                        <td class="hide-sm" style="text-align:right"><code><?= str_pad($b['nsr'], 9, '0', STR_PAD_LEFT) ?></code></td>
                    </tr>
                <?php endforeach; if (!$ultimas): ?>
                    <tr><td colspan="5" class="empty">Nenhuma batida ainda. Seus funcionários podem bater ponto pelo <strong>portal no navegador</strong> ou pelo <a href="downloads.php">agente Windows</a>.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
        </section>
    </div>

    <div>
        <section class="panel pend">
            <h2><?= icon('inbox', 18) ?>Precisa da sua atenção</h2>
            <a href="horas_extras.php"><span>Horas extras pendentes</span><span class="<?= $extras_pend ? 'count' : 'zero' ?>"><?= $extras_pend ?></span></a>
            <a href="justificativas.php"><span>Justificativas e correções</span><span class="<?= $jus_pend ? 'count' : 'zero' ?>"><?= $jus_pend ?></span></a>
            <a href="ajuste_ponto.php"><span>Ajustar uma batida</span><?= icon('arrow-right', 16) ?></a>
        </section>

        <?php if ($passos_ok < count($passos)): ?>
        <section class="panel">
            <div class="panel-head">
                <h2><?= icon('rocket', 18) ?>Implantação</h2>
                <span class="t" style="font-size:13px;color:var(--muted)"><?= $passos_ok ?>/<?= count($passos) ?></span>
            </div>
            <ol class="steps">
                <?php foreach ($passos as [$ok, $href, $txt, $dica]): ?>
                <li class="<?= $ok ? 'done' : '' ?>"><div><a href="<?= $href ?>"><?= $txt ?></a><small><?= $dica ?></small></div></li>
                <?php endforeach; ?>
            </ol>
        </section>
        <?php endif; ?>

    </div>
</div>

</main></body></html>
