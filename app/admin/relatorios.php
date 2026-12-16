<?php
$titulo = 'Relatórios e exportação'; $pagina = 'relatorios';

$inicio = $_GET['inicio'] ?? date('Y-m-01');
$fim    = $_GET['fim']    ?? date('Y-m-t');

// Cabeçalho: período em texto e os arquivos fiscais do mesmo período.
require_once __DIR__ . '/../includes/icons.php';
$fmt_d = fn($iso) => ($t = strtotime((string)$iso)) ? date('d/m/Y', $t) : (string)$iso;
$q_periodo = htmlspecialchars(http_build_query(['inicio' => $inicio, 'fim' => $fim]));
$subtitulo = 'Horas da equipe de ' . $fmt_d($inicio) . ' a ' . $fmt_d($fim) . ' e arquivos fiscais AFD/AEJ do mesmo período.';
$acoes_topo = '<div style="display:flex;gap:8px;flex-wrap:wrap">'
    . '<a href="export_afd.php?' . $q_periodo . '" class="btn btn-secondary" title="Arquivo Fonte de Dados (Portaria 671)">' . icon('downloads', 16) . 'Exportar AFD</a>'
    . '<a href="export_aej.php?' . $q_periodo . '" class="btn btn-secondary" title="Arquivo Eletrônico de Jornada (Portaria 671)">' . icon('downloads', 16) . 'Exportar AEJ</a>'
    . '</div>';
require __DIR__ . '/_layout.php';

// Estatísticas gerais
$stmt = db()->prepare("SELECT
    COUNT(DISTINCT s.usuario_id) AS funcs_ativos,
    COUNT(s.id) AS sessoes,
    SUM(s.minutos_trabalhados) AS min_trab,
    SUM(s.minutos_ociosos) AS min_ocio,
    SUM(s.minutos_extras) AS min_extra
    FROM dot_sessoes s JOIN dot_usuarios u ON u.id=s.usuario_id
    WHERE u.empresa_id=? AND s.data_ref BETWEEN ? AND ?");
$stmt->execute([$user['empresa_id'], $inicio, $fim]);
$g = $stmt->fetch();

// Ranking por funcionário
$stmt = db()->prepare("SELECT u.nome_completo, u.matricula,
    SUM(s.minutos_trabalhados) AS trab,
    SUM(s.minutos_ociosos) AS ocio,
    SUM(s.minutos_extras) AS extra,
    COUNT(s.id) AS dias
    FROM dot_sessoes s JOIN dot_usuarios u ON u.id=s.usuario_id
    WHERE u.empresa_id=? AND s.data_ref BETWEEN ? AND ?
    GROUP BY u.id ORDER BY trab DESC");
$stmt->execute([$user['empresa_id'], $inicio, $fim]);
$ranking = $stmt->fetchAll();

// Série por dia (para gráfico)
$stmt = db()->prepare("SELECT s.data_ref,
    SUM(s.minutos_trabalhados) AS trab,
    SUM(s.minutos_ociosos) AS ocio,
    SUM(s.minutos_extras) AS extra
    FROM dot_sessoes s JOIN dot_usuarios u ON u.id=s.usuario_id
    WHERE u.empresa_id=? AND s.data_ref BETWEEN ? AND ?
    GROUP BY s.data_ref ORDER BY s.data_ref");
$stmt->execute([$user['empresa_id'], $inicio, $fim]);
$serie = $stmt->fetchAll();
?>
<style>
/* Cores das séries do gráfico (validadas p/ daltonismo e contraste nos dois temas). */
:root{--chart-trab:#3a5bd0;--chart-ocio:#b87300;--chart-extra:#a24a9e}
:root[data-theme="dark"]{--chart-trab:#7896ee;--chart-ocio:#c88a1a;--chart-extra:#b8509f}
.sw{display:inline-block;width:10px;height:10px;border-radius:3px;flex-shrink:0}
.sw.trab{background:var(--chart-trab)}.sw.ocio{background:var(--chart-ocio)}.sw.extra{background:var(--chart-extra)}
.card .lbl.lg{display:flex;align-items:center;gap:7px}
.cards.rk{grid-template-columns:repeat(auto-fit,minmax(160px,1fr))}
.grafico-box{position:relative;height:300px}
.dados-dia{margin-top:14px;border-top:1px solid var(--border);padding-top:12px}
.dados-dia summary{cursor:pointer;font-size:13.5px;font-weight:600;color:var(--primary);width:max-content;border-radius:var(--r-sm)}
.dados-dia[open] summary{margin-bottom:8px}
.rel .r{text-align:right}
.rel td.r{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:13px}
.rel .pos-n{font-family:var(--font-mono);color:var(--muted);font-size:12.5px;width:1%}
.rel td.nome{font-weight:600;color:var(--heading);white-space:nowrap}
@media(max-width:600px){.grafico-box{height:240px}}
</style>

<form method="get" class="form-inline">
    <label>Início <input type="date" name="inicio" value="<?= htmlspecialchars($inicio) ?>"></label>
    <label>Fim <input type="date" name="fim" value="<?= htmlspecialchars($fim) ?>"></label>
    <button class="btn btn-primary"><?= icon('filter', 16) ?>Filtrar</button>
</form>

<div class="cards rk">
    <div class="card"><div class="num"><?= (int)$g['funcs_ativos'] ?></div><div class="lbl">Funcionários com registro</div></div>
    <div class="card"><div class="num"><?= (int)$g['sessoes'] ?></div><div class="lbl">Dias trabalhados</div></div>
    <div class="card"><div class="num"><?= fmt_minutos((int)$g['min_trab']) ?></div><div class="lbl lg"><span class="sw trab" aria-hidden="true"></span>Horas trabalhadas</div></div>
    <div class="card"><div class="num"><?= fmt_minutos((int)$g['min_ocio']) ?></div><div class="lbl lg"><span class="sw ocio" aria-hidden="true"></span>Ociosidade total</div></div>
    <div class="card"><div class="num"><?= fmt_minutos((int)$g['min_extra']) ?></div><div class="lbl lg"><span class="sw extra" aria-hidden="true"></span>Horas extras</div></div>
</div>

<div class="panel">
    <h2><?= icon('relatorios', 18) ?>Distribuição diária</h2>
    <?php if ($serie): ?>
        <div class="grafico-box"><canvas id="grafico" role="img" aria-label="Gráfico de barras empilhadas com horas trabalhadas, ociosas e extras por dia"></canvas></div>
        <details class="dados-dia">
            <summary>Ver os números por dia</summary>
            <div class="tbl-wrap">
            <table class="tbl rel">
                <thead><tr><th>Dia</th><th class="r">Trabalhadas</th><th class="r">Ociosas</th><th class="r">Extras</th></tr></thead>
                <tbody>
                <?php foreach ($serie as $d): ?>
                    <tr><td class="mono"><?= $fmt_d($d['data_ref']) ?></td><td class="r"><?= fmt_minutos((int)$d['trab']) ?></td><td class="r"><?= fmt_minutos((int)$d['ocio']) ?></td><td class="r"><?= fmt_minutos((int)$d['extra']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </details>
    <?php else: ?>
        <div class="empty-state">
            <?= icon('relatorios', 28) ?>
            <h3>Sem horas registradas no período</h3>
            <p>O gráfico aparece quando houver batidas entre <?= htmlspecialchars($fmt_d($inicio)) ?> e <?= htmlspecialchars($fmt_d($fim)) ?>. Ajuste as datas acima.</p>
        </div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('funcionarios', 18) ?>Horas por funcionário</h2>
    <?php if ($ranking): ?>
    <div class="tbl-wrap">
    <table class="tbl rel">
        <thead><tr><th class="pos-n">#</th><th>Funcionário</th><th>Matrícula</th><th class="r">Dias</th><th class="r">Trabalhadas</th><th class="r">Ociosas</th><th class="r">Extras</th></tr></thead>
        <tbody>
        <?php foreach ($ranking as $i => $r): ?>
            <tr>
                <td class="pos-n"><?= $i+1 ?></td>
                <td class="nome"><?= htmlspecialchars($r['nome_completo']) ?></td>
                <td><code><?= htmlspecialchars((string)$r['matricula']) ?></code></td>
                <td class="r"><?= $r['dias'] ?></td>
                <td class="r"><?= fmt_minutos((int)$r['trab']) ?></td>
                <td class="r"><?= fmt_minutos((int)$r['ocio']) ?></td>
                <td class="r"><?= fmt_minutos((int)$r['extra']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
        <div class="empty-state">
            <?= icon('funcionarios', 28) ?>
            <h3>Ninguém registrou ponto no período</h3>
            <p>Quando a equipe começar a bater o ponto, o total de cada pessoa aparece aqui.</p>
        </div>
    <?php endif; ?>
</div>

<?php if ($serie): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function(){
    const dados = <?= json_encode($serie) ?>;
    const el = document.getElementById('grafico');
    if (!el || typeof Chart === 'undefined') return;
    const root = document.documentElement;
    const css = n => getComputedStyle(root).getPropertyValue(n).trim();
    const hhmm = h => { const m = Math.round(h * 60); return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); };
    // data_ref = 'AAAA-MM-DD': monta o rótulo direto da string (evita o deslocamento de fuso do new Date()).
    const rotulo = s => s.slice(8, 10) + '/' + s.slice(5, 7);
    const serie = (label, key, cor) => ({
        label, data: dados.map(d => +(d[key] / 60).toFixed(2)),
        backgroundColor: css(cor), borderColor: css('--card'), borderWidth: {top: 2}, borderSkipped: 'bottom',
        maxBarThickness: 28, _cor: cor
    });
    Chart.defaults.font.family = css('--font-sans');
    Chart.defaults.font.size = 12;
    const chart = new Chart(el, {
        type: 'bar',
        data: {
            labels: dados.map(d => rotulo(d.data_ref)),
            datasets: [
                serie('Trabalhadas', 'trab', '--chart-trab'),
                serie('Ociosas', 'ocio', '--chart-ocio'),
                serie('Extras', 'extra', '--chart-extra'),
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            interaction: {mode: 'index', intersect: false},
            plugins: {
                legend: {position: 'top', align: 'start', labels: {boxWidth: 10, boxHeight: 10, useBorderRadius: true, borderRadius: 3, padding: 16}},
                tooltip: {
                    padding: 10, cornerRadius: 8, boxPadding: 4, usePointStyle: true,
                    titleFont: {weight: '600'}, bodyFont: {family: css('--font-mono')},
                    callbacks: {label: c => ' ' + c.dataset.label + ': ' + hhmm(c.parsed.y)}
                }
            },
            scales: {
                x: {stacked: true, grid: {display: false}, border: {display: false}},
                y: {stacked: true, beginAtZero: true, border: {display: false},
                    title: {display: true, text: 'Horas'},
                    ticks: {font: {family: css('--font-mono')}, maxTicksLimit: 6}}
            }
        }
    });
    function aplicarTema(){
        const muted = css('--muted'), grid = css('--border'), card = css('--card');
        chart.data.datasets.forEach(ds => { ds.backgroundColor = css(ds._cor); ds.borderColor = card; });
        chart.options.color = muted;
        chart.options.scales.x.ticks.color = muted;
        chart.options.scales.y.ticks.color = muted;
        chart.options.scales.y.title.color = muted;
        chart.options.scales.y.grid.color = grid;
        chart.options.plugins.legend.labels.color = css('--text');
        Object.assign(chart.options.plugins.tooltip, {
            backgroundColor: card, titleColor: css('--heading'), bodyColor: css('--text'),
            borderColor: css('--border-strong'), borderWidth: 1
        });
        chart.update('none');
    }
    aplicarTema();
    new MutationObserver(aplicarTema).observe(root, {attributes: true, attributeFilter: ['data-theme']});
})();
</script>
<?php endif; ?>

</main></body></html>
