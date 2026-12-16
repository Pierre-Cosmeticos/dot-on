<?php
/**
 * Espelho de Ponto - HTML imprimível (browser → "Salvar como PDF")
 * Solução leve e sem dependência externa.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/justificativas.php';
require_once __DIR__ . '/../includes/banco_horas.php';
$user = requer_login();
batidas_garantir_cancelamento();

// Restringe à empresa do usuário logado (mesma regra do espelho.php).
// Perfis comuns só baixam o próprio espelho (o PDF expõe CPF/PIS).
$func = (int)($_GET['func'] ?? $user['id']);
if (!in_array($user['perfil'], ['admin','rh','gestor'])) { $func = (int)$user['id']; }
$st = db()->prepare("SELECT id FROM dot_usuarios WHERE id=? AND empresa_id=?");
$st->execute([$func, $user['empresa_id']]);
if (!$st->fetch()) { $func = (int)$user['id']; }

$mes = $_GET['mes'] ?? date('Y-m');
[$ano, $m] = explode('-', $mes);
$inicio = "$ano-$m-01";
$fim = date('Y-m-t', strtotime($inicio));

$stmt = db()->prepare("SELECT u.*, e.nome AS escala_nome, e.entrada, e.intervalo_inicio, e.intervalo_fim, e.saida, e.carga_diaria_minutos,
    emp.razao_social, emp.cnpj
    FROM dot_usuarios u
    LEFT JOIN dot_escalas e ON e.id=u.escala_id
    LEFT JOIN dot_empresas emp ON emp.id=u.empresa_id
    WHERE u.id=? AND u.empresa_id=?");
$stmt->execute([$func, $user['empresa_id']]);
$f = $stmt->fetch();
if (!$f) die('Funcionário não encontrado.');

// Horas a favor / em débito do mês — mesma apuração do Banco de Horas.
// Roda antes da consulta de sessões porque também recalcula os minutos.
$ap = bh_apurar($func, (int)$user['empresa_id'], $inicio, $fim);

$stmt = db()->prepare("SELECT * FROM dot_sessoes WHERE usuario_id=? AND data_ref BETWEEN ? AND ? ORDER BY data_ref");
$stmt->execute([$func, $inicio, $fim]);
$sessoes = $stmt->fetchAll();

$stmt = db()->prepare("SELECT * FROM dot_batidas WHERE usuario_id=? AND DATE(momento) BETWEEN ? AND ? AND COALESCE(cancelada,0)=0 ORDER BY momento");
$stmt->execute([$func, $inicio, $fim]);
$batidas_por_dia = [];
foreach ($stmt->fetchAll() as $b) $batidas_por_dia[substr($b['momento'],0,10)][] = $b;

$total_trab = array_sum(array_column($sessoes, 'minutos_trabalhados'));
$total_extra = array_sum(array_column($sessoes, 'minutos_extras'));
$total_ocioso = array_sum(array_column($sessoes, 'minutos_ociosos'));

// Mescla sessões com a apuração: faltas, faltas abonadas e feriados também
// entram no espelho impresso (dia sem batida deixa de sumir do documento).
$linhas = [];
foreach ($sessoes as $s) $linhas[$s['data_ref']]['sessao'] = $s;
foreach ($ap['dias'] as $d) $linhas[$d['data_ref']]['ap'] = $d;
ksort($linhas);
?>
<!DOCTYPE html><html lang="pt-BR"><head>
<meta charset="UTF-8"><title>Espelho de Ponto - <?= htmlspecialchars($f['nome_completo']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
/* Página de impressão: sempre clara (não recebe tema). Fontes e tintas da marca. */
@font-face{font-family:'Geist';src:url('../assets/fonts/geist.woff2') format('woff2');font-weight:100 900;font-style:normal;font-display:swap}
:root{
    --papel:#f6f7f9; --folha:#ffffff; --tinta:#1d2433; --titulo:#0c111d; --mudo:#5b6472;
    --pauta:#e1e4e9; --pauta-forte:#1d2433; --faixa:#f4f5f7;
    --azul:#2457f5; --verde:#0e7a43; --vermelho:#b42318;
    --sans:'Geist',system-ui,-apple-system,'Segoe UI',Roboto,Arial,sans-serif;
    --mono:var(--sans);
    color-scheme:light;
}
*{box-sizing:border-box;margin:0;padding:0}
html{-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{font-family:var(--sans);color:var(--tinta);background:var(--papel);font-size:10pt;line-height:1.45;-webkit-font-smoothing:antialiased}
.folha{max-width:210mm;margin:0 auto 32px;background:var(--folha);padding:14mm 13mm;border:1px solid #e1dbcd;border-radius:10px;box-shadow:0 2px 4px rgba(26,33,48,.04),0 18px 40px -12px rgba(26,33,48,.18)}
.mono,td.n,.tot strong{font-family:var(--mono);font-variant-numeric:tabular-nums}

.no-print{max-width:210mm;margin:0 auto;padding:18px 0 14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.no-print .btn{display:inline-flex;align-items:center;gap:8px;padding:10px 16px;min-height:40px;border-radius:10px;font:inherit;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none;line-height:1;border:1px solid transparent}
.no-print .btn-primary{background:var(--azul);color:#fff}
.no-print .btn-primary:hover{background:#172c72}
.no-print .btn-ghost{color:var(--tinta);background:transparent}
.no-print .btn-ghost:hover{background:#eae5d8}
.no-print .btn:focus-visible{outline:none;box-shadow:0 0 0 3px rgba(31,58,147,.28)}
.no-print svg{flex-shrink:0}

.cabec{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;border-bottom:1px solid var(--pauta-forte);padding-bottom:10px;margin-bottom:14px}
.cabec h1{font-size:17pt;font-weight:800;color:var(--titulo);letter-spacing:-.02em;line-height:1.15;margin-bottom:3px}
.cabec .meta{font-size:9pt;color:var(--mudo)}
.cabec .marca{display:flex;align-items:center;gap:6px;font-weight:800;font-size:11pt;color:var(--titulo);letter-spacing:-.02em;white-space:nowrap}

.info{display:grid;grid-template-columns:1fr 1fr;gap:0 24px;margin-bottom:14px;font-size:9.5pt}
.info div{padding:5px 0;border-bottom:1px solid var(--pauta)}
.info b{color:var(--mudo);font-weight:600;margin-right:4px}

.tot{display:grid;grid-template-columns:repeat(7,1fr);margin-bottom:14px;border:1px solid var(--pauta);border-radius:6px;overflow:hidden;font-size:8pt;color:var(--mudo)}
.tot div{padding:7px 6px;text-align:center;border-right:1px solid var(--pauta);line-height:1.25}
.tot div:last-child{border-right:none}
.tot strong{display:block;font-size:12pt;font-weight:600;color:var(--titulo);margin-bottom:2px;letter-spacing:-.02em}

table{width:100%;border-collapse:collapse;font-size:8.8pt}
th,td{padding:4px 7px;border-bottom:1px solid var(--pauta);text-align:left}
th{font-weight:600;color:var(--titulo);font-size:8pt;border-bottom:1px solid var(--pauta-forte);white-space:nowrap;background:var(--faixa)}
td+td,th+th{border-left:1px solid #ece7dc}
th.n,td.n{text-align:right}
td.n{font-size:8.6pt;color:var(--titulo)}
td.dia{color:var(--mudo)}
td.situ{color:var(--mudo);font-style:italic;text-align:center}
tbody tr:last-child td{border-bottom:1px solid var(--pauta-forte)}
tbody tr{break-inside:avoid}
thead{display:table-header-group}

.assinatura{margin-top:44px;display:flex;justify-content:space-around;font-size:9pt;color:var(--mudo);break-inside:avoid}
.assinatura div{text-align:center;width:40%}
.assinatura div p{border-top:1px solid var(--tinta);padding-top:6px;margin-top:40px}
.rodape{margin-top:20px;font-size:7.5pt;color:var(--mudo);text-align:center}

@page{size:A4;margin:12mm}
@media print{
    .no-print{display:none}
    body{background:#fff}
    .folha{max-width:none;margin:0;padding:0;border:0;border-radius:0;box-shadow:none}
}
@media(max-width:700px){
    .folha{padding:18px 14px;border-radius:0;border-left:0;border-right:0}
    .no-print{padding:12px 14px}
    .info{grid-template-columns:1fr}
    .tot{grid-template-columns:repeat(2,1fr)}
    .tot div{border-bottom:1px solid var(--pauta)}
    .tabela{overflow-x:auto}
}
</style></head><body>
<div class="no-print">
    <a href="espelho.php?func=<?= (int)$func ?>&amp;mes=<?= htmlspecialchars(urlencode($mes)) ?>" class="btn btn-ghost"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" x2="5" y1="12" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>Voltar ao espelho</a>
    <button type="button" onclick="window.print()" class="btn btn-primary"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14"/></svg>Imprimir / Salvar PDF</button>
</div>

<div class="folha">
<div class="cabec">
    <div>
        <h1>Espelho de Ponto Eletrônico</h1>
        <div class="meta">Conforme Portaria MTP 671/2021 — Período: <span class="mono"><?= date('d/m/Y', strtotime($inicio)) ?></span> a <span class="mono"><?= date('d/m/Y', strtotime($fim)) ?></span></div>
    </div>
    <div class="marca"><svg width="20" height="20" viewBox="0 0 32 32" fill="none" aria-hidden="true"><circle cx="16" cy="16" r="12" stroke="#1f3a93" stroke-width="4.5"/><circle cx="16" cy="16" r="5" fill="#137a4f"/></svg>DOT-ON</div>
</div>

<div class="info">
    <div><b>Empresa:</b> <?= htmlspecialchars($f['razao_social']) ?></div>
    <div><b>CNPJ:</b> <span class="mono"><?= htmlspecialchars($f['cnpj']) ?></span></div>
    <div><b>Funcionário:</b> <?= htmlspecialchars($f['nome_completo']) ?></div>
    <div><b>Matrícula:</b> <span class="mono"><?= htmlspecialchars($f['matricula']) ?></span></div>
    <div><b>CPF:</b> <span class="mono"><?= htmlspecialchars($f['cpf'] ?? '—') ?></span></div>
    <div><b>PIS:</b> <span class="mono"><?= htmlspecialchars($f['pis'] ?? '—') ?></span></div>
    <div><b>Escala:</b> <?= htmlspecialchars($f['escala_nome'] ?? '—') ?> (<span class="mono"><?= htmlspecialchars((string)$f['entrada']) ?>–<?= htmlspecialchars((string)$f['saida']) ?></span>)</div>
    <div><b>Carga diária:</b> <span class="mono"><?= fmt_minutos((int)$f['carga_diaria_minutos']) ?></span></div>
</div>

<div class="tot">
    <div><strong><?= fmt_minutos($total_trab) ?></strong>Total trabalhado</div>
    <div><strong><?= fmt_minutos($total_extra) ?></strong>Horas extras</div>
    <div><strong><?= fmt_minutos($total_ocioso) ?></strong>Ociosidade</div>
    <div><strong style="color:var(--verde)"><?= fmt_minutos($ap['total_positivo']) ?></strong>Horas a favor</div>
    <div><strong style="color:var(--vermelho)"><?= fmt_minutos($ap['total_negativo']) ?></strong>Horas em débito</div>
    <div><strong style="color:<?= $ap['saldo_periodo']>=0?'var(--verde)':'var(--vermelho)' ?>"><?= fmt_minutos($ap['saldo_periodo']) ?></strong>Saldo do mês</div>
    <div><strong><?= count($sessoes) ?></strong>Dias com registro</div>
</div>

<div class="tabela">
<table>
    <thead><tr>
        <th>Data</th><th>Dia</th><th class="n">Entrada</th><th class="n">Saída Int.</th><th class="n">Retorno</th><th class="n">Saída</th>
        <th class="n">Trab.</th><th class="n">Ocioso</th><th class="n">Extra</th><th class="n">Saldo</th>
    </tr></thead>
    <tbody>
    <?php
    $dias_semana = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
    foreach ($linhas as $data_ref => $ln):
        $s  = $ln['sessao'] ?? null;
        $sd = $ln['ap'] ?? null;
        $dia_semana = $dias_semana[date('w', strtotime($data_ref))];
    ?>
        <?php if ($s):
            $b = $batidas_por_dia[$data_ref] ?? [];
            $busca = fn($t) => current(array_filter($b, fn($x) => $x['tipo'] === $t));
        ?>
        <tr>
            <td class="mono"><?= date('d/m/Y', strtotime($data_ref)) ?></td>
            <td class="dia"><?= $dia_semana ?></td>
            <td class="n"><?= ($r=$busca('entrada')) ? date('H:i', strtotime($r['momento'])) : '—' ?></td>
            <td class="n"><?= ($r=$busca('saida_intervalo')) ? date('H:i', strtotime($r['momento'])) : '—' ?></td>
            <td class="n"><?= ($r=$busca('retorno_intervalo')) ? date('H:i', strtotime($r['momento'])) : '—' ?></td>
            <td class="n"><?= ($r=$busca('saida')) ? date('H:i', strtotime($r['momento'])) : '—' ?></td>
            <td class="n"><?= fmt_minutos($s['minutos_trabalhados']) ?></td>
            <td class="n"><?= fmt_minutos($s['minutos_ociosos']) ?></td>
            <td class="n"><?= fmt_minutos($s['minutos_extras']) ?></td>
            <td class="n" style="color:<?= $sd && $sd['saldo']<0 ? 'var(--vermelho)' : 'var(--verde)' ?>"><?= $sd ? fmt_minutos($sd['saldo']) : '—' ?></td>
        </tr>
        <?php else: // falta, falta abonada ou feriado ?>
        <tr>
            <td class="mono"><?= date('d/m/Y', strtotime($data_ref)) ?></td>
            <td class="dia"><?= $dia_semana ?></td>
            <td colspan="4" class="situ"><?= htmlspecialchars($sd['situacao']) ?><?= !empty($sd['abono']) ? ' · ' . htmlspecialchars(jus_label_tipo($sd['abono']['tipo'])) : '' ?></td>
            <td class="n"><?= fmt_minutos($sd['minutos_trabalhados']) ?></td>
            <td class="n">—</td>
            <td class="n">—</td>
            <td class="n" style="color:<?= $sd['saldo']<0 ? 'var(--vermelho)' : 'var(--verde)' ?>"><?= fmt_minutos($sd['saldo']) ?></td>
        </tr>
        <?php endif; ?>
    <?php endforeach; if(!$linhas): ?>
        <tr><td colspan="10" class="situ">Sem registros no período</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

<div class="assinatura">
    <div><p>Assinatura do Funcionário</p></div>
    <div><p>Assinatura da Empresa</p></div>
</div>

<p class="rodape">
    Documento gerado eletronicamente em <span class="mono"><?= date('d/m/Y H:i:s') ?></span> · DOT-ON v1.0 · NSRs hash-encadeados conforme Portaria 671/2021
</p>
</div>
</body></html>
