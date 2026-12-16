<?php
/**
 * Envio automático da folha de ponto — configuração do gestor.
 * E-mails que recebem, frequência, "Enviar agora" e histórico dos links.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/folha_envio.php';

// As ações rodam antes do layout para poder redirecionar (evita reenvio ao
// recarregar a página). O layout repete o controle de acesso e o bloqueio
// por faturamento; aqui, empresa bloqueada não executa ação nenhuma.
$u_acao = requer_painel();
$empresa_id_acao = (int)$u_acao['empresa_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $flash = ['tipo' => 'ok', 'msg' => ''];
    try {
        $acao = (string)($_POST['acao'] ?? '');
        // Empresa bloqueada no faturamento não configura nem envia, mas pode
        // sempre cancelar um link e remover um e-mail.
        if (!in_array($acao, ['cancelar', 'del_dest'], true) && !folha_empresa_liberada($empresa_id_acao)) {
            throw new InvalidArgumentException('Regularize a assinatura para usar o envio automático.');
        }
        $uid = (int)$u_acao['id'];
        // Os envios falam com o servidor de e-mail e podem demorar: libera a
        // sessão para não travar as outras abas do usuário enquanto isso.
        if (in_array($acao, ['enviar_agora', 'reenviar'], true)) session_write_close();
        switch ($acao) {
            case 'salvar':
                folha_salvar_config($empresa_id_acao, !empty($_POST['ativo']), (string)($_POST['frequencia'] ?? ''),
                    $_POST['dias'] ?? [], $_POST['dia_semana'] ?? 1, $uid);
                $flash['msg'] = 'Configuração salva.';
                break;
            case 'add_dest':
                folha_adicionar_destinatario($empresa_id_acao, (string)($_POST['email'] ?? ''), (string)($_POST['nome'] ?? ''), $uid);
                $flash['msg'] = 'E-mail adicionado.';
                break;
            case 'del_dest':
                folha_remover_destinatario($empresa_id_acao, (int)($_POST['id'] ?? 0), $uid);
                $flash['msg'] = 'E-mail removido. Os links que ele já recebeu continuam valendo até você cancelá-los no histórico.';
                break;
            case 'enviar_agora':
                $r = folha_enviar_agora($empresa_id_acao, $uid);
                $periodo = folha_fmt_data($r['inicio']) . ' a ' . folha_fmt_data($r['fim']);
                if ($r['falhas'] > 0) {
                    $flash = ['tipo' => 'erro', 'msg' => "Período $periodo: {$r['enviados']} e-mail(s) enviado(s) e {$r['falhas']} com falha. Veja o histórico abaixo."];
                } else {
                    $flash['msg'] = "Folha de $periodo enviada para {$r['enviados']} e-mail(s).";
                }
                break;
            case 'cancelar':
                $flash['msg'] = folha_cancelar_envio($empresa_id_acao, (int)($_POST['id'] ?? 0), $uid)
                    ? 'Link cancelado. Ele não abre mais.' : 'Este link já estava cancelado.';
                break;
            case 'reenviar':
                $r = folha_reenviar($empresa_id_acao, (int)($_POST['id'] ?? 0), $uid);
                $flash = $r['ok']
                    ? ['tipo' => 'ok', 'msg' => 'Novo link enviado. O link anterior deixou de valer.']
                    : ['tipo' => 'erro', 'msg' => 'Não foi possível enviar o e-mail agora. O link anterior continua valendo. Tente novamente em alguns minutos.'];
                break;
            default:
                $flash = ['tipo' => 'erro', 'msg' => 'Ação inválida.'];
        }
    } catch (InvalidArgumentException $e) {
        $flash = ['tipo' => 'erro', 'msg' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('DOT-ON folha_envio empresa ' . $empresa_id_acao . ': ' . $e->getMessage());
        $flash = ['tipo' => 'erro', 'msg' => 'Não foi possível concluir agora. Tente novamente em alguns minutos.'];
    }
    if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
    $_SESSION['folha_flash'] = $flash;
    header('Location: folha_envio.php');
    exit;
}

$titulo = 'Envio da folha'; $pagina = 'folha_envio';
$subtitulo = 'A folha de ponto da equipe chega por e-mail, com link pessoal, na frequência que você escolher.';
require __DIR__ . '/_layout.php';

$flash = $_SESSION['folha_flash'] ?? null;
unset($_SESSION['folha_flash']);

$empresa_id = (int)$user['empresa_id'];
$cfg        = folha_config($empresa_id);
$dests      = folha_destinatarios($empresa_id);
$historico  = folha_historico($empresa_id, 50);
$dias_sel   = folha_normalizar_dias($cfg['dias']);
$hoje       = folha_hoje();
$agora      = folha_agora();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// Próximo envio (até 62 dias à frente) — só para mostrar ao gestor.
$proximo = null;
if ($cfg['ativo'] && $dests) {
    // Se o envio agendado de hoje já saiu, o próximo é a partir de amanhã.
    $st = db()->prepare("SELECT COUNT(*) FROM dot_folha_envios WHERE empresa_id = ? AND origem = 'agendado' AND data_envio = ?");
    $st->execute([$empresa_id, $hoje]);
    for ($i = ((int)$st->fetchColumn() > 0 ? 1 : 0); $i <= 62; $i++) {
        $d = folha_mais_dias($hoje, $i);
        if (folha_devido($cfg, $d)) { $proximo = $d; break; }
    }
}
[$p_ini, $p_fim] = folha_periodo($cfg['frequencia'], $hoje);
$smtp_ok = (bool)smtp_config();
?>
<style>
.fe-nota{color:var(--muted);font-size:13.5px;line-height:1.55;max-width:78ch}
.fe-nota strong{color:var(--text)}
.fe-intro{margin-bottom:16px}
.fe-contagem{color:var(--muted);font-size:13px}
.fe-dests{margin-bottom:16px}
.fe-opc{font-weight:400;color:var(--muted)}
.fe-ao-lado{margin-left:10px}
.fe-bloco .fe-intro{margin-bottom:10px}
.fe-dias{display:grid;grid-template-columns:repeat(auto-fill,minmax(44px,1fr));gap:6px;max-width:560px}
.fe-dias label{display:block;position:relative;cursor:pointer;user-select:none}
.fe-dias input{position:absolute;opacity:0;width:100%;height:100%;left:0;top:0;margin:0;cursor:pointer}
.fe-dias span{display:block;text-align:center;border:1px solid var(--border-strong);border-radius:var(--r-sm);padding:8px 0;font-family:var(--font-mono);font-size:13.5px;font-variant-numeric:tabular-nums;background:var(--card);transition:background-color .12s,border-color .12s,color .12s}
.fe-dias label:hover span{background:var(--hover)}
.fe-dias input:checked+span{background:var(--primary);color:var(--on-primary);border-color:var(--primary);font-weight:600}
.fe-dias input:focus-visible+span{box-shadow:var(--focus)}
.fe-freq{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:18px}
.fe-freq label{border:1px solid var(--border-strong);border-radius:var(--r-md);padding:12px 14px;cursor:pointer;display:block;background:var(--card);transition:background-color .12s,border-color .12s}
.fe-freq label:hover{background:var(--subtle)}
.fe-freq label:has(input:checked){border-color:var(--primary);background:var(--primary-soft)}
.fe-freq label:has(input:focus-visible){box-shadow:var(--focus)}
.fe-freq strong{color:var(--heading)}
.fe-freq small{display:block;color:var(--muted);margin-top:4px;font-size:12.5px;line-height:1.4}
.fe-bloco{margin-bottom:18px}
.fe-bloco .field{max-width:260px}
.fe-liga{display:flex;align-items:center;gap:10px;margin:4px 0 18px;cursor:pointer;width:fit-content}
.fe-liga input{width:18px;height:18px}
.fe-add{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding-top:16px;border-top:1px solid var(--border)}
.fe-add .field{margin:0}
.fe-add .field.email{flex:1 1 260px;max-width:360px}
.fe-add .field.nome{flex:1 1 180px;max-width:240px}
.fe-status{margin-top:18px;padding-top:14px;border-top:1px solid var(--border)}
.fe-acoes{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end}
.fe-acoes form{margin:0}
.tbl td.nowrap{white-space:nowrap}
.tbl .tag{text-transform:none}
.tbl small.fe-nota{font-size:12.5px}
.fe-vazio{display:flex;gap:10px;align-items:flex-start;padding:14px;border:1px dashed var(--border-strong);border-radius:var(--r-md);color:var(--muted);font-size:14px;margin-bottom:16px}
.fe-vazio .ic{margin-top:2px;color:var(--faint)}
.fe-vazio strong{color:var(--text);display:block}
</style>

<?php if ($flash && $flash['msg'] !== ''): ?>
<div class="alert <?= $flash['tipo'] === 'ok' ? 'alert-ok' : 'alert-erro' ?>"><?= $h($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!$smtp_ok): ?>
<div class="notice erro" role="status"><span><?= icon('alert', 17) ?>O envio de e-mails do sistema não está configurado. Fale com o suporte antes de ativar o envio automático.</span></div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('mail', 18) ?>Quem recebe</h2>
        <span class="mono fe-contagem"><?= count($dests) ?> de <?= FOLHA_MAX_DESTINATARIOS ?></span>
    </div>
    <p class="fe-nota fe-intro">
        Contador, RH, contas a pagar ou você mesmo. Cada pessoa recebe um e-mail com um link para a folha de ponto
        de todos os funcionários. O e-mail não leva dados de funcionários, e a folha do link não mostra CPF nem PIS.
    </p>
    <?php if ($dests): ?>
    <div class="tbl-wrap fe-dests"><table class="tbl">
        <thead><tr><th>E-mail</th><th>Nome</th><th>Desde</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($dests as $d): ?>
            <tr>
                <td><?= $h($d['email']) ?></td>
                <td><?= $h($d['nome'] ?: '—') ?></td>
                <td class="t nowrap"><?= $h(folha_fmt_data($d['criado_em'])) ?></td>
                <td>
                    <div class="fe-acoes">
                    <form method="post" onsubmit="return confirm('Remover este e-mail da lista?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="acao" value="del_dest">
                        <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                        <button class="btn btn-secondary btn-sm"><?= icon('trash', 14) ?>Remover</button>
                    </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
    <div class="fe-vazio"><?= icon('inbox', 18) ?><span><strong>Ninguém recebe a folha ainda.</strong>Adicione abaixo o e-mail do contador, do RH ou o seu.</span></div>
    <?php endif; ?>

    <?php if (count($dests) < FOLHA_MAX_DESTINATARIOS): ?>
    <form method="post" class="fe-add">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="add_dest">
        <label class="field email">E-mail
            <input type="email" name="email" required maxlength="190" placeholder="contador@exemplo.com.br">
        </label>
        <label class="field nome"><span>Nome <span class="fe-opc">(opcional)</span></span>
            <input type="text" name="nome" maxlength="120" placeholder="Ex.: Contador">
        </label>
        <button class="btn btn-primary"><?= icon('plus', 16) ?>Adicionar e-mail</button>
    </form>
    <?php else: ?>
    <p class="fe-nota">Limite de <?= FOLHA_MAX_DESTINATARIOS ?> e-mails atingido. Remova um para adicionar outro.</p>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head">
        <h2><?= icon('clock', 18) ?>Quando enviar</h2>
        <?= $cfg['ativo'] ? '<span class="tag tag-aprovada">Ligado</span>' : '<span class="tag tag-encerrada">Desligado</span>' ?>
    </div>
    <form method="post" id="fe-form">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="salvar">

        <div class="fe-freq" role="radiogroup" aria-label="Frequência do envio">
            <label><input type="radio" name="frequencia" value="dias_mes" <?= $cfg['frequencia'] === 'dias_mes' ? 'checked' : '' ?>> <strong>Dias do mês</strong>
                <small>Nos dias que você marcar (ex.: 15 e 30). Folha do dia 1 até a véspera do envio.</small></label>
            <label><input type="radio" name="frequencia" value="semanal" <?= $cfg['frequencia'] === 'semanal' ? 'checked' : '' ?>> <strong>Semanal</strong>
                <small>Uma vez por semana. Folha dos 7 dias anteriores.</small></label>
            <label><input type="radio" name="frequencia" value="quinzenal" <?= $cfg['frequencia'] === 'quinzenal' ? 'checked' : '' ?>> <strong>Quinzenal</strong>
                <small>Dias 1 e 16. Folha da quinzena que fechou.</small></label>
            <label><input type="radio" name="frequencia" value="diario" <?= $cfg['frequencia'] === 'diario' ? 'checked' : '' ?>> <strong>Diário</strong>
                <small>Todo dia. Folha acumulada do mês, do dia 1 até a véspera.</small></label>
        </div>

        <div data-freq="dias_mes" class="fe-bloco">
            <p class="fe-nota fe-intro">Marque os dias do envio. Em mês que não tem o dia marcado (29, 30 ou 31), o envio sai no último dia.</p>
            <div class="fe-dias">
                <?php for ($d = 1; $d <= 31; $d++): ?>
                <label><input type="checkbox" name="dias[]" value="<?= $d ?>" <?= in_array($d, $dias_sel, true) ? 'checked' : '' ?>><span><?= $d ?></span></label>
                <?php endfor; ?>
            </div>
        </div>

        <div data-freq="semanal" class="fe-bloco">
            <label class="field">Dia da semana
                <select name="dia_semana">
                    <?php foreach (FOLHA_DIAS_SEMANA as $i => $nome): ?>
                    <option value="<?= $i ?>" <?= $cfg['dia_semana'] === $i ? 'selected' : '' ?>><?= $h($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <label class="fe-liga">
            <input type="checkbox" name="ativo" value="1" <?= $cfg['ativo'] ? 'checked' : '' ?>>
            <span><strong>Envio automático ligado</strong></span>
        </label>

        <button class="btn btn-primary"><?= icon('save', 16) ?>Salvar</button>
    </form>

    <p class="fe-nota fe-status">
        <?php if (!$cfg['ativo']): ?>
            O envio automático está <strong>desligado</strong>.
        <?php elseif (!$dests): ?>
            Envio ligado, mas <strong>sem e-mails cadastrados</strong>: nada será enviado.
        <?php elseif ($proximo): ?>
            Próximo envio: <strong class="mono"><?= $h(folha_fmt_data($proximo)) ?></strong><?= $proximo === $hoje ? ' (hoje, na próxima rodada de envios)' : ', pela manhã' ?>.
        <?php endif; ?>
        O dia do envio não entra na folha, porque ainda não terminou.
    </p>
</div>

<div class="panel">
    <h2><?= icon('send', 18) ?>Enviar agora</h2>
    <p class="fe-nota fe-intro">
        Manda já para todos os e-mails da lista, sem esperar a agenda. Período de hoje:
        <strong class="mono"><?= $h(folha_fmt_data($p_ini)) ?> a <?= $h(folha_fmt_data($p_fim)) ?></strong>.
    </p>
    <form method="post" onsubmit="return confirm('Enviar a folha de ponto agora para <?= count($dests) ?> e-mail(s)?')">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="enviar_agora">
        <button class="btn btn-primary" <?= (!$dests || !$smtp_ok) ? 'disabled' : '' ?>><?= icon('send', 16) ?>Enviar agora</button>
        <?php if (!$dests): ?><span class="fe-nota fe-ao-lado">Adicione pelo menos um e-mail para enviar.</span><?php endif; ?>
    </form>
</div>

<div class="panel">
    <h2><?= icon('inbox', 18) ?>Histórico de envios</h2>
    <p class="fe-nota fe-intro">
        Cada link vale <?= FOLHA_VALIDADE_DIAS ?> dias e é só de quem recebeu. "Aberto" pode aparecer antes de a pessoa ler,
        porque alguns programas de e-mail abrem os links sozinhos para verificá-los.
    </p>
    <?php if ($historico): ?>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Enviado em</th><th>Para</th><th>Período</th><th>Tipo</th><th>Situação</th><th>Aberto</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($historico as $v):
            $cancelado = !empty($v['cancelado_em']);
            $vencido   = !$cancelado && $v['expira_em'] < $agora;
            $falhou    = !(int)$v['email_enviado'];
            if ($cancelado)     { $tag = ['tag-encerrada', 'Cancelado']; }
            elseif ($falhou)    { $tag = ['tag-rejeitada', 'E-mail não enviado']; }
            elseif ($vencido)   { $tag = ['tag-encerrada', 'Vencido']; }
            else                { $tag = ['tag-aprovada', 'Válido até ' . folha_fmt_data($v['expira_em'])]; }
        ?>
            <tr>
                <td class="t nowrap"><?= $h(date('d/m/Y H:i', strtotime($v['criado_em']))) ?></td>
                <td><?= $h($v['email']) ?><?= $v['nome'] ? '<br><small class="fe-nota">' . $h($v['nome']) . '</small>' : '' ?></td>
                <td class="t nowrap"><?= $h(date('d/m', strtotime($v['inicio']))) ?> a <?= $h(folha_fmt_data($v['fim'])) ?></td>
                <td><span class="tag <?= $v['origem'] === 'manual' ? 'tag-aberta' : 'tag-encerrada' ?>"><?= $v['origem'] === 'manual' ? 'Manual' : 'Agendado' ?></span></td>
                <td><span class="tag <?= $tag[0] ?>"><?= $h($tag[1]) ?></span></td>
                <td class="nowrap"><?= $v['aberto_em']
                        ? '<span class="t">' . $h(date('d/m/Y H:i', strtotime($v['ultimo_acesso'] ?: $v['aberto_em']))) . '</span><br><small class="fe-nota">' . (int)$v['acessos'] . ' vez(es)</small>'
                        : '<span class="fe-nota">Ainda não</span>' ?></td>
                <td>
                    <div class="fe-acoes">
                    <?php if (!$cancelado): ?>
                        <form method="post" onsubmit="return confirm('Enviar um link novo para este e-mail? O link atual deixa de valer.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="reenviar">
                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                            <button class="btn btn-secondary btn-sm">Reenviar</button>
                        </form>
                        <?php if (!$vencido): ?>
                        <form method="post" onsubmit="return confirm('Cancelar este link? Ele deixa de abrir na hora.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="cancelar">
                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                            <button class="btn btn-ghost btn-sm">Cancelar link</button>
                        </form>
                        <?php endif; ?>
                    <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
    <div class="empty-state">
        <?= icon('inbox', 28) ?>
        <h3>Nenhum envio ainda</h3>
        <p>Cada folha enviada aparece aqui com o link, a validade e se já foi aberta. Use “Enviar agora” para mandar a primeira.</p>
    </div>
    <?php endif; ?>
</div>

<script>
(function(){
    var form = document.getElementById('fe-form');
    if (!form) return;
    function sync(){
        var f = (form.querySelector('input[name=frequencia]:checked') || {}).value;
        form.querySelectorAll('[data-freq]').forEach(function(el){
            el.style.display = el.getAttribute('data-freq') === f ? '' : 'none';
        });
    }
    form.querySelectorAll('input[name=frequencia]').forEach(function(r){ r.addEventListener('change', sync); });
    sync();
})();
</script>

</main></body></html>
