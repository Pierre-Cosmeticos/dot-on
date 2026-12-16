<?php
$titulo = 'Agente Windows'; $pagina = 'downloads';
$subtitulo = 'Registra o ponto no Windows do funcionário e lembra do fim do expediente.';
$tem_exe = file_exists(__DIR__ . '/../downloads/DOT-ON-Agent.exe');
require_once __DIR__ . '/../includes/icons.php';
$acoes_topo = '<a href="../downloads/dot-on-agent.zip" class="btn btn-primary" download>' . icon('downloads', 16) . 'Baixar agente (.zip)</a>';
require __DIR__ . '/_layout.php';

$base = '../downloads/';
?>
<style>
.dl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px;align-items:start}
.dl-grid .panel{margin-bottom:0}
.panel .dl-texto{color:var(--text);font-size:14px;max-width:70ch}
.panel .dl-texto + .dl-texto{margin-top:8px}
.panel .dl-acao{margin-top:14px}
.panel .dl-nota{display:flex;gap:6px;align-items:flex-start;color:var(--muted);font-size:13px;margin-top:12px;max-width:70ch}
.panel .dl-nota .ic{margin-top:2px}
.dl-lista{margin:8px 0 0 20px;font-size:14px;line-height:1.75}
.dl-lista li::marker{color:var(--faint)}
.dl-sec{margin-top:20px}
.steps li code{overflow-wrap:anywhere}
</style>

<div class="notice info" role="note">
    <span><?= icon('info', 17) ?>O encerramento do expediente é sempre feito pelo funcionário: o agente só lembra no horário previsto e nunca bloqueia a tela.</span>
</div>

<div class="dl-grid">
    <section class="panel">
        <div class="panel-head"><h2><?= icon('downloads', 18) ?>Agente Python</h2><span class="tag tag-aberta">Recomendado</span></div>
        <p class="dl-texto">Pacote com o código do agente. Requer <strong>Python 3.10+</strong> no Windows e já vem com a URL de produção configurada.</p>
        <p class="dl-acao"><a href="<?= $base ?>dot-on-agent.zip" class="btn btn-secondary" download><?= icon('downloads', 16) ?>Baixar dot-on-agent.zip</a></p>
        <p class="dl-nota"><?= icon('lightbulb', 14) ?><span>Para entregar aos funcionários já configurado por empresa (sem digitar a URL), use a página
            <strong>Instaladores personalizados</strong> no painel SysAdmin: ela gera um ZIP com o <code>dot-on.ini</code> da empresa embutido.</span></p>
    </section>

    <section class="panel">
        <h2><?= icon('downloads', 18) ?>Executável standalone (.exe)</h2>
        <p class="dl-texto">Arquivo único <code>.exe</code>, sem precisar instalar Python.</p>
        <?php if ($tem_exe): ?>
            <p class="dl-acao"><a href="<?= $base ?>DOT-ON-Agent.exe" class="btn btn-secondary" download><?= icon('downloads', 16) ?>Baixar DOT-ON-Agent.exe</a></p>
            <p class="dl-nota"><?= icon('info', 14) ?><span>Na primeira execução o Windows Defender pode mostrar “App não reconhecido”: clique em “Mais informações” → “Executar assim mesmo”.</span></p>
        <?php else: ?>
            <div class="alert alert-warn"><?= icon('alert', 17) ?><span>Ainda não disponível: o <code>.exe</code> precisa ser gerado e enviado ao servidor. Enquanto isso, use o agente Python.</span></div>
        <?php endif; ?>
        <p class="dl-nota"><?= icon('lightbulb', 14) ?><span>Gerado com <code>pyinstaller --onefile --windowed --name DOT-ON-Agent agent.py</code> e enviado para <code>app/downloads/DOT-ON-Agent.exe</code>.</span></p>
    </section>
</div>

<div class="panel dl-sec">
    <h2><?= icon('config', 18) ?>Configuração inicial (pacote Python)</h2>
    <ol class="steps">
        <li><span>Baixe o ZIP e descompacte em uma pasta (ex.: <code>C:\DOT-ON\</code>).</span></li>
        <li><span>Instale as dependências: <code>pip install -r requirements.txt</code></span></li>
        <li><span>Execute: <code>python agent.py</code></span></li>
        <li><span>Na tela de login, confirme o endereço do servidor: <code>https://dot-on.com.br/app/api/</code></span></li>
        <li><span>Entre com o e-mail e a senha cadastrados no painel. No primeiro acesso o agente pede a troca de senha.</span></li>
        <li><span>O agente fica na bandeja do sistema: pode fechar a janela que ele continua rodando.</span></li>
    </ol>
</div>

<div class="panel">
    <h2><?= icon('empresa', 18) ?>Distribuição em vários computadores</h2>
    <p class="dl-texto">Para implantar em muitos PCs de uma vez:</p>
    <ul class="dl-lista">
        <li>Use <strong>GPO do Active Directory</strong> para distribuir o .exe e colocá-lo na inicialização.</li>
        <li>Ou crie um script PowerShell que baixa e instala via SCCM/Intune.</li>
        <li>O servidor já registra IP e nome do computador de cada batida (auditoria).</li>
    </ul>
</div>
</main></body></html>
