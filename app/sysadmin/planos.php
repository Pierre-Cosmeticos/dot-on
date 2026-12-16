<?php
$pagina = 'planos'; $titulo = 'Plano e preço';
$subtitulo = 'O que o cliente paga e o que recebe. O valor é editado em Faturamento.';
$acoes_topo = '<a href="faturamento.php" class="btn btn-primary">Editar valor em Faturamento</a>';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/billing.php';

$cfg = billing_config();
$valor = (float)$cfg['valor_plano'];
$brl = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
?>

<div class="notice info" role="status">
    <span><?= icon('info', 17) ?>O DOT-ON tem <strong>plano único de valor fixo</strong> (assinatura mensal), cobrado via <strong>Asaas</strong>
    (Pix, boleto ou cartão). Toda empresa começa com <strong><?= (int)$cfg['dias_trial'] ?> dias de teste grátis</strong>.</span>
</div>

<style>
.plano-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin-bottom:20px}
.plano-grid .panel{margin:0}
.plano-preco{font-family:var(--font-mono);font-size:30px;font-weight:500;color:var(--heading);letter-spacing:-.03em;line-height:1.1;font-variant-numeric:tabular-nums}
.plano-preco small{font-family:var(--font-sans);font-size:14px;color:var(--muted);letter-spacing:0;margin-left:4px}
.plano-sub{color:var(--muted);font-size:13px;margin:6px 0 14px}
.plano-itens{list-style:none;border-top:1px solid var(--border);padding-top:12px;display:grid;gap:6px;font-size:14px}
.plano-itens li{display:flex;gap:8px;align-items:flex-start}
.plano-itens li .ic{color:var(--success);margin-top:2px}
.plano-itens li.nao .ic{color:var(--muted)}
.plano-itens li.nao{color:var(--muted)}
</style>

<div class="plano-grid">
    <section class="panel">
        <h2><?= icon('clock', 18) ?>Teste grátis</h2>
        <div class="plano-preco">R$ 0</div>
        <p class="plano-sub"><?= (int)$cfg['dias_trial'] ?> dias · sem cartão</p>
        <ul class="plano-itens">
            <li><?= icon('check', 15) ?>Acesso completo por <?= (int)$cfg['dias_trial'] ?> dias</li>
            <li><?= icon('check', 15) ?>Todos os recursos liberados</li>
            <li><?= icon('check', 15) ?>Sem compromisso</li>
            <li class="nao"><?= icon('x', 15) ?>Expira automaticamente</li>
        </ul>
    </section>

    <section class="panel">
        <h2><?= icon('layout', 18) ?><?= htmlspecialchars($cfg['plano_nome']) ?></h2>
        <div class="plano-preco"><?= $brl($valor) ?><small>/mês</small></div>
        <p class="plano-sub">Valor único · funcionários ilimitados</p>
        <ul class="plano-itens">
            <li><?= icon('check', 15) ?>Funcionários ilimitados</li>
            <li><?= icon('check', 15) ?>Agente Windows + batida no navegador (com localização)</li>
            <li><?= icon('check', 15) ?>CRP por e-mail em toda batida</li>
            <li><?= icon('check', 15) ?>Banco de horas, extras, faltas e abonos</li>
            <li><?= icon('check', 15) ?>AFD, AEJ e espelho de ponto</li>
            <li><?= icon('check', 15) ?>Certificado ICP-Brasil (A1)</li>
            <li><?= icon('check', 15) ?>Painel do gestor + auditoria fiscal</li>
        </ul>
    </section>
</div>

<div class="panel">
    <h2><?= icon('relatorios', 18) ?>Posicionamento de mercado</h2>
    <p class="lead" style="margin-bottom:0">
        Concorrentes de ponto eletrônico SaaS no Brasil (2025/2026) partem de <strong>R$ 49,90 a R$ 69,90/mês</strong>
        na entrada (Pontomais ~R$ 59,90; Tangerino/Sólides ~R$ 69,90; PontoSimples ~R$ 49,90), ou cobram por
        colaborador (<strong>R$ 2,84 a R$ 4,50</strong> por pessoa/mês: Genyo ~R$ 3,75; Tangerino ~R$ 4,50).
        O plano único do DOT-ON fica <strong>levemente abaixo da entrada do mercado</strong> e, por não cobrar
        por cabeça, fica muito mais barato conforme a empresa cresce.
    </p>
</div>

<div class="panel">
    <h2><?= icon('check', 18) ?>Integração de cobrança (Asaas)</h2>
    <ul class="lista">
        <li>Cliente da API Asaas (<code>app/includes/asaas.php</code>): clientes, assinaturas, cobranças</li>
        <li>Tabelas <code>dot_billing_config</code>, <code>dot_assinaturas</code> e <code>dot_pagamentos</code></li>
        <li>Webhook (<code>/app/api/asaas_webhook.php</code>) confirma pagamento → ativa/bloqueia empresa</li>
        <li>Página do gestor <code>/app/admin/assinatura.php</code> (assinar, pagar, histórico)</li>
        <li>Painel financeiro com MRR, recebido no mês e inadimplência em <a href="faturamento.php">Faturamento</a></li>
    </ul>
    <p class="nota">Próximos passos sugeridos: NFS-e automatizada e régua de e-mails de cobrança.</p>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
