<?php
$pagina = 'faturamento'; $titulo = 'Faturamento';
$subtitulo = 'Receita recorrente, gateway Asaas, webhook e status das assinaturas.';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/billing.php';

$pdo = db();
$msg = ''; $msg_tipo = '';

billing_ensure_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'salvar_config') {
        $campos = [
            'ambiente'    => in_array($_POST['ambiente'] ?? '', ['sandbox','production']) ? $_POST['ambiente'] : 'sandbox',
            'valor_plano' => max(0, (float)str_replace(',', '.', $_POST['valor_plano'] ?? '49.90')),
            'plano_nome'  => trim($_POST['plano_nome'] ?? 'DOT-ON Profissional') ?: 'DOT-ON Profissional',
            'dias_trial'  => max(0, min(365, (int)($_POST['dias_trial'] ?? 30))),
            'ativo'       => 1,
        ];
        // Só sobrescreve a chave se o campo veio preenchido (evita apagar por engano).
        $novaChave = AsaasClient::normalizarChave($_POST['api_key'] ?? '');
        if ($novaChave !== '' && strpos($novaChave, '••') === false) $campos['api_key'] = $novaChave;

        $novoToken = trim($_POST['webhook_token'] ?? '');
        if ($novoToken !== '') $campos['webhook_token'] = $novoToken;

        // A chave que vai valer (nova ou a já salva) precisa ser do ambiente escolhido
        // e ser aceita pelo Asaas. Antes isso só aparecia quando um cliente tentava assinar.
        $cfgAtual   = billing_config();
        $chaveFinal = $campos['api_key'] ?? (string)($cfgAtual['api_key'] ?? '');
        $mudouChave = isset($campos['api_key']);
        $mudouAmb   = $campos['ambiente'] !== ($cfgAtual['ambiente'] ?? 'sandbox');
        $erroChave  = '';
        $avisoChave = '';
        $nomeAmb    = fn($a) => $a === 'production' ? 'Produção' : 'Sandbox';

        if ($chaveFinal !== '' && ($mudouChave || $mudouAmb)) {
            $ambChave = AsaasClient::ambienteDaChave($chaveFinal);
            if ($ambChave && $ambChave !== $campos['ambiente']) {
                $erroChave = ($mudouChave ? 'A chave informada' : 'A chave salva') . ' é de ' . $nomeAmb($ambChave)
                    . ', mas o ambiente escolhido é ' . $nomeAmb($campos['ambiente']) . '. '
                    . ($mudouChave ? 'Troque o ambiente ou cole a chave certa.' : 'Cole a chave de ' . $nomeAmb($campos['ambiente']) . ' junto com a troca de ambiente.');
            } else {
                try {
                    (new AsaasClient($chaveFinal, $campos['ambiente']))->validarCredencial();
                } catch (AsaasException $e) {
                    if ($e->getCode() >= 400 && $e->getCode() < 500) {
                        $erroChave = 'O Asaas recusou a chave (' . $nomeAmb($campos['ambiente']) . '): ' . $e->getMessage()
                            . '. Gere uma nova em Integrações → Chaves de API no painel do Asaas e cole aqui.';
                    } else {
                        // Asaas fora do ar/timeout: não impede salvar, mas avisa.
                        $avisoChave = ' Não deu para validar a chave agora (' . $e->getMessage() . '); use "Testar conexão" depois.';
                    }
                }
            }
        }

        if ($erroChave) {
            $msg = 'Nada foi salvo. ' . $erroChave; $msg_tipo = 'error';
        } else {
            billing_salvar_config($campos);
            sysadmin_log('billing_config', null, ['ambiente' => $campos['ambiente'], 'valor' => $campos['valor_plano'], 'chave_trocada' => $mudouChave]);
            $msg = 'Configuração de faturamento salva.' . $avisoChave; $msg_tipo = $avisoChave ? 'error' : 'success';
        }
    }

    if ($acao === 'gerar_token') {
        billing_salvar_config(['webhook_token' => bin2hex(random_bytes(16))]);
        $msg = 'Novo token de webhook gerado. Copie-o para o painel do Asaas.'; $msg_tipo = 'success';
    }

    if ($acao === 'salvar_token') {
        // Permite colar um token definido no Asaas (ex.: gerado lá) para que os
        // dois lados batam. billing_salvar_config só toca no campo informado.
        $t = trim($_POST['webhook_token'] ?? '');
        if ($t === '') {
            $msg = 'Cole o token antes de salvar.'; $msg_tipo = 'error';
        } else {
            billing_salvar_config(['webhook_token' => $t]);
            sysadmin_log('billing_webhook_token', null, []);
            $msg = 'Token do webhook salvo. Confirme que é idêntico ao do Asaas.'; $msg_tipo = 'success';
        }
    }

    if ($acao === 'sincronizar') {
        $r = billing_reconciliar();
        if (!empty($r['ok'])) {
            $msg = "Sincronização concluída: {$r['processadas']} assinatura(s) atualizada(s)" . ($r['erros'] ? ", {$r['erros']} com erro (ver log)" : '') . '.';
            $msg_tipo = $r['erros'] ? 'error' : 'success';
        } else {
            $msg = 'Não foi possível sincronizar: ' . ($r['erro'] ?? 'erro desconhecido'); $msg_tipo = 'error';
        }
        sysadmin_log('billing_sync', null, $r);
    }

    if ($acao === 'testar') {
        $cli = AsaasClient::fromConfig();
        if (!$cli) { $msg = 'Configure a chave da API antes de testar.'; $msg_tipo = 'error'; }
        else {
            try {
                // GET leve — valida a credencial SEM criar nenhum dado no Asaas.
                $cli->validarCredencial();
                $amb = (billing_config()['ambiente'] ?? 'sandbox') === 'production' ? 'Produção' : 'Sandbox';
                $msg = "Conexão com o Asaas OK ({$amb}): credencial válida."; $msg_tipo = 'success';
            } catch (AsaasException $e) {
                $msg = 'Falha na conexão: ' . $e->getMessage() . ' (confira a chave e se o ambiente bate com ela).';
                $msg_tipo = 'error';
            }
        }
    }
}

$cfg = billing_config(true);
$configurado = billing_configurado();

// Métricas de faturamento
$assinaturas = $pdo->query("SELECT a.*, e.razao_social, e.nome_fantasia
    FROM dot_assinaturas a JOIN dot_empresas e ON e.id = a.empresa_id
    ORDER BY FIELD(a.status,'overdue','active','pending','canceled'), a.id DESC")->fetchAll();

$ativas   = array_filter($assinaturas, fn($a) => $a['status'] === 'active');
$overdue  = array_filter($assinaturas, fn($a) => $a['status'] === 'overdue');
$mrr      = array_sum(array_map(fn($a) => (float)$a['valor'], $ativas));
$recebido_mes = (float)$pdo->query("SELECT COALESCE(SUM(valor),0) FROM dot_pagamentos
    WHERE status IN ('CONFIRMED','RECEIVED','RECEIVED_IN_CASH') AND MONTH(pago_em)=MONTH(CURDATE()) AND YEAR(pago_em)=YEAR(CURDATE())")->fetchColumn();

$brl = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$webhook_url = rtrim((require __DIR__ . '/../config/app.php')['base_url'], '/') . '/api/asaas_webhook.php';
?>

<?php if ($msg): ?><div class="alert <?= $msg_tipo === 'success' ? 'alert-ok' : 'alert-erro' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<?php if ($configurado && empty($cfg['webhook_token'])): ?>
<div class="notice erro" role="status">
    <span><?= icon('alert', 17) ?>O <strong>token do webhook</strong> não está definido, então o webhook recusa todos os avisos do Asaas.
    Gere um token abaixo e cadastre o mesmo valor no Asaas.</span>
</div>
<?php endif; ?>

<?php $ambDaChave = $configurado ? AsaasClient::ambienteDaChave((string)$cfg['api_key']) : null;
if ($ambDaChave && $ambDaChave !== ($cfg['ambiente'] ?? 'sandbox')): ?>
<div class="notice erro" role="status">
    <span><?= icon('alert', 17) ?>A chave salva é de <strong><?= $ambDaChave === 'production' ? 'Produção' : 'Sandbox' ?></strong>, mas o ambiente
    está em <strong><?= ($cfg['ambiente'] ?? '') === 'production' ? 'Produção' : 'Sandbox' ?></strong>. As assinaturas vão falhar até isso bater.</span>
</div>
<?php endif; ?>

<?php if (!$configurado): ?>
<div class="notice info" role="status">
    <span><?= icon('info', 17) ?>O gateway ainda não está configurado. Preencha a <strong>chave de API do Asaas</strong> abaixo para
    ativar as cobranças. No ambiente <em>sandbox</em> nada é cobrado de verdade.</span>
</div>
<?php endif; ?>

<div class="cards">
    <div class="card">
        <div class="card-ic"><?= icon('relatorios', 16) ?><span class="lbl">MRR (receita recorrente)</span></div>
        <div class="num"><?= $brl($mrr) ?></div>
        <div class="sub"><?= count($ativas) ?> assinatura(s) ativa(s)</div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('wallet', 16) ?><span class="lbl">Recebido no mês</span></div>
        <div class="num"><?= $brl($recebido_mes) ?></div>
    </div>
    <div class="card <?= count($overdue) ? 'alert-card' : '' ?>">
        <div class="card-ic"><?= icon('alert', 16) ?><span class="lbl">Inadimplentes</span></div>
        <div class="num"><?= count($overdue) ?></div>
    </div>
    <div class="card">
        <div class="card-ic"><?= icon('layout', 16) ?><span class="lbl">Plano único</span></div>
        <div class="num"><?= $brl($cfg['valor_plano']) ?></div>
        <div class="sub">por mês · <?= htmlspecialchars($cfg['plano_nome']) ?></div>
    </div>
</div>

<div class="panel">
    <h2><?= icon('config', 18) ?>Configuração do gateway</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="salvar_config">
        <label class="cfg-row">
            <span><strong>Ambiente</strong><small>Sandbox não cobra de verdade. Produção cobra os clientes.</small></span>
            <select name="ambiente">
                <option value="sandbox" <?= ($cfg['ambiente']??'')==='sandbox'?'selected':'' ?>>Sandbox (testes)</option>
                <option value="production" <?= ($cfg['ambiente']??'')==='production'?'selected':'' ?>>Produção (cobra de verdade)</option>
            </select>
        </label>
        <label class="cfg-row">
            <span><strong>Chave da API (access_token)</strong><small><?php if ($configurado):
                $chaveSalva = AsaasClient::normalizarChave((string)$cfg['api_key']);
                $ambSalva   = AsaasClient::ambienteDaChave($chaveSalva);
                ?>Salva: <?= $ambSalva ? ($ambSalva === 'production' ? 'chave de Produção' : 'chave de Sandbox') : 'chave' ?> terminada em <code><?= htmlspecialchars(substr($chaveSalva, -4)) ?></code>.
                Deixe em branco para manter.<?php else: ?>Copie do painel do Asaas, em Integrações → Chaves de API.<?php endif; ?></small></span>
            <input type="text" name="api_key" autocomplete="off" style="width:min(100%,360px)"
                placeholder="<?= $configurado ? '•••••••• (deixe em branco para manter)' : '$aact_...' ?>">
        </label>
        <label class="cfg-row">
            <span><strong>Valor do plano (R$ por mês)</strong><small>Vale para novas assinaturas.</small></span>
            <input type="text" name="valor_plano" inputmode="decimal" value="<?= number_format((float)$cfg['valor_plano'],2,',','.') ?>">
        </label>
        <label class="cfg-row">
            <span><strong>Nome do plano</strong><small>Aparece na página de assinatura do gestor e na cobrança.</small></span>
            <input type="text" name="plano_nome" value="<?= htmlspecialchars($cfg['plano_nome']) ?>">
        </label>
        <label class="cfg-row">
            <span><strong>Dias de teste grátis</strong><small>Concedidos no cadastro de cada nova empresa.</small></span>
            <input type="number" name="dias_trial" value="<?= (int)$cfg['dias_trial'] ?>" min="0" max="365">
        </label>
        <div class="row-acoes" style="margin-top:16px">
            <button class="btn btn-primary" type="submit"><?= icon('save', 16) ?>Salvar configuração</button>
        </div>
    </form>

    <div class="row-acoes" style="margin-top:12px">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="testar">
            <button class="btn btn-secondary" type="submit"><?= icon('power', 16) ?>Testar conexão</button>
        </form>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="sincronizar">
            <button class="btn btn-secondary" type="submit" title="Consulta o Asaas e corrige o status de todas as assinaturas (o mesmo que o cron diário faz)"><?= icon('batidas', 16) ?>Sincronizar agora</button>
        </form>
    </div>
</div>

<div class="panel">
    <h2><?= icon('send', 18) ?>Webhook</h2>
    <p class="lead">
        No painel do Asaas, em <em>Integrações → Webhooks</em>, cadastre a URL abaixo e o token de autenticação.
        O Asaas avisa automaticamente cada pagamento confirmado, vencido ou estornado.
    </p>
    <div class="tbl-wrap">
    <table class="tbl kv">
        <tr><th>URL do webhook</th><td><span class="code-pill"><?= htmlspecialchars($webhook_url) ?></span></td></tr>
        <tr><th>Token de autenticação</th>
            <td>
                <div class="row-acoes">
                    <?php if (!empty($cfg['webhook_token'])): ?>
                        <span class="code-pill"><?= htmlspecialchars($cfg['webhook_token']) ?></span>
                    <?php else: ?>
                        <span class="tag tag-rejeitada">Não definido</span>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="acao" value="gerar_token">
                        <button class="btn btn-sm btn-secondary" type="submit"><?= icon('key', 15) ?>Gerar novo token</button>
                    </form>
                </div>
                <form method="post" class="row-acoes" style="margin-top:12px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="acao" value="salvar_token">
                    <label class="sr-only" for="wh-token">Token definido no Asaas</label>
                    <input type="text" id="wh-token" name="webhook_token" autocomplete="off" style="flex:1;min-width:220px;max-width:420px"
                           placeholder="Cole o token definido no Asaas (ex.: whsec_...)">
                    <button class="btn btn-sm btn-secondary" type="submit"><?= icon('save', 15) ?>Salvar token do Asaas</button>
                </form>
                <p class="nota">
                    Use isto se o token vier do Asaas. Ele precisa ser <strong>idêntico</strong> ao
                    campo “Token de autenticação” do webhook no Asaas; se não for, o webhook responde 401.
                </p>
            </td>
        </tr>
    </table>
    </div>
</div>

<div class="panel">
    <h2><?= icon('justificativas', 18) ?>Assinaturas</h2>
    <?php if ($assinaturas): ?>
    <div class="tbl-wrap">
    <table class="tbl">
        <thead><tr><th>Empresa</th><th>Status</th><th>Valor</th><th>Próx. vencimento</th><th>Pago até</th><th>Ambiente</th><th>ID da assinatura</th></tr></thead>
        <tbody>
        <?php foreach ($assinaturas as $a):
            $badge = ['active'=>'tag-aprovada','overdue'=>'tag-rejeitada','pending'=>'tag-pendente','canceled'=>'tag-encerrada'][$a['status']] ?? ''; ?>
            <tr>
                <td><strong><?= htmlspecialchars($a['nome_fantasia'] ?: $a['razao_social']) ?></strong></td>
                <td><span class="tag <?= $badge ?>"><?= htmlspecialchars($a['status']) ?></span></td>
                <td class="t"><?= $brl($a['valor']) ?></td>
                <td class="t sec"><?= $a['proximo_vencimento'] ? date('d/m/Y', strtotime($a['proximo_vencimento'])) : '—' ?></td>
                <td class="t sec"><?= !empty($a['pago_ate']) ? date('d/m/Y', strtotime($a['pago_ate'])) : '—' ?></td>
                <td class="sec"><?= htmlspecialchars($a['ambiente'] ?? '—') ?><?= ($a['ambiente'] ?? null) !== ($cfg['ambiente'] ?? 'sandbox') ? ' <span class="tag tag-pendente" title="De outro ambiente: ignorada">outro ambiente</span>' : '' ?></td>
                <td><code><?= htmlspecialchars($a['asaas_subscription_id'] ?: '—') ?></code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('wallet', 28) ?>
        <h3>Nenhuma assinatura ainda</h3>
        <p>As assinaturas aparecem aqui quando um gestor assina o plano na página de assinatura do painel.</p>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
