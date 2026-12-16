<?php
/**
 * Portal do Funcionário - DOT-ON
 * /app/me/ - Acesso pessoal, batida via web, espelho
 */
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = requer_login();

// Pegar empresa
$st = db()->prepare("SELECT * FROM dot_empresas WHERE id = ?");
$st->execute([$user['empresa_id']]);
$empresa = $st->fetch();

// Pegar escala + aplicar a jornada do dia da semana atual
$st = db()->prepare("SELECT * FROM dot_escalas WHERE id = ?");
$st->execute([$user['escala_id']]);
$escala = $st->fetch();
$folga_hoje = false; $almoco_hoje = 60;
if ($escala) {
    require_once __DIR__ . '/../includes/ajuste_ponto.php';
    $dia_hoje = jornada_dia((int)$user['id'], (int)date('w'));
    if ($dia_hoje) {
        $folga_hoje = ((int)$dia_hoje['trabalha'] === 0);
        $almoco_hoje = (int)$dia_hoje['almoco_minutos'];
        if (!$folga_hoje) {
            $escala['entrada'] = $dia_hoje['entrada'] ?: $escala['entrada'];
            $escala['saida'] = $dia_hoje['saida'] ?: $escala['saida'];
            if ($dia_hoje['carga_minutos'] !== null) $escala['carga_diaria_minutos'] = (int)$dia_hoje['carga_minutos'];
        }
    }
}

// Sessão de hoje
$hoje = date('Y-m-d');
$st = db()->prepare("SELECT * FROM dot_sessoes WHERE usuario_id=? AND data_ref=? LIMIT 1");
$st->execute([$user['id'], $hoje]);
$sessao_hoje = $st->fetch();

// Batidas de hoje (ignora anuladas)
require_once __DIR__ . '/../includes/justificativas.php';
batidas_garantir_cancelamento();
$st = db()->prepare("SELECT * FROM dot_batidas WHERE usuario_id=? AND DATE(momento)=? AND COALESCE(cancelada,0)=0 ORDER BY momento");
$st->execute([$user['id'], $hoje]);
$batidas_hoje = $st->fetchAll();

// Próxima batida esperada
$tipos_feitos = array_column($batidas_hoje, 'tipo');
$proxima = null;
if (!in_array('entrada', $tipos_feitos)) $proxima = ['tipo'=>'entrada', 'label'=>'Registrar entrada', 'cor'=>'#059669'];
elseif (!in_array('saida_intervalo', $tipos_feitos)) $proxima = ['tipo'=>'saida_intervalo', 'label'=>'Saída para intervalo', 'cor'=>'#d97706'];
elseif (!in_array('retorno_intervalo', $tipos_feitos)) $proxima = ['tipo'=>'retorno_intervalo', 'label'=>'Retorno do intervalo', 'cor'=>'#0369a1'];
elseif (!in_array('saida', $tipos_feitos)) $proxima = ['tipo'=>'saida', 'label'=>'Registrar saída', 'cor'=>'#dc2626'];

// Mês atual - resumo
$mes_inicio = date('Y-m-01');

// Banco de horas do mês: mesma apuração do painel admin (jornada por dia da
// semana, faltas geram débito, abonos neutralizam). Roda antes do resumo
// porque também recalcula os minutos das sessões.
require_once __DIR__ . '/../includes/banco_horas.php';
$ap_mes = bh_apurar((int)$user['id'], (int)$user['empresa_id'], $mes_inicio, date('Y-m-t'));

$st = db()->prepare("SELECT
    COUNT(*) AS dias_trabalhados,
    SUM(minutos_trabalhados) AS min_total,
    SUM(minutos_extras) AS min_extras,
    SUM(minutos_ociosos) AS min_ociosos
    FROM dot_sessoes WHERE usuario_id=? AND data_ref BETWEEN ? AND ?");
$st->execute([$user['id'], $mes_inicio, $hoje]);
$resumo_mes = $st->fetch();

// Calcular minutos hoje em tempo real
$min_hoje = 0;
$intervalo_aberto = null;
if ($batidas_hoje) {
    $ts_in = null; $em_intervalo = false; $ts_int_in = null;
    foreach ($batidas_hoje as $b) {
        $ts = strtotime($b['momento']);
        switch ($b['tipo']) {
            case 'entrada': $ts_in = $ts; break;
            case 'saida_intervalo':
                if ($ts_in) $min_hoje += ($ts - $ts_in) / 60;
                $em_intervalo = true; $ts_int_in = $ts;
                break;
            case 'retorno_intervalo':
                $ts_in = $ts; $em_intervalo = false;
                break;
            case 'saida':
                if ($ts_in) $min_hoje += ($ts - $ts_in) / 60;
                $ts_in = null;
                break;
        }
    }
    // Se ainda trabalhando agora
    if ($ts_in && !$em_intervalo && !in_array('saida', $tipos_feitos)) {
        $min_hoje += (time() - $ts_in) / 60;
    }
}
$min_hoje = max(0, (int)floor($min_hoje));
$horas_hoje = intdiv($min_hoje, 60);
$mins_hoje = $min_hoje % 60;

$min_objetivo = $folga_hoje ? 0 : (int)($escala['carga_diaria_minutos'] ?? 480);
$pct = $min_objetivo > 0 ? min(100, ($min_hoje / $min_objetivo) * 100) : 0;

// Datas em português (date('l')/('F') sairiam em inglês)
$dias_semana_pt = ['domingo','segunda-feira','terça-feira','quarta-feira','quinta-feira','sexta-feira','sábado'];
$meses_pt = [1=>'janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];

// Iniciais para o avatar (primeiro + último nome)
$partes_nome = preg_split('/\s+/', trim($user['nome_completo']));
// só palavras que começam com letra entram nas iniciais (ignora "(TI)", "-", números)
$partes_ini = array_values(array_filter($partes_nome, fn($p) => preg_match('/^\p{L}/u', $p))) ?: $partes_nome;
$iniciais = mb_strtoupper(mb_substr($partes_ini[0], 0, 1) . (count($partes_ini) > 1 ? mb_substr(end($partes_ini), 0, 1) : ''));

// ---------- Apresentação (somente leitura dos dados acima) ----------
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/repp.php';
require_once __DIR__ . '/../includes/novidades.php';

$nome_empresa = $empresa['nome_fantasia'] ?: $empresa['razao_social'];
$hm = function ($min): string {
    $min = (int)round((float)$min);
    return intdiv(abs($min), 60) . 'h' . sprintf('%02d', abs($min) % 60);
};
$saldo_fmt = function ($min) use ($hm): string {
    return ((int)$min >= 0 ? '+' : '−') . $hm($min);
};
$rotulo_tipo = [
    'entrada' => 'Entrada', 'saida_intervalo' => 'Saída para intervalo',
    'retorno_intervalo' => 'Volta do intervalo', 'saida' => 'Saída',
    'extra_inicio' => 'Início de hora extra', 'extra_fim' => 'Fim de hora extra',
];
$icone_tipo = ['entrada' => 'login', 'saida_intervalo' => 'pause', 'retorno_intervalo' => 'play', 'saida' => 'logout'];

// Situação agora, a partir da última batida de hoje
$ultima = $batidas_hoje ? end($batidas_hoje) : null;
$hora_ultima = $ultima ? date('H:i', strtotime($ultima['momento'])) : '';
if (!$ultima) {
    $situacao = $folga_hoje ? ['folga', 'Folga hoje: sua escala não prevê expediente'] : ['antes', 'Você ainda não registrou a entrada de hoje'];
} elseif ($ultima['tipo'] === 'saida_intervalo') {
    $situacao = ['intervalo', 'Em intervalo desde ' . $hora_ultima];
} elseif ($ultima['tipo'] === 'saida') {
    $situacao = ['fim', 'Expediente encerrado às ' . $hora_ultima];
} else {
    $situacao = ['trabalhando', 'Trabalhando desde ' . $hora_ultima];
}

// Horário previsto de cada batida padrão (da escala do dia)
$previsto = [];
if ($escala && !$folga_hoje) {
    $previsto['entrada'] = substr((string)$escala['entrada'], 0, 5);
    $previsto['saida'] = substr((string)$escala['saida'], 0, 5);
}

// De onde veio cada batida: navegador (com GPS) ou agente Windows
$origem_batida = function (array $b): array {
    $o = (string)($b['origem'] ?? '');
    if ($o === 'web') {
        $p = $b['precisao_metros'] ?? null;
        $txt = 'Navegador';
        if (!empty($b['latitude'])) $txt .= is_numeric($p) ? ' · localização ±' . max(1, (int)round((float)$p)) . ' m' : ' · com localização';
        return ['map-pin', $txt];
    }
    if ($o === 'desktop') {
        $host = trim((string)($b['hostname'] ?? ''));
        return ['layout', 'Agente Windows' . ($host !== '' ? ' · ' . $host : '')];
    }
    return ['edit', $o !== '' ? 'Registro ' . $o : 'Registro'];
};

// Link do comprovante: o validador identifica a batida pelo token do CRP
$link_crp = function (array $b): string {
    $t = repp_qr_token((int)$b['id'], (int)$b['nsr']);
    return '../validar.php?nsr=' . (int)$b['nsr'] . '&t=' . $t;
};

$saldo_mes = (int)$ap_mes['saldo_periodo'];
$dias_mes = (int)($resumo_mes['dias_trabalhados'] ?: 0);
$mes_nome = $meses_pt[(int)date('n')];
$link_pdf = '../admin/espelho_pdf.php?func=' . $user['id'] . '&mes=' . substr($hoje, 0, 7);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<title>Meu ponto · <?= htmlspecialchars($partes_nome[0]) ?> · DOT-ON</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="../assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark'){document.documentElement.setAttribute('data-theme','dark');document.querySelector('meta[name=theme-color]').content='#10141c';}}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
/* ===== Portal do funcionário · sobre os tokens de assets/css/style.css ===== */
/* Aliases dos nomes antigos do portal (usados também pelo HTML gerado no JS) */
:root{
    --ok:var(--success); --erro:var(--danger); --alerta:var(--warn); --info:var(--primary);
    --texto:var(--text); --texto-2:var(--muted); --texto-3:var(--muted);
    --surface:var(--card); --borda:var(--border); --brand:var(--primary);
    --tabbar-h:64px; --dock-h:84px;
    --safe-b:env(safe-area-inset-bottom,0px);
}
html{scroll-padding-top:72px}
body{-webkit-tap-highlight-color:transparent;min-height:100vh;min-height:100dvh}
button{font:inherit;color:inherit}
.mono{font-family:var(--font-mono);font-variant-numeric:tabular-nums}
.pos,.resumo .v.pos,.card .num.pos,.saldo-hero .v.pos{color:var(--success)}
.neg,.resumo .v.neg,.card .num.neg,.saldo-hero .v.neg{color:var(--danger)}

/* ---------- estrutura ---------- */
.layout{display:flex;min-height:100vh}
.main{flex:1;min-width:0;display:flex;flex-direction:column}
.conteudo{flex:1;width:100%;max-width:1160px;margin:0 auto;padding:16px 16px calc(var(--tabbar-h) + var(--safe-b) + 32px)}
.tab-content{display:none}
.tab-content.active{display:block}
#tab-home.active{padding-bottom:var(--dock-h)}

/* ---------- barra superior (celular) ---------- */
.appbar{position:sticky;top:0;z-index:30;display:flex;align-items:center;justify-content:space-between;gap:12px;
    padding:calc(8px + env(safe-area-inset-top,0px)) 12px 8px 16px;background:color-mix(in srgb,var(--bg) 92%,transparent);
    backdrop-filter:saturate(1.4) blur(10px);-webkit-backdrop-filter:saturate(1.4) blur(10px);border-bottom:1px solid var(--border)}
.appbar .marca{display:flex;align-items:center;gap:10px;min-width:0}
.appbar .marca b{display:block;font-weight:600;letter-spacing:-.02em;color:var(--heading);font-size:16px;line-height:1.1}
.appbar .marca small{display:block;color:var(--muted);font-size:12.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:52vw}
.avatar{width:36px;height:36px;border-radius:50%;background:var(--primary-soft);color:var(--primary);display:grid;place-items:center;font-size:13px;font-weight:600;flex-shrink:0;border:0}
.appbar .conta-btn{width:44px;height:44px;display:grid;place-items:center;border:0;background:transparent;border-radius:50%;cursor:pointer}
.appbar .conta-btn:active .avatar{transform:scale(.96)}

/* ---------- barra de abas (celular) ---------- */
.bottomnav{position:fixed;left:0;right:0;bottom:0;z-index:30;display:flex;background:var(--card);border-top:1px solid var(--border);
    padding:0 max(4px,env(safe-area-inset-right,0px)) var(--safe-b) max(4px,env(safe-area-inset-left,0px))}
.bottomnav .tab{flex:1;min-width:0;min-height:var(--tabbar-h);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;
    font-size:12px;font-weight:600;color:var(--muted);cursor:pointer;border:0;background:transparent;position:relative;transition:color .15s}
.bottomnav .tab .ic{transition:transform .15s var(--ease-out)}
.bottomnav .tab:active .ic{transform:scale(.92)}
.bottomnav .tab.active{color:var(--primary)}
.bottomnav .tab.active::before{content:"";position:absolute;top:0;left:28%;right:28%;height:2.5px;border-radius:0 0 3px 3px;background:var(--primary)}

/* ---------- lateral (computador) ---------- */
.me-side{display:none;width:248px;flex-shrink:0;background:var(--sidebar);border-right:1px solid var(--border);flex-direction:column;position:sticky;top:0;height:100vh;padding:18px 0 12px}
.me-side .marca{display:flex;align-items:center;gap:10px;padding:2px 20px 4px;font-size:19px;font-weight:600;color:var(--heading);letter-spacing:-.025em}
.me-side .marca-sub{padding:0 20px 14px 60px;margin-top:-4px;color:var(--muted);font-size:12.5px}
.me-side nav{flex:1;padding:4px 12px;display:flex;flex-direction:column;gap:2px}
.me-side .tab{display:flex;align-items:center;gap:10px;width:100%;min-height:42px;padding:8px 10px;border-radius:var(--r-md);color:var(--nav-fg);font-size:14px;font-weight:500;cursor:pointer;border:0;background:transparent;text-align:left;transition:background-color .12s,color .12s}
.me-side .tab .ic{color:var(--nav-ic)}
.me-side .tab:hover{background:var(--hover);color:var(--heading)}
.me-side .tab.active{background:var(--card);color:var(--heading);font-weight:600;box-shadow:0 0 0 1px var(--border),var(--shadow)}
.me-side .tab.active .ic{color:var(--primary)}
.me-side .rodape{margin:0 12px;border-top:1px solid var(--border);padding-top:6px}
.me-side .rodape a,.me-side .rodape .linkbtn{display:flex;align-items:center;gap:10px;width:100%;min-height:38px;padding:6px 10px;border-radius:var(--r-md);color:var(--nav-fg);font-size:13.5px;border:0;background:transparent;cursor:pointer;text-align:left}
.me-side .rodape a .ic,.me-side .rodape .linkbtn .ic{color:var(--nav-ic)}
.me-side .rodape a:hover,.me-side .rodape .linkbtn:hover{background:var(--hover);text-decoration:none}
.me-side .theme-row{margin:2px 0 0;padding:8px 10px;border-top:0}
.me-side .usuario{display:flex;align-items:center;gap:10px;padding:12px 10px 4px;border-top:1px solid var(--border);margin-top:6px}
.me-side .usuario .nome{font-size:13.5px;color:var(--heading);font-weight:600;line-height:1.25}
.me-side .usuario .sub{font-size:12px;color:var(--muted)}

/* ---------- cabeçalho ---------- */
.me-head{margin:6px 2px 16px}
.me-head h1{font-size:24px;font-weight:600;letter-spacing:-.03em;line-height:1.15}
.me-head .sub{color:var(--muted);font-size:14px;margin-top:4px}
.me-head-row{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap}

/* ---------- herói: relógio + próxima batida ---------- */
.hero{padding:20px 18px 18px}
.hero-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
.clock{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:44px;font-weight:500;letter-spacing:-.04em;line-height:1;color:var(--heading)}
.clock small{display:block;font-family:var(--font-sans);font-size:13px;letter-spacing:0;color:var(--muted);font-weight:500;margin-top:8px}
.sit-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 12px;margin-top:16px}
.situacao{display:inline-flex;align-items:center;gap:8px;font-size:14px;font-weight:600;color:var(--text)}
.situacao .dot{width:9px;height:9px;border-radius:50%;background:var(--faint);flex-shrink:0}
.situacao.trabalhando .dot{background:var(--success);box-shadow:0 0 0 4px color-mix(in srgb,var(--success) 18%,transparent)}
.situacao.intervalo .dot{background:var(--warn-fill)}
.situacao.fim .dot{background:var(--primary)}
.modo{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--muted);background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-pill);padding:5px 10px;white-space:nowrap}

.progresso{margin-top:18px}
.progresso .barra{height:8px;border-radius:var(--r-pill);background:var(--subtle);overflow:hidden;box-shadow:inset 0 0 0 1px var(--border)}
.progresso .barra i{display:block;height:100%;border-radius:inherit;background:var(--primary);transition:width .4s var(--ease-out)}
.progresso .legenda{display:flex;justify-content:space-between;gap:8px;margin-top:8px;font-size:13px;color:var(--muted)}
.progresso .legenda b{color:var(--heading);font-weight:600}

/* botão da próxima batida: no celular fica fixo acima das abas */
.punch-dock{position:fixed;left:0;right:0;bottom:calc(var(--tabbar-h) + var(--safe-b));z-index:25;
    padding:10px max(16px,env(safe-area-inset-right,0px)) 10px max(16px,env(safe-area-inset-left,0px));
    background:color-mix(in srgb,var(--bg) 94%,transparent);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);border-top:1px solid var(--border)}
.punch-btn{width:100%;min-height:64px;justify-content:flex-start;gap:14px;padding:10px 16px 10px 12px;border-radius:var(--r-lg);text-align:left;white-space:normal}
.punch-btn .pb-ic{width:42px;height:42px;border-radius:var(--r-md);display:grid;place-items:center;background:color-mix(in srgb,var(--on-primary) 16%,transparent);flex-shrink:0}
.punch-btn .pb-txt{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}
.punch-btn .pb-lbl{font-size:17px;font-weight:600;letter-spacing:-.01em;line-height:1.15}
.punch-btn .pb-sub{font-size:13px;font-weight:500;opacity:.86}
.punch-btn .pb-sub time{font-family:var(--font-mono);font-variant-numeric:tabular-nums}
.punch-btn:active{transform:scale(.98)}
.punch-nota{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:8px;font-size:12.5px;color:var(--muted);text-align:center}
.concluido{display:flex;align-items:center;gap:10px;padding:14px 16px;border-radius:var(--r-lg);background:var(--success-soft);color:var(--success);font-weight:600;font-size:14.5px;border:1px solid color-mix(in srgb,var(--success) 30%,transparent)}

/* faixa de números do dia */
.resumo{display:grid;grid-template-columns:repeat(3,1fr);margin:16px -18px -18px;border-top:1px solid var(--border)}
.resumo > div{padding:14px 12px 16px 18px;border-right:1px solid var(--border)}
.resumo > div:last-child{border-right:0}
.resumo .v{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:20px;font-weight:500;letter-spacing:-.03em;color:var(--heading);line-height:1.1}
.resumo .l{font-size:12.5px;color:var(--muted);margin-top:4px;font-weight:500}

/* ---------- registros do dia ---------- */
.cartao{list-style:none;position:relative}
.tl-row{display:grid;grid-template-columns:84px 1fr auto;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--border);min-height:56px}
.tl-row:last-child{border-bottom:0}
.tl-hora{font-family:var(--font-mono);font-variant-numeric:tabular-nums}
.tl-row.feita .tl-hora{color:var(--heading);font-size:16px;font-weight:600;padding-left:8px;letter-spacing:-.01em}
.tl-row.feita .tl-hora small{font-size:11px;opacity:.8}
.tl-row.pend .tl-hora{color:var(--muted);font-size:15px;padding-left:8px}
.tl-row .nm{font-weight:600;color:var(--heading);font-size:14.5px;line-height:1.25}
.tl-row .meta{display:flex;align-items:center;flex-wrap:wrap;gap:4px 10px;font-size:12.5px;color:var(--muted);margin-top:3px}
.tl-row .meta span{display:inline-flex;align-items:center;gap:4px}
.tl-row .meta .mono{font-size:12px}
.tl-row.pend .nm{color:var(--muted);font-weight:600}
.tl-row.proxima{background:color-mix(in srgb,var(--primary-soft) 55%,transparent);margin:0 -18px;padding-left:18px;padding-right:18px;border-bottom-style:solid}
.tl-row.proxima .nm{color:var(--primary)}
.tl-row.proxima .tl-hora{color:var(--primary)}
.crp{display:inline-flex;align-items:center;gap:6px;min-height:36px;padding:0 12px;border-radius:var(--r-md);font-size:13px;font-weight:500;color:var(--text);background:var(--card);border:1px solid var(--border-strong);box-shadow:var(--shadow)}
.crp:hover{background:var(--subtle);text-decoration:none}
.vazio{color:var(--muted);font-size:14px;padding:8px 0 4px}
.jornada-linha{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:14px;padding-top:12px;border-top:1px solid var(--border);font-size:13px;color:var(--muted)}
.jornada-linha b{font-family:var(--font-mono);font-weight:500;color:var(--text)}

/* ---------- banco de horas ---------- */
.saldo-hero{padding:8px 0 18px}
.saldo-hero .v{font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:48px;font-weight:500;letter-spacing:-.04em;line-height:1}
.saldo-hero .l{color:var(--muted);font-size:14px;margin-top:8px}
.panel .cards{margin:0;box-shadow:none}

/* ---------- espelho (HTML gerado no JS) ---------- */
.chips{display:grid;grid-template-columns:repeat(3,1fr);margin-bottom:14px;border:1px solid var(--border);border-radius:var(--r-md);overflow:hidden}
.chip{padding:12px;border-right:1px solid var(--border)}
.chip:last-child{border-right:0}
.chip b{display:block;font-family:var(--font-mono);font-variant-numeric:tabular-nums;font-size:18px;font-weight:500;letter-spacing:-.02em}
.chip small{display:block;color:var(--muted);font-size:12.5px;margin-top:2px}
#espelho-content .tbl td:nth-child(-n+3){font-family:var(--font-mono);font-size:13.5px}
#espelho-content .tbl td:last-child small{font-size:12.5px;font-weight:600;text-transform:capitalize}
.tbl-wrap{margin:0 -18px;padding:0 18px}

/* ---------- formulários ---------- */
.field input,.field select,.field textarea{width:100%;min-height:44px;font-weight:400;font-size:16px}
.field textarea{resize:vertical;min-height:96px}
.field small{display:block;font-size:12.5px;margin-top:-2px}
.field input[type=file]{border-style:dashed;background:var(--subtle);font-size:14px;padding:10px}
.field-row{display:flex;gap:12px}
.field-row .field{flex:1;min-width:0}
.segmented{display:flex;background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md);padding:3px;margin-bottom:16px;gap:3px}
.segmented .seg{flex:1;min-height:42px;padding:8px;border:0;background:transparent;border-radius:calc(var(--r-md) - 3px);font-size:13.5px;font-weight:600;color:var(--muted);cursor:pointer;transition:background-color .15s,color .15s}
.segmented .seg.active{background:var(--card);color:var(--heading);box-shadow:var(--shadow)}

/* minhas solicitações (HTML gerado no JS) */
.jus-item{display:flex;align-items:flex-start;gap:10px;padding:12px 0;border-bottom:1px solid var(--border);font-size:14px}
.jus-item:last-child{border-bottom:0}
.jus-item .meta{flex:1;min-width:0}
.jus-item .meta .t{font-weight:600;color:var(--heading)}
.jus-item .meta .d{color:var(--muted);font-size:12.5px;margin-top:2px;font-family:var(--font-mono)}
.jus-item .meta .m{color:var(--text);font-size:13.5px;margin-top:4px}
.jus-item .meta em{font-family:var(--font-sans)}
.st{font-size:12px;font-weight:600;padding:2px 9px;border-radius:var(--r-sm);white-space:nowrap;text-transform:capitalize;background:var(--subtle);color:var(--muted)}
.st-pendente{background:var(--warn-soft);color:var(--warn)}
.st-aprovada{background:var(--success-soft);color:var(--success)}
.st-rejeitada{background:var(--danger-soft);color:var(--danger)}
.jus-anexo{display:inline-flex;align-items:center;min-height:32px;font-size:13px;font-weight:600}

/* ---------- folha de conta (celular) ---------- */
.overlay{position:fixed;inset:0;background:rgba(16,20,28,.45);z-index:100;opacity:0;pointer-events:none;transition:opacity .2s}
.overlay.show{opacity:1;pointer-events:auto}
.menu{position:fixed;left:0;right:0;bottom:0;z-index:110;background:var(--card);border-radius:var(--r-xl) var(--r-xl) 0 0;box-shadow:var(--shadow-lg);
    padding:8px 8px calc(12px + var(--safe-b));transform:translateY(105%);transition:transform .28s var(--ease-out);visibility:hidden;max-height:85vh;overflow:auto}
.menu.open{transform:none;visibility:visible}
.menu .alca{width:40px;height:4px;border-radius:4px;background:var(--border-strong);margin:4px auto 10px}
.menu .conta{display:flex;align-items:center;gap:12px;padding:6px 12px 14px;border-bottom:1px solid var(--border)}
.menu .conta .nome{font-weight:600;font-size:15px;line-height:1.25;color:var(--heading)}
.menu .conta .sub{color:var(--muted);font-size:13px}
.menu a,.menu .linkbtn{display:flex;align-items:center;gap:12px;width:100%;min-height:50px;padding:0 12px;color:var(--text);font-weight:500;font-size:15px;border-radius:var(--r-md);border:0;background:transparent;cursor:pointer;text-align:left}
.menu a .ic,.menu .linkbtn .ic{color:var(--muted)}
.menu a:hover,.menu .linkbtn:hover{background:var(--hover);text-decoration:none}
.menu a.sair{color:var(--danger)} .menu a.sair .ic{color:var(--danger)}
.menu .theme-row{margin:0;padding:6px 12px;min-height:50px;border-top:0}
.menu .theme-row .theme-lbl{font-size:15px;color:var(--text)}
.menu .close{position:absolute;top:10px;right:10px;width:44px;height:44px;display:grid;place-items:center;background:none;border:none;cursor:pointer;color:var(--muted);border-radius:50%}

.rodape-info{text-align:center;color:var(--muted);font-size:12.5px;padding:18px 0 4px}

/* ---------- grades ---------- */
.grid-2{display:grid;grid-template-columns:1fr;gap:0}
.grid-2 > *{min-width:0}
.panel{padding:18px}
.panel h2 .ic{color:var(--muted)}

@media (max-width:420px){
    .field-row{flex-direction:column;gap:0}
    .clock{font-size:40px}
    .tl-row{grid-template-columns:76px 1fr auto;gap:10px}
    .crp span{display:none}
    .crp{display:inline-flex;align-items:center;gap:6px;min-height:36px;padding:0 12px;border-radius:var(--r-md);font-size:13px;font-weight:500;color:var(--text);background:var(--card);border:1px solid var(--border-strong);box-shadow:var(--shadow)}
}
@media (min-width:640px){
    .conteudo{padding:24px 24px calc(var(--tabbar-h) + var(--safe-b) + 32px)}
}
@media (min-width:960px){
    .appbar,.bottomnav{display:none}
    .me-side{display:flex}
    .conteudo{padding:32px 36px 40px}
    #tab-home.active{padding-bottom:0}
    .punch-dock{position:static;padding:0;margin-top:20px;background:none;border:0;backdrop-filter:none;-webkit-backdrop-filter:none}
    .grid-2{grid-template-columns:minmax(0,7fr) minmax(0,6fr);gap:20px;align-items:start}
    .clock{font-size:56px}
    .me-head h1{font-size:28px}
    .hero{padding:24px 22px 22px}
    .resumo{margin:20px -22px -22px}
    .panel{padding:20px 22px}
    .tl-row.proxima{margin:0 -22px;padding-left:22px;padding-right:22px}
    .tbl-wrap{margin:0 -22px;padding:0 22px}
    .crp span{display:inline}
}
@media print{.appbar,.bottomnav,.me-side,.punch-dock{display:none}}
</style>
</head>
<body>

<div class="overlay" id="overlay" onclick="toggleMenu()"></div>
<div class="menu" id="menu" role="dialog" aria-modal="true" aria-label="Sua conta">
    <div class="alca" aria-hidden="true"></div>
    <button class="close" type="button" onclick="toggleMenu()" aria-label="Fechar"><?= icon('x', 20) ?></button>
    <div class="conta">
        <span class="avatar"><?= htmlspecialchars($iniciais) ?></span>
        <div>
            <div class="nome"><?= htmlspecialchars($user['nome_completo']) ?></div>
            <div class="sub">Matrícula <span class="mono"><?= htmlspecialchars($user['matricula']) ?></span> · <?= htmlspecialchars($nome_empresa) ?></div>
        </div>
    </div>
    <?php if (pode_acessar_painel($user)): ?><a href="../admin/index.php"><?= icon('dashboard', 20) ?>Ir para o painel do gestor</a><?php endif; ?>
    <a href="<?= htmlspecialchars($link_pdf) ?>" target="_blank" rel="noopener"><?= icon('downloads', 20) ?>Baixar espelho do mês (PDF)</a>
    <a href="../admin/trocar_senha.php"><?= icon('key', 20) ?>Trocar senha</a>
    <div class="theme-row">
        <label class="theme-lbl" for="tema-m"><?= icon('moon', 20) ?>Modo escuro</label>
        <label class="switch"><input type="checkbox" id="tema-m" data-theme-toggle><span class="slider"></span></label>
    </div>
    <button type="button" class="linkbtn" data-novidades><?= icon('sparkles', 20) ?>O que mudou no DOT-ON</button>
    <a href="../admin/logout.php" class="sair"><?= icon('logout', 20) ?>Sair da conta</a>
</div>

<div class="layout">

<!-- Lateral (computador) -->
<aside class="me-side">
    <div class="marca"><?= icon_logo(30) ?><span>DOT-ON</span></div>
    <div class="marca-sub">Meu ponto</div>
    <nav aria-label="Seções">
        <button type="button" class="tab active" data-tab="home"><?= icon('clock', 19) ?>Bater ponto</button>
        <button type="button" class="tab" data-tab="espelho"><?= icon('espelho', 19) ?>Espelho do mês</button>
        <button type="button" class="tab" data-tab="banco"><?= icon('banco_horas', 19) ?>Banco de horas</button>
        <button type="button" class="tab" data-tab="justificativa"><?= icon('justificativas', 19) ?>Justificativas</button>
        <button type="button" class="tab" data-tab="extra"><?= icon('extras', 19) ?>Hora extra</button>
    </nav>
    <div class="rodape">
        <?php if (pode_acessar_painel($user)): ?><a href="../admin/index.php"><?= icon('dashboard', 18) ?>Painel do gestor</a><?php endif; ?>
        <a href="<?= htmlspecialchars($link_pdf) ?>" target="_blank" rel="noopener"><?= icon('downloads', 18) ?>Espelho em PDF</a>
        <a href="../admin/trocar_senha.php"><?= icon('key', 18) ?>Trocar senha</a>
        <button type="button" class="linkbtn" data-novidades><?= icon('sparkles', 18) ?>O que mudou</button>
        <div class="theme-row">
            <label class="theme-lbl" for="tema-d"><?= icon('moon', 18) ?>Modo escuro</label>
            <label class="switch"><input type="checkbox" id="tema-d" data-theme-toggle><span class="slider"></span></label>
        </div>
        <div class="usuario">
            <span class="avatar"><?= htmlspecialchars($iniciais) ?></span>
            <div style="min-width:0;flex:1">
                <div class="nome"><?= htmlspecialchars($partes_nome[0]) ?></div>
                <div class="sub"><?= htmlspecialchars($nome_empresa) ?></div>
            </div>
            <a href="../admin/logout.php" aria-label="Sair da conta" title="Sair" style="width:38px;padding:0;justify-content:center"><?= icon('logout', 18) ?></a>
        </div>
    </div>
</aside>

<div class="main">

<!-- Barra superior (celular) -->
<header class="appbar">
    <div class="marca">
        <?= icon_logo(28) ?>
        <div><b>DOT-ON</b><small><?= htmlspecialchars($nome_empresa) ?></small></div>
    </div>
    <button type="button" class="conta-btn" onclick="toggleMenu()" aria-label="Abrir menu da conta"><span class="avatar"><?= htmlspecialchars($iniciais) ?></span></button>
</header>

<main class="conteudo">

<!-- ============ ABA: BATER PONTO ============ -->
<section class="tab-content active" id="tab-home" aria-labelledby="h-home">
    <div class="me-head">
        <h1 id="h-home">Olá, <?= htmlspecialchars($partes_nome[0]) ?></h1>
        <div class="sub"><?= ucfirst($dias_semana_pt[(int)date('w')]) ?>, <?= date('j') ?> de <?= $mes_nome ?></div>
    </div>

    <div class="grid-2">
        <div>
            <div class="panel hero">
                <div class="hero-top">
                    <div class="clock" id="relog"><?= date('H:i:s') ?> <small>Hora oficial do registro</small></div>
                </div>
                <div class="sit-row">
                    <div class="situacao <?= $situacao[0] ?>"><span class="dot" aria-hidden="true"></span><?= htmlspecialchars($situacao[1]) ?></div>
                    <span class="modo" title="A batida pelo navegador registra sua localização"><?= icon('map-pin', 14) ?>Navegador com localização</span>
                </div>

                <div class="punch-dock">
                <?php if ($proxima): ?>
                    <button type="button" class="btn btn-primary punch-btn" onclick="baterPonto('<?= $proxima['tipo'] ?>')">
                        <span class="pb-ic"><?= icon($icone_tipo[$proxima['tipo']] ?? 'clock', 22) ?></span>
                        <span class="pb-txt">
                            <span class="pb-lbl"><?= htmlspecialchars($proxima['label']) ?></span>
                            <span class="pb-sub">Agora, <time data-agora><?= date('H:i') ?></time></span>
                        </span>
                        <?= icon('arrow-right', 20) ?>
                    </button>
                    <p class="punch-nota"><?= icon('map-pin', 14) ?>O navegador vai pedir sua localização para registrar.</p>
                <?php else: ?>
                    <div class="concluido"><?= icon('check', 20) ?><span>Expediente concluído. As quatro batidas de hoje estão registradas.</span></div>
                <?php endif; ?>
                </div>

                <div class="progresso">
                    <div class="barra" role="progressbar" aria-label="Jornada de hoje" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$pct ?>"><i style="width:<?= number_format($pct, 1, '.', '') ?>%"></i></div>
                    <div class="legenda">
                        <span><b class="mono"><?= $horas_hoje ?>h<?= sprintf('%02d', $mins_hoje) ?></b> trabalhadas</span>
                        <span><?= $min_objetivo > 0 ? 'de <span class="mono">' . $hm($min_objetivo) . '</span> previstas' : 'sem jornada prevista' ?></span>
                    </div>
                </div>

                <div class="resumo">
                    <div><div class="v"><?= $horas_hoje ?>h<?= sprintf('%02d', $mins_hoje) ?></div><div class="l">hoje</div></div>
                    <div><div class="v <?= $saldo_mes >= 0 ? 'pos' : 'neg' ?>"><?= $saldo_fmt($saldo_mes) ?></div><div class="l">saldo do mês</div></div>
                    <div><div class="v"><?= $dias_mes ?></div><div class="l">dias no mês</div></div>
                </div>
            </div>
        </div>

        <div>
            <div class="panel">
                <div class="panel-head">
                    <h2><?= icon('espelho', 18) ?>Registros de hoje</h2>
                    <span class="mono" style="font-size:12.5px;color:var(--muted)"><?= date('d/m/Y') ?></span>
                </div>
                <?php if (!$batidas_hoje && $folga_hoje): ?>
                    <p class="vazio">Folga hoje. Sua escala não prevê expediente, mas você pode registrar se for trabalhar.</p>
                <?php endif; ?>
                <ol class="cartao">
                    <?php foreach ($batidas_hoje as $b): [$o_ic, $o_txt] = $origem_batida($b); $ts = strtotime($b['momento']); ?>
                    <li class="tl-row feita">
                        <time class="tl-hora" datetime="<?= date('c', $ts) ?>"><?= date('H:i', $ts) ?><small>:<?= date('s', $ts) ?></small></time>
                        <div>
                            <div class="nm"><?= htmlspecialchars($rotulo_tipo[$b['tipo']] ?? str_replace('_', ' ', $b['tipo'])) ?></div>
                            <div class="meta"><span><?= icon($o_ic, 13) ?><?= htmlspecialchars($o_txt) ?></span><span class="mono">NSR <?= str_pad($b['nsr'], 6, '0', STR_PAD_LEFT) ?></span></div>
                        </div>
                        <a class="crp" href="<?= htmlspecialchars($link_crp($b)) ?>" target="_blank" rel="noopener" aria-label="Comprovante da batida das <?= date('H:i', $ts) ?>"><?= icon('shield', 16) ?><span>Comprovante</span></a>
                    </li>
                    <?php endforeach; ?>
                    <?php if (!$folga_hoje || $batidas_hoje):
                        foreach (['entrada', 'saida_intervalo', 'retorno_intervalo', 'saida'] as $tp):
                            if (in_array($tp, $tipos_feitos)) continue;
                            $eh_prox = $proxima && $proxima['tipo'] === $tp; ?>
                    <li class="tl-row pend<?= $eh_prox ? ' proxima' : '' ?>">
                        <span class="tl-hora"><?= isset($previsto[$tp]) ? $previsto[$tp] : '--:--' ?></span>
                        <div>
                            <div class="nm"><?= $rotulo_tipo[$tp] ?></div>
                            <div class="meta"><span><?= $eh_prox ? 'Próxima batida' : 'Pendente' ?><?= isset($previsto[$tp]) ? ' · prevista para ' . $previsto[$tp] : ($tp !== 'entrada' && $tp !== 'saida' && !$folga_hoje ? ' · intervalo de ' . $almoco_hoje . ' min' : '') ?></span></div>
                        </div>
                        <span></span>
                    </li>
                    <?php endforeach; endif; ?>
                </ol>
                <?php if ($escala && !$folga_hoje): ?>
                <div class="jornada-linha">
                    <span>Jornada de hoje: <b><?= substr($escala['entrada'], 0, 5) ?>–<?= substr($escala['saida'], 0, 5) ?></b></span>
                    <span>Intervalo: <b><?= (int)$almoco_hoje ?> min</b></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- ============ ABA: ESPELHO ============ -->
<section class="tab-content" id="tab-espelho" aria-labelledby="h-espelho">
    <div class="me-head me-head-row">
        <div>
            <h1 id="h-espelho">Espelho do mês</h1>
            <div class="sub"><?= ucfirst($mes_nome) ?> de <?= date('Y') ?> · <?= $dias_mes ?> <?= $dias_mes === 1 ? 'dia' : 'dias' ?> com registro</div>
        </div>
        <a href="<?= htmlspecialchars($link_pdf) ?>" target="_blank" rel="noopener" class="btn btn-secondary"><?= icon('downloads', 17) ?>Baixar PDF</a>
    </div>
    <div class="panel">
        <div id="espelho-content">
            <p class="vazio" style="text-align:center;padding:20px">Carregando o espelho…</p>
        </div>
    </div>
</section>

<!-- ============ ABA: BANCO DE HORAS ============ -->
<section class="tab-content" id="tab-banco" aria-labelledby="h-banco">
    <div class="me-head">
        <h1 id="h-banco">Banco de horas</h1>
        <div class="sub">Apuração de <?= $meses_pt[(int)date('n', strtotime($mes_inicio))] ?>, pela sua jornada de cada dia da semana</div>
    </div>
    <div class="panel" style="max-width:720px">
        <?php
        // Saldo do mês pela apuração oficial (mesma do painel admin / espelho).
        $saldo_min = $ap_mes['saldo_periodo'];
        ?>
        <div class="saldo-hero">
            <div class="v <?= $saldo_min >= 0 ? 'pos' : 'neg' ?>"><?= $saldo_fmt($saldo_min) ?></div>
            <div class="l"><?= $saldo_min >= 0 ? 'Saldo a seu favor' : 'Saldo em débito' ?> em <?= $meses_pt[(int)date('n', strtotime($mes_inicio))] ?></div>
        </div>
        <div class="cards">
            <div class="card"><div class="num pos"><?= $hm($ap_mes['total_positivo']) ?></div><div class="lbl">a favor</div></div>
            <div class="card"><div class="num neg"><?= $hm(abs($ap_mes['total_negativo'])) ?></div><div class="lbl">em débito</div></div>
            <div class="card"><div class="num"><?= $hm($resumo_mes['min_total'] ?? 0) ?></div><div class="lbl">trabalhadas</div></div>
            <div class="card"><div class="num"><?= $dias_mes ?></div><div class="lbl">dias com registro</div></div>
        </div>
    </div>
</section>

<!-- ============ ABA: JUSTIFICATIVAS ============ -->
<section class="tab-content" id="tab-justificativa" aria-labelledby="h-jus">
    <div class="me-head">
        <h1 id="h-jus">Justificativas</h1>
        <div class="sub">Justifique uma falta ou atraso, ou peça a correção de uma batida esquecida</div>
    </div>
    <div class="grid-2">
        <div class="panel">
            <div class="segmented" role="group" aria-label="Tipo de solicitação">
                <button type="button" class="seg active" data-cat="justificativa" onclick="setCategoria('justificativa')">Falta ou atraso</button>
                <button type="button" class="seg" data-cat="correcao" onclick="setCategoria('correcao')">Batida esquecida</button>
            </div>

            <form id="form-justificativa" onsubmit="enviarJustificativa(event)" enctype="multipart/form-data">
                <input type="hidden" name="categoria" id="jus-categoria" value="justificativa">

                <label class="field">Data
                    <input type="date" name="data_ref" required value="<?= $hoje ?>" max="<?= $hoje ?>">
                </label>

                <!-- Campos da JUSTIFICATIVA -->
                <div id="campos-justificativa">
                    <label class="field">Motivo da ausência
                        <select name="tipo">
                            <option value="atraso">Atraso</option>
                            <option value="falta">Falta</option>
                            <option value="saida_antecipada">Saída antecipada</option>
                            <option value="medico">Consulta médica</option>
                            <option value="atestado">Atestado médico</option>
                            <option value="abono">Abono</option>
                            <option value="feriado">Feriado</option>
                            <option value="outro">Outro</option>
                        </select>
                    </label>
                </div>

                <!-- Campos da CORREÇÃO -->
                <div id="campos-correcao" style="display:none">
                    <div class="alert alert-info"><?= icon('info', 18) ?><span>A correção só entra no espelho depois que o gestor aprovar.</span></div>
                    <div class="field-row">
                        <label class="field">Qual batida?
                            <select name="batida_tipo">
                                <option value="entrada">Entrada</option>
                                <option value="saida_intervalo">Saída para intervalo</option>
                                <option value="retorno_intervalo">Volta do intervalo</option>
                                <option value="saida">Saída</option>
                            </select>
                        </label>
                        <label class="field" style="flex:0 0 40%">Horário correto
                            <input type="time" name="horario_correto">
                        </label>
                    </div>
                </div>

                <label class="field">Explique o que aconteceu
                    <textarea name="motivo" required minlength="10" rows="3" placeholder="Ex.: consulta médica às 8h, cheguei às 10h"></textarea>
                </label>

                <label class="field">Comprovante (opcional)
                    <input type="file" name="anexo" accept=".pdf,.jpg,.jpeg,.png,.webp,image/*,application/pdf">
                    <small>Atestado ou declaração em PDF, JPG ou PNG, até 8 MB.</small>
                </label>

                <button class="btn btn-primary btn-lg btn-block" type="submit"><?= icon('send', 18) ?>Enviar para o gestor</button>
            </form>
        </div>

        <div class="panel">
            <h2><?= icon('inbox', 18) ?>Minhas solicitações</h2>
            <div id="minhas-justificativas">
                <p class="vazio" style="text-align:center;padding:14px">Carregando…</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ ABA: HORA EXTRA ============ -->
<section class="tab-content" id="tab-extra" aria-labelledby="h-extra">
    <div class="me-head">
        <h1 id="h-extra">Hora extra</h1>
        <div class="sub">Peça a aprovação do gestor antes de estender o expediente</div>
    </div>
    <div class="panel" style="max-width:560px">
        <form onsubmit="solicitarExtra(event)">
            <label class="field">Quanto tempo a mais? (minutos)
                <input type="number" name="minutos" required min="30" max="240" step="30" value="60" inputmode="numeric">
                <small>De 30 a 240 minutos, em blocos de 30.</small>
            </label>
            <label class="field">Por que você precisa da hora extra?
                <textarea name="justificativa" required minlength="20" rows="3" placeholder="Ex.: fechamento do mês, entrega do relatório para o cliente"></textarea>
            </label>
            <button class="btn btn-primary btn-lg btn-block" type="submit"><?= icon('send', 18) ?>Pedir aprovação</button>
        </form>
    </div>
</section>

<div class="rodape-info">
    DOT-ON · Registro de ponto conforme Portaria MTP 671/2021
</div>

</main><!-- /conteudo -->

<!-- Abas (celular) -->
<nav class="bottomnav" aria-label="Seções">
    <button type="button" class="tab active" data-tab="home"><?= icon('clock', 22) ?>Ponto</button>
    <button type="button" class="tab" data-tab="espelho"><?= icon('espelho', 22) ?>Espelho</button>
    <button type="button" class="tab" data-tab="banco"><?= icon('banco_horas', 22) ?>Banco</button>
    <button type="button" class="tab" data-tab="justificativa"><?= icon('justificativas', 22) ?>Justificar</button>
    <button type="button" class="tab" data-tab="extra"><?= icon('extras', 22) ?>Extra</button>
</nav>

</div><!-- /main -->
</div><!-- /layout -->

<script>
const token = <?= json_encode($user['api_token']) ?>;
const API = '../api';

function toggleMenu() {
    document.getElementById('menu').classList.toggle('open');
    document.getElementById('overlay').classList.toggle('show');
}

function showTab(name) {
    document.querySelectorAll('.tab').forEach(t => {
        t.classList.toggle('active', t.dataset.tab === name);
        if (t.dataset.tab === name) t.setAttribute('aria-current', 'page'); else t.removeAttribute('aria-current');
    });
    document.querySelectorAll('.tab-content').forEach(c => c.classList.toggle('active', c.id === 'tab-' + name));
    if (name === 'espelho') carregarEspelho();
    if (name === 'justificativa') carregarMinhasJustificativas();
    window.scrollTo({top: 0});
}

function setCategoria(cat) {
    document.getElementById('jus-categoria').value = cat;
    document.querySelectorAll('.segmented .seg').forEach(b => b.classList.toggle('active', b.dataset.cat === cat));
    const ehCorrecao = cat === 'correcao';
    document.getElementById('campos-correcao').style.display = ehCorrecao ? 'block' : 'none';
    document.getElementById('campos-justificativa').style.display = ehCorrecao ? 'none' : 'block';
    // habilita/desabilita os campos exclusivos para não enviar dados do modo oculto
    document.querySelector('#campos-correcao select[name=batida_tipo]').disabled = !ehCorrecao;
    document.querySelector('#campos-correcao input[name=horario_correto]').disabled = !ehCorrecao;
    document.querySelector('#campos-correcao input[name=horario_correto]').required = ehCorrecao;
    document.querySelector('#campos-justificativa select[name=tipo]').disabled = ehCorrecao;
}

document.querySelectorAll('.tab').forEach(t => {
    t.addEventListener('click', () => showTab(t.dataset.tab));
});

// Estado inicial do seletor justificativa/correção
setCategoria('justificativa');

// Relógio em tempo real (e a hora no botão da próxima batida)
setInterval(() => {
    const r = document.getElementById('relog');
    const d = new Date();
    if (r) {
        const t = d.toLocaleTimeString('pt-BR');
        r.childNodes[0].nodeValue = t + ' ';
    }
    document.querySelectorAll('[data-agora]').forEach(el => {
        el.textContent = d.toLocaleTimeString('pt-BR', {hour: '2-digit', minute: '2-digit'});
    });
}, 1000);

// Tema claro/escuro (mesma chave do painel)
(function () {
    const root = document.documentElement;
    const toggles = document.querySelectorAll('[data-theme-toggle]');
    const meta = document.querySelector('meta[name=theme-color]');
    const sync = () => {
        const dark = root.getAttribute('data-theme') === 'dark';
        toggles.forEach(t => { t.checked = dark; });
        if (meta) meta.content = dark ? '#0b0d12' : '#f6f7f9';
    };
    toggles.forEach(t => t.addEventListener('change', () => {
        if (t.checked) root.setAttribute('data-theme', 'dark'); else root.removeAttribute('data-theme');
        try { localStorage.setItem('dot-theme', t.checked ? 'dark' : 'light'); } catch (e) {}
        sync();
    }));
    sync();
    document.querySelectorAll('[data-novidades]').forEach(b => b.addEventListener('click', () => {
        if (document.getElementById('menu').classList.contains('open')) toggleMenu();
        if (window.dotAbrirNovidades) window.dotAbrirNovidades();
    }));
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && document.getElementById('menu').classList.contains('open')) toggleMenu();
    });
})();

function obterLocalizacao() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) { reject(new Error('Seu dispositivo não suporta geolocalização.')); return; }
        navigator.geolocation.getCurrentPosition(
            pos => resolve({latitude: pos.coords.latitude, longitude: pos.coords.longitude, precisao: pos.coords.accuracy}),
            err => {
                let msg = 'Não foi possível obter sua localização.';
                if (err.code === 1) msg = 'Você precisa PERMITIR o acesso à localização para bater ponto pelo navegador.';
                else if (err.code === 2) msg = 'Localização indisponível. Ligue o GPS/serviços de localização e tente de novo.';
                else if (err.code === 3) msg = 'Tempo esgotado ao obter a localização. Tente novamente.';
                reject(new Error(msg));
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
        );
    });
}

async function baterPonto(tipo) {
    if (!confirm('Confirmar batida: ' + tipo.replace('_',' ') + '?')) return;
    // Localização é obrigatória para bater ponto pelo navegador
    let loc;
    try {
        loc = await obterLocalizacao();
    } catch(e) {
        alert(e.message);
        return;
    }
    try {
        const r = await fetch(API + '/batida', {
            method: 'POST',
            headers: {'Content-Type':'application/json', 'X-Auth-Token': token},
            body: JSON.stringify({
                tipo,
                momento: new Date().toISOString().replace('T',' ').substring(0,19),
                hostname: 'web-portal', origem: 'web',
                latitude: loc.latitude, longitude: loc.longitude, precisao: loc.precisao
            })
        });
        const j = await r.json();
        if (j.ok) {
            alert('Ponto registrado! NSR #' + j.nsr);
            location.reload();
        } else {
            alert('Erro: ' + (j.erro || 'tente novamente'));
        }
    } catch(e) { alert('Erro de conexão: ' + e.message); }
}

function fmtSaldoMin(min) {
    const s = min < 0 ? '-' : '+';
    min = Math.abs(parseInt(min) || 0);
    return s + Math.floor(min/60) + 'h' + String(min%60).padStart(2,'0');
}

async function carregarEspelho() {
    const div = document.getElementById('espelho-content');
    try {
        const r = await fetch(API + '/sessao/mes', {headers:{'X-Auth-Token': token}});
        const j = await r.json();
        if (!j.ok || !j.dias) {
            div.innerHTML = '<p class="vazio" style="text-align:center;padding:20px">Ainda não há registros neste mês.</p>';
            return;
        }
        let html = '';
        if (j.resumo) {
            html += `<div class="chips">
                <div class="chip"><b style="color:var(--ok)">${fmtSaldoMin(j.resumo.minutos_a_favor)}</b><small>a favor</small></div>
                <div class="chip"><b style="color:var(--erro)">${fmtSaldoMin(j.resumo.minutos_em_debito)}</b><small>em débito</small></div>
                <div class="chip"><b style="color:${j.resumo.saldo_minutos>=0?'var(--ok)':'var(--erro)'}">${fmtSaldoMin(j.resumo.saldo_minutos)}</b><small>saldo</small></div>
            </div>`;
        }
        const corStatus = {falta:'var(--erro)', falta_abonada:'var(--ok)', feriado:'var(--primary)'};
        html += '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dia</th><th>Trabalhado</th><th>Saldo</th><th>Situação</th></tr></thead><tbody>';
        j.dias.forEach(d => {
            const min = parseInt(d.minutos_trabalhados || 0);
            const h = Math.floor(min/60), m = min%60;
            const temSaldo = d.saldo !== null && d.saldo !== undefined;
            const saldo = parseInt(d.saldo || 0);
            const st = (d.status || '').replace('_',' ');
            html += `<tr>
                <td>${d.data_ref.substring(8,10)}/${d.data_ref.substring(5,7)}</td>
                <td>${h}h${String(m).padStart(2,'0')}</td>
                <td style="font-weight:600;color:${temSaldo?(saldo>=0?'var(--ok)':'var(--erro)'):'var(--texto-3)'}">${temSaldo?fmtSaldoMin(saldo):'—'}</td>
                <td><small style="color:${corStatus[d.status]||'var(--texto-2)'}">${st}</small></td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        div.innerHTML = html;
    } catch(e) { div.innerHTML = '<p class="alert alert-erro">Não foi possível carregar o espelho: ' + escapeHtml(e.message) + '</p>'; }
}

async function enviarJustificativa(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type=submit]');
    btn.disabled = true;
    const fd = new FormData(e.target); // multipart — inclui o anexo quando houver
    try {
        const r = await fetch(API + '/justificativa', {method:'POST', headers:{'X-Auth-Token':token}, body: fd});
        const j = await r.json();
        if (j.ok) {
            alert('Enviado! Aguardando aprovação do gestor.');
            e.target.reset();
            setCategoria('justificativa');
            carregarMinhasJustificativas();
        } else alert(j.erro || 'Erro ao enviar.');
    } catch(err) { alert('Erro: ' + err.message); }
    finally { btn.disabled = false; }
}

async function carregarMinhasJustificativas() {
    const div = document.getElementById('minhas-justificativas');
    if (!div) return;
    try {
        const r = await fetch(API + '/justificativas/minhas', {headers:{'X-Auth-Token': token}});
        const j = await r.json();
        if (!j.ok || !j.itens || !j.itens.length) {
            div.innerHTML = '<p class="vazio" style="text-align:center;padding:14px">Você ainda não enviou nenhuma solicitação.</p>';
            return;
        }
        div.innerHTML = j.itens.map(it => {
            const dt = it.data_ref.substring(8,10)+'/'+it.data_ref.substring(5,7)+'/'+it.data_ref.substring(0,4);
            const rotulo = it.categoria === 'correcao' ? 'Correção' : 'Justificativa';
            let extra = '';
            if (it.categoria === 'correcao' && it.horario_correto) extra = ' · ' + it.tipo_label + ' ' + it.horario_correto.substring(0,5);
            const anexo = it.tem_anexo ? `<a class="jus-anexo" href="../admin/anexo.php?id=${it.id}&token=${encodeURIComponent(token)}" target="_blank">Ver comprovação</a>` : '';
            const dec = it.motivo_decisao ? `<div class="d" style="margin-top:3px"><em>Gestor: ${escapeHtml(it.motivo_decisao)}</em></div>` : '';
            return `<div class="jus-item">
                <div class="meta">
                    <div class="t">${rotulo} · ${escapeHtml(it.tipo_label)}${extra}</div>
                    <div class="d">${dt}</div>
                    <div class="m">${escapeHtml(it.motivo)}</div>
                    ${anexo}${dec}
                </div>
                <span class="st st-${it.status}">${it.status}</span>
            </div>`;
        }).join('');
    } catch(e) { div.innerHTML = '<p class="alert alert-erro">Não foi possível carregar suas solicitações: ' + escapeHtml(e.message) + '</p>'; }
}

function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function solicitarExtra(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    const obj = {minutos: parseInt(fd.get('minutos')), justificativa: fd.get('justificativa')};
    try {
        const r = await fetch(API + '/hora-extra/solicitar', {method:'POST', headers:{'Content-Type':'application/json','X-Auth-Token':token}, body: JSON.stringify(obj)});
        const j = await r.json();
        if (j.ok) { alert('Solicitação enviada! Aguarde aprovação do gestor.'); e.target.reset(); showTab('home'); }
        else alert(j.erro || 'Erro ao enviar.');
    } catch(err) { alert('Erro: ' + err.message); }
}
</script>

<?php novidades_render('funcionario'); ?>
</body>
</html>
