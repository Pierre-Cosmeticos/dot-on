<?php
$titulo = 'Novidades'; $pagina = 'novidades';
$subtitulo = 'O que mudou no DOT-ON, em ordem do mais recente.';
require __DIR__ . '/_layout.php';
?>
<style>
.changelog{max-width:720px}
.cl-entry{display:grid;grid-template-columns:140px 1fr;gap:24px;padding:24px 0;border-top:1px solid var(--border)}
.cl-entry:first-child{border-top:none;padding-top:4px}
.cl-date{font-size:13px;color:var(--muted);padding-top:3px}
.cl-entry h2{font-size:20px;margin-bottom:6px}
.cl-entry>div>p{color:var(--muted);margin-bottom:14px;max-width:62ch}
.cl-list{list-style:none;display:grid;gap:0}
.cl-list li{display:grid;grid-template-columns:28px 1fr;gap:12px;padding:12px 0;border-bottom:1px solid var(--border)}
.cl-list li:last-child{border-bottom:none}
.cl-list .ic{color:var(--faint);margin-top:2px}
.cl-list strong{display:block;color:var(--heading)}
.cl-list span{color:var(--muted);font-size:14px}
.cl-h3{font-size:13px;font-weight:600;color:var(--muted);margin:18px 0 2px}
@media(max-width:700px){.cl-entry{grid-template-columns:1fr;gap:6px}}
</style>

<div class="changelog">
    <article class="cl-entry">
        <div class="cl-date"><time datetime="2026-12">dezembro de 2026</time><br><span class="stamp" style="margin-top:10px">Novo visual</span></div>
        <div>
            <h2>O DOT-ON está de cara nova</h2>
            <p>Redesenhamos o painel, o portal do funcionário e as telas de acesso. Suas batidas, cadastros, regras de jornada e relatórios continuam exatamente iguais: só a forma de ver e usar mudou.</p>

            <h3 class="cl-h3">Para quem administra</h3>
            <ul class="cl-list">
                <?php foreach (novidades_itens('gestor') as [$ic, $t, $d]): ?>
                <li><?= icon($ic, 18) ?><div><strong><?= htmlspecialchars($t) ?></strong><span><?= htmlspecialchars($d) ?></span></div></li>
                <?php endforeach; ?>
            </ul>

            <h3 class="cl-h3">Para os seus funcionários</h3>
            <ul class="cl-list">
                <?php foreach (novidades_itens('funcionario') as [$ic, $t, $d]): ?>
                <li><?= icon($ic, 18) ?><div><strong><?= htmlspecialchars($t) ?></strong><span><?= htmlspecialchars($d) ?></span></div></li>
                <?php endforeach; ?>
            </ul>

            <h3 class="cl-h3">Onde foi parar cada página</h3>
            <ul class="cl-list">
                <li><?= icon('batidas', 18) ?><div><strong>Ponto</strong><span>Batidas, Ajuste de ponto, Justificativas, Horas extras e Banco de horas.</span></div></li>
                <li><?= icon('relatorios', 18) ?><div><strong>Relatórios</strong><span>Espelho de ponto, Relatórios e AFD/AEJ, Envio da folha e Auditoria fiscal.</span></div></li>
                <li><?= icon('funcionarios', 18) ?><div><strong>Equipe e empresa</strong><span>Funcionários, Empresa, Certificado ICP e Agente Windows.</span></div></li>
                <li><?= icon('config', 18) ?><div><strong>Conta</strong><span>Configurações, Assinatura e esta página de Novidades.</span></div></li>
            </ul>
            <p style="margin-top:18px"><button type="button" class="btn btn-secondary" onclick="localStorage.removeItem('dot-novidades');location.href='index.php'"><?= icon('sparkles', 16) ?>Rever o aviso de novidades</button></p>
        </div>
    </article>
</div>
</main></body></html>
