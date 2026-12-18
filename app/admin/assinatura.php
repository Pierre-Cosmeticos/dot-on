<?php
$titulo = 'Assinatura'; $pagina = 'assinatura';
$subtitulo = 'Seu plano do DOT-ON, a próxima cobrança e o histórico de pagamentos.';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/billing.php';

// Só admin/rh mexem em cobrança
if (!in_array($user['perfil'] ?? '', ['admin','rh'], true)) {
    echo '<div class="alert alert-erro">Só o administrador ou o RH podem gerenciar a assinatura. Peça a um deles para ver cobranças e pagamentos.</div></main></body></html>';
    exit;
}

$empresa_id = (int)$user['empresa_id'];
$cfg = billing_config();
$msg = ''; $msg_tipo = '';
$fmt = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '—';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'assinar') {
        if (!billing_configurado()) {
            $msg = 'O pagamento online ainda não está disponível. Fale com o suporte para ativar sua assinatura.';
            $msg_tipo = 'error';
        } else {
            try {
                $forma = in_array($_POST['forma'] ?? '', ['UNDEFINED','PIX','BOLETO','CREDIT_CARD'], true) ? $_POST['forma'] : 'UNDEFINED';
                $a = billing_assinar_empresa($empresa_id, $forma);
                auditar($user['id'], 'assinatura_criada', 'faturamento', $empresa_id, ['forma' => $forma]);
                $msg = 'Assinatura criada! Primeira cobrança em ' . $fmt($a['proximo_vencimento'] ?? null)
                     . '. Use o link de pagamento abaixo para pagar.';
                $msg_tipo = 'success';
            } catch (Throwable $e) {
                error_log('DOT-ON assinar empresa ' . $empresa_id . ': ' . $e->getMessage());
                // Só mensagens do gateway/validações vão para a tela; o resto fica no log.
                // 401/403 = credencial do DOT-ON no Asaas (problema nosso, não do cliente).
                $erroCredencial = $e instanceof AsaasException && in_array($e->getCode(), [401, 403], true);
                $msg = $erroCredencial
                    ? 'O pagamento online está temporariamente indisponível. Tente novamente mais tarde ou fale com o suporte.'
                    : ($e instanceof AsaasException
                    ? 'Não foi possível criar a assinatura: ' . $e->getMessage()
                    : 'Não foi possível criar a assinatura agora. Tente novamente em alguns minutos ou fale com o suporte.');
                $msg_tipo = 'error';
            }
        }
    }

    if ($acao === 'atualizar') {
        try {
            billing_sincronizar_assinatura($empresa_id);
            $msg = 'Status atualizado com o Asaas.'; $msg_tipo = 'success';
        } catch (Throwable $e) {
            error_log('DOT-ON sync empresa ' . $empresa_id . ': ' . $e->getMessage());
            $msg = 'Não foi possível consultar o Asaas agora. Tente novamente em alguns minutos.';
            $msg_tipo = 'error';
        }
    }

    if ($acao === 'cancelar') {
        try {
            billing_cancelar_assinatura($empresa_id);
            auditar($user['id'], 'assinatura_cancelada', 'faturamento', $empresa_id);
            $a = billing_assinatura($empresa_id);
            $msg = (!empty($a['pago_ate']) && $a['pago_ate'] >= billing_hoje())
                ? 'Assinatura cancelada. Você mantém o acesso até ' . $fmt($a['pago_ate']) . ' (fim do período pago).'
                : 'Assinatura cancelada. Nenhuma nova cobrança será gerada.';
            $msg_tipo = 'success';
        } catch (Throwable $e) {
            error_log('DOT-ON cancelar empresa ' . $empresa_id . ': ' . $e->getMessage());
            $msg = 'Não foi possível cancelar agora'
                 . ($e instanceof AsaasException ? ' (' . $e->getMessage() . ')' : '')
                 . '. Nada foi alterado — tente novamente.';
            $msg_tipo = 'error';
        }
    }
}

$emp        = billing_empresa($empresa_id);          // sem cache: reflete o POST acima
$assinatura = billing_assinatura($empresa_id);
$pagamentos = billing_pagamentos($empresa_id);
$status     = $emp['assinatura_status'] ?? 'trial';
$situacao   = billing_situacao($emp);
$valor      = billing_valor_plano();
$hoje       = billing_hoje();
$brl = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');

// Assinatura viva = existe no Asaas neste ambiente e não foi cancelada.
$viva = $assinatura && $assinatura['asaas_subscription_id'] && $assinatura['status'] !== 'canceled'
        && billing_assinatura_do_ambiente($assinatura);

// Cobrança em aberto mais antiga DA ASSINATURA ATUAL (é a que precisa ser paga).
// Cobranças de assinaturas antigas nunca são oferecidas para pagamento.
$sub_atual = $viva ? $assinatura['asaas_subscription_id'] : null;
$pagavel = fn($p) => $sub_atual && in_array($p['status'], BILLING_EM_ABERTO, true)
                     && ($p['asaas_subscription_id'] ?? null) === $sub_atual;
$em_aberto = null;
foreach (array_reverse($pagamentos) as $p) {
    if ($pagavel($p)) { $em_aberto = $p; break; }
}

$dias_trial = null;
if ($status === 'trial' && !empty($emp['trial_expira'])) {
    $dias_trial = max(0, billing_dias_entre($hoje, substr($emp['trial_expira'], 0, 10)));
}

// Rótulo e classe visual (.tag-*) de cada status da assinatura.
$labels = [
    'trial'    => ['Período de teste', 'tag-pendente'],
    'active'   => ['Assinatura ativa', 'tag-aprovada'],
    'overdue'  => ['Pagamento em atraso', 'tag-rejeitada'],
    'pending'  => ['Aguardando pagamento', 'tag-pendente'],
    'canceled' => ['Cancelada', 'tag-encerrada'],
];
[$statusLabel, $statusCor] = $labels[$status] ?? ['—', 'tag-encerrada'];
$pago_ate = ($assinatura && billing_assinatura_do_ambiente($assinatura)) ? ($assinatura['pago_ate'] ?? null) : null;
?>
<style>
.ass-resumo{display:flex;flex-wrap:wrap;gap:16px 40px;align-items:flex-start}
.ass-resumo .rot{font-size:12.5px;color:var(--muted);font-weight:600;margin-bottom:6px}
.ass-resumo .val{font-family:var(--font-mono);font-size:22px;font-weight:500;color:var(--heading);letter-spacing:-.02em;font-variant-numeric:tabular-nums;line-height:1.2}
.ass-resumo .tag{font-size:13px;padding:4px 10px;text-transform:none}
.ass-resumo .det{font-size:13px;color:var(--muted);margin-top:8px;max-width:42ch}
.fatura{border-color:color-mix(in srgb,var(--warn-fill) 45%,var(--border));background:color-mix(in srgb,var(--warn-soft) 45%,var(--card))}
.fatura.vencida{border-color:color-mix(in srgb,var(--danger) 40%,var(--border));background:color-mix(in srgb,var(--danger-soft) 45%,var(--card))}
.fatura .venc{color:var(--text)}
.fatura .venc strong{font-family:var(--font-mono);font-weight:600}
.ass-botoes{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:14px}
.ass-botoes form{margin:0}
.ass-nota{font-size:13px;color:var(--muted);margin-top:10px;max-width:70ch}
.plano-preco{display:flex;align-items:baseline;gap:8px;margin:4px 0 16px;flex-wrap:wrap}
.plano-preco .valor{font-family:var(--font-mono);font-size:36px;font-weight:500;color:var(--heading);letter-spacing:-.03em;font-variant-numeric:tabular-nums;line-height:1}
.plano-preco .per{color:var(--muted)}
.plano-itens{list-style:none;display:grid;gap:8px;margin-bottom:18px;font-size:14.5px}
.plano-itens li{display:flex;gap:10px;align-items:flex-start}
.plano-itens .ic{color:var(--success);margin-top:2px}
.ass-form{display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;padding-top:16px;border-top:1px solid var(--border)}
.ass-form .field{margin:0;flex:1 1 260px;max-width:420px;min-width:0}
.ass-form select{width:100%;min-width:0}
.plano-rodape{padding-top:16px;border-top:1px solid var(--border)}
.tbl td.dir{text-align:right}
</style>
<?php if ($msg): ?><div class="alert <?= $msg_tipo==='success' ? 'alert-ok' : 'alert-erro' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="panel">
    <h2><?= icon('wallet', 18) ?>Sua assinatura</h2>
    <div class="ass-resumo">
        <div>
            <div class="rot">Status</div>
            <span class="tag <?= $statusCor ?>"><?= $statusLabel ?></span>
            <?php if ($dias_trial !== null): ?>
                <div class="det"><span class="mono"><?= $dias_trial ?></span> dia(s) restante(s) de teste grátis</div>
            <?php endif; ?>
            <?php if (in_array($status, ['pending','overdue'], true) && $situacao['dias_ate_bloqueio'] !== null && $situacao['liberado']
                      && $viva && !empty($assinatura['proximo_vencimento']) && $assinatura['proximo_vencimento'] <= $hoje): ?>
                <div class="det">Acesso garantido por mais <span class="mono"><?= (int)$situacao['dias_ate_bloqueio'] ?></span> dia(s) enquanto o pagamento não compensa</div>
            <?php endif; ?>
        </div>
        <?php if ($viva && $assinatura['proximo_vencimento']): ?>
        <div>
            <div class="rot"><?= $status === 'overdue' ? 'Venceu em' : 'Próximo vencimento' ?></div>
            <div class="val"><?= $fmt($assinatura['proximo_vencimento']) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($pago_ate && $pago_ate >= $hoje && !($viva && $pago_ate === ($assinatura['proximo_vencimento'] ?? null))): ?>
        <div>
            <div class="rot">Pago até</div>
            <div class="val"><?= $fmt($pago_ate) ?></div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
// Em dia: a próxima fatura (gerada pelo Asaas com antecedência) só ganha destaque
// perto do vencimento; antes disso fica no histórico.
$destacar_fatura = $em_aberto && $viva
    && ($status !== 'active' || ($em_aberto['vencimento'] && $em_aberto['vencimento'] <= billing_data_mais_dias($hoje, 7)));
?>
<?php if ($destacar_fatura): ?>
<div class="panel fatura <?= $em_aberto['status']==='OVERDUE' ? 'vencida' : '' ?>">
    <h2><?= icon($em_aberto['status']==='OVERDUE' ? 'alert' : 'clock', 18) ?>Fatura em aberto: <span class="mono"><?= $brl($em_aberto['valor']) ?></span></h2>
    <p class="venc"><?= $em_aberto['status']==='OVERDUE' ? 'Venceu em' : 'Vence em' ?> <strong><?= $fmt($em_aberto['vencimento']) ?></strong></p>
    <div class="ass-botoes">
        <?php if ($em_aberto['url_fatura']): ?>
            <a href="<?= htmlspecialchars($em_aberto['url_fatura']) ?>" target="_blank" rel="noopener" class="btn btn-primary"><?= icon('wallet', 16) ?>Pagar agora (Pix, boleto ou cartão)</a>
        <?php endif; ?>
        <?php if ($em_aberto['url_boleto']): ?>
            <a href="<?= htmlspecialchars($em_aberto['url_boleto']) ?>" target="_blank" rel="noopener" class="btn btn-secondary"><?= icon('print', 16) ?>Abrir boleto</a>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="atualizar">
            <button class="btn btn-ghost" type="submit"><?= icon('check', 16) ?>Já paguei: atualizar status</button>
        </form>
    </div>
    <p class="ass-nota">Pix e cartão confirmam na hora; boleto leva até 3 dias úteis.</p>
</div>
<?php elseif ($viva && !$em_aberto && $status !== 'active'): /* cobrança ainda não sincronizada */ ?>
<div class="panel">
    <h2><?= icon('clock', 18) ?>Gerando sua cobrança</h2>
    <p>Sua assinatura foi criada e o Asaas está gerando a cobrança. Isso costuma levar poucos instantes.</p>
    <form method="post" class="ass-botoes">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="atualizar">
        <button class="btn btn-secondary" type="submit"><?= icon('batidas', 16) ?>Atualizar status</button>
    </form>
</div>
<?php endif; ?>

<div class="panel">
    <h2><?= icon('layout', 18) ?>Plano <?= htmlspecialchars($cfg['plano_nome']) ?></h2>
    <div class="plano-preco">
        <span class="valor"><?= $brl($valor) ?></span>
        <span class="per">por mês · valor único, sem cobrança por funcionário</span>
    </div>
    <ul class="plano-itens">
        <li><?= icon('check', 16) ?>Funcionários ilimitados</li>
        <li><?= icon('check', 16) ?>Registro de ponto pelo Agente Windows + navegador (com geolocalização)</li>
        <li><?= icon('check', 16) ?>Comprovante de Registro de Ponto (CRP) por e-mail em toda batida</li>
        <li><?= icon('check', 16) ?>Banco de horas, horas extras, faltas e abonos</li>
        <li><?= icon('check', 16) ?>Espelho de ponto, AFD e AEJ para a fiscalização</li>
        <li><?= icon('check', 16) ?>Certificado ICP-Brasil (A1) e assinatura dos arquivos</li>
        <li><?= icon('check', 16) ?>Painel do gestor completo + auditoria fiscal</li>
    </ul>

    <?php if ($viva): ?>
        <div class="plano-rodape">
        <?php if ($status === 'active'): ?>
            <div class="alert alert-ok"><?= icon('check', 17) ?><span>Sua assinatura está ativa. Obrigado por usar o DOT-ON!</span></div>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('Cancelar a assinatura? Nenhuma nova cobrança será gerada e você mantém o acesso até o fim do período já pago.');">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="cancelar">
            <button class="btn btn-ghost" type="submit"><?= icon('x', 16) ?>Cancelar assinatura</button>
        </form>
        <p class="ass-nota">Ao cancelar, nenhuma nova cobrança é gerada e você mantém o acesso até o fim do período já pago.</p>
        </div>
    <?php else: ?>
        <?php
            $primeiro = billing_primeiro_vencimento($emp, billing_assinatura_do_ambiente($assinatura) ? $assinatura : null);
        ?>
        <form method="post" class="ass-form">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="assinar">
            <label class="field">Forma de pagamento
                <select name="forma">
                    <option value="UNDEFINED">Escolher na hora de pagar (Pix, boleto ou cartão)</option>
                    <option value="PIX">Pix</option>
                    <option value="BOLETO">Boleto</option>
                    <option value="CREDIT_CARD">Cartão de crédito</option>
                </select>
            </label>
            <button class="btn btn-primary" type="submit"><span><?= $status === 'canceled' ? 'Assinar novamente' : 'Assinar agora' ?> · <span class="mono"><?= $brl($valor) ?></span>/mês</span></button>
        </form>
        <p class="ass-nota">
            <?php if ($primeiro > $hoje): ?>
                A primeira cobrança vence em <strong><?= $fmt($primeiro) ?></strong><?= $status === 'trial' ? ' (fim do seu teste grátis: você não perde nenhum dia)' : ' (fim do período já pago)' ?>.
            <?php else: ?>
                A primeira cobrança vence hoje.
            <?php endif; ?>
        </p>
        <?php if (!billing_configurado()): ?>
            <p class="ass-nota">O pagamento online está sendo ativado. Se precisar, fale com o suporte.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= icon('relatorios', 18) ?>Histórico de pagamentos</h2>
    <?php
    $formas  = ['UNDEFINED'=>'A escolher','PIX'=>'Pix','BOLETO'=>'Boleto','CREDIT_CARD'=>'Cartão'];
    $rotulos = ['PENDING'=>'Em aberto','OVERDUE'=>'Vencida','CONFIRMED'=>'Paga','RECEIVED'=>'Paga','RECEIVED_IN_CASH'=>'Paga',
                'REFUNDED'=>'Estornada','CHARGEBACK_REQUESTED'=>'Contestada','AWAITING_RISK_ANALYSIS'=>'Em análise'];
    if ($pagamentos): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Vencimento</th><th>Valor</th><th>Forma</th><th>Status</th><th>Pago em</th><th></th></tr></thead>
        <tbody>
        <?php
        foreach ($pagamentos as $p):
            $pago = in_array($p['status'], BILLING_PAGOS, true);
            $tag_st = $pago ? 'tag-aprovada' : ($p['status']==='OVERDUE' ? 'tag-rejeitada' : ($p['status']==='PENDING' ? 'tag-pendente' : 'tag-encerrada')); ?>
            <tr>
                <td class="t"><?= $fmt($p['vencimento']) ?></td>
                <td class="t"><?= $brl($p['valor']) ?></td>
                <td><?= htmlspecialchars($formas[$p['forma']] ?? ($p['forma'] ?: '—')) ?></td>
                <td><span class="tag <?= $tag_st ?>"><?= htmlspecialchars($rotulos[$p['status']] ?? $p['status']) ?></span></td>
                <td class="t"><?= $fmt($p['pago_em']) ?></td>
                <td class="dir"><?php if ($p['url_fatura'] && $pagavel($p)): ?><a href="<?= htmlspecialchars($p['url_fatura']) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Pagar</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('wallet', 28) ?>
        <h3>Nenhuma cobrança ainda</h3>
        <p>As cobranças aparecem aqui depois que você assina o plano. Durante o teste grátis, nada é cobrado.</p>
    </div>
    <?php endif; ?>
</div>
</main></body></html>
