<?php
/**
 * Wizard de cadastro de empresa - DOT-ON SaaS
 * 5 etapas: Conta → Empresa → Jornada → Funcionários → Confirmação
 */
session_start();
require_once __DIR__ . '/includes/icons.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#f6f7f9">
<title>Criar conta grátis · DOT-ON</title>
<meta name="description" content="Crie a conta da sua empresa no DOT-ON: ponto eletrônico para escritório e home office. 30 dias grátis, sem cartão.">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='12' fill='none' stroke='%232457f5' stroke-width='4.5'/><circle cx='16' cy='16' r='5' fill='%2319b36b'/></svg>">
<link rel="preload" href="assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
<script>(function(){try{if(localStorage.getItem('dot-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
<link rel="stylesheet" href="assets/css/style.css">
<style>
body{background:var(--bg);min-height:100vh;
    padding:max(16px,env(safe-area-inset-top)) 16px max(32px,env(safe-area-inset-bottom))}
.topo{max-width:1040px;margin:0 auto 18px;display:flex;align-items:center;justify-content:space-between;gap:12px}
.topo .marca{display:flex;align-items:center;gap:10px;font-weight:600;font-size:19px;letter-spacing:-.02em;color:var(--heading)}
.topo .marca:hover{text-decoration:none}
.topo .entrar{font-size:14px;color:var(--muted)}
.topo .entrar a{font-weight:600}
.palco{max-width:1040px;margin:0 auto;display:grid;grid-template-columns:1fr;gap:20px;align-items:start}

/* coluna de valor (computador) */
.valor{display:none}
.valor h1{font-size:34px;font-weight:600;letter-spacing:-.035em;line-height:1.08}
.valor .lead{color:var(--muted);font-size:16px;margin-top:12px;max-width:34ch}
.valor ul{list-style:none;margin-top:26px;display:grid;gap:16px}
.valor li{display:grid;grid-template-columns:36px 1fr;gap:12px;align-items:start;font-size:14.5px;color:var(--muted)}
.valor li strong{display:block;color:var(--heading);font-size:15px}
.valor li .ic-wrap{width:36px;height:36px;border-radius:var(--r-md);display:grid;place-items:center;background:var(--primary-soft);color:var(--primary)}
.valor .preco{margin-top:26px;padding-top:18px;border-top:1px solid var(--border);font-size:14px;color:var(--muted)}

/* cartão do formulário */
.wizard{background:var(--card);border:1px solid var(--border);border-radius:var(--r-xl);box-shadow:var(--shadow-lg);overflow:hidden}
.wizard-header{padding:22px 24px 0}
.wizard-header h1{font-size:24px;font-weight:600;letter-spacing:-.03em;line-height:1.15}
.wizard-header .sub{font-size:14px;color:var(--muted);margin-top:4px}

.steps-nav{display:flex;gap:6px;padding:16px 24px 0;list-style:none}
.step-dot{flex:1;min-width:0;font-size:12.5px;font-weight:600;color:var(--muted);display:flex;flex-direction:column;gap:7px}
.step-dot::before{content:"";display:block;height:4px;border-radius:4px;background:var(--subtle);box-shadow:inset 0 0 0 1px var(--border);transition:background-color .25s}
.step-dot.active{color:var(--primary)}
.step-dot.active::before{background:var(--primary);box-shadow:none}
.step-dot.done{color:var(--success)}
.step-dot.done::before{background:var(--success);box-shadow:none}
.step-dot span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

.wizard-body{padding:22px 24px 24px}
.wizard-body .step h2{font-size:22px;font-weight:600;letter-spacing:-.025em;line-height:1.2}
.wizard-body .step-desc{color:var(--muted);margin:6px 0 20px;font-size:14.5px}
.field{margin-bottom:16px}
.field input,.field select{width:100%;min-height:46px;font-size:16px;font-weight:400}
.field .opc{font-weight:400;color:var(--muted)}
.field .hint{font-size:12.5px;color:var(--muted);font-weight:400}
.field .err{font-size:13px;color:var(--danger);font-weight:500;display:none}
.field.has-error input{border-color:var(--danger)}
.field.has-error .err{display:block}
.row{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
.row-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:0 14px}
.mono-in{font-family:var(--font-mono);font-variant-numeric:tabular-nums}

.checkbox-group{display:flex;gap:6px;flex-wrap:wrap}
.checkbox-group label{flex:1;min-width:44px;min-height:44px;display:grid;place-items:center;background:var(--card);border:1px solid var(--border-strong);border-radius:var(--r-md);cursor:pointer;font-size:14px;font-weight:600;color:var(--text);position:relative;transition:background-color .12s,border-color .12s,color .12s}
.checkbox-group input{position:absolute;opacity:0;width:1px;height:1px;pointer-events:none}
.checkbox-group label:has(input:checked){background:var(--primary);border-color:var(--primary);color:var(--on-primary)}
.checkbox-group label:has(input:focus-visible){box-shadow:var(--focus)}

.box{display:flex;gap:10px;align-items:flex-start;background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md);padding:12px 14px;margin:18px 0 0;font-size:14px;color:var(--muted)}
.box .ic{margin-top:1px;flex-shrink:0}
.box strong{color:var(--text)}
.box.success{background:var(--success-soft);border-color:color-mix(in srgb,var(--success) 30%,transparent);color:var(--success)}
.box.success strong{color:inherit}
.box.warn{background:var(--warn-soft);border-color:color-mix(in srgb,var(--warn-fill) 40%,transparent);color:var(--warn)}
.box.warn strong,.box.warn a{color:inherit}
.box a{font-weight:600;text-decoration:underline}
.box .mono{color:var(--text)}

.btns{display:flex;gap:10px;margin-top:24px;justify-content:space-between;align-items:center}
.btns .btn{min-height:48px;padding:12px 20px;font-size:15px}
#btn_next{margin-left:auto}
.spinner{display:none;width:16px;height:16px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .8s linear infinite}
.spinner.show{display:inline-block}
@keyframes spin{to{transform:rotate(360deg)}}

.upload-zone{border:1.5px dashed var(--border-strong);border-radius:var(--r-lg);padding:26px 18px;text-align:center;cursor:pointer;transition:border-color .15s,background-color .15s;background:var(--subtle)}
.upload-zone:hover,.upload-zone:focus-visible{border-color:var(--primary);background:var(--primary-soft)}
.upload-zone.has-file{border-color:var(--success);border-style:solid;background:var(--success-soft)}
.upload-zone .icon{width:44px;height:44px;border-radius:var(--r-md);display:grid;place-items:center;margin:0 auto 10px;background:var(--card);color:var(--primary);border:1px solid var(--border)}
.upload-zone .title{font-weight:600;color:var(--heading)}
.upload-zone .hint{font-size:13px;color:var(--muted);margin-top:6px}
.preview{margin-top:14px;max-height:220px;overflow:auto;border:1px solid var(--border);border-radius:var(--r-md);font-size:13px}
.preview table{width:100%;border-collapse:collapse}
.preview th,.preview td{padding:7px 10px;text-align:left;border-bottom:1px solid var(--border)}
.preview th{background:var(--subtle);font-weight:600;color:var(--muted);position:sticky;top:0}
.preview td:nth-child(n+3){font-family:var(--font-mono);font-size:12.5px}
.toggle-row{margin-top:16px;padding:14px 16px;background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md);display:flex;justify-content:space-between;align-items:center;gap:14px}
.toggle-row > label:first-child{font-weight:500;color:var(--text);cursor:pointer;font-size:14px}

.success-screen{text-align:left}
.success-screen .check{width:52px;height:52px;border-radius:50%;display:grid;place-items:center;background:var(--success-soft);color:var(--success);margin-bottom:14px}
.success-screen h2{font-size:24px}
.success-screen .credentials{background:var(--subtle);border:1px solid var(--border);border-radius:var(--r-md);padding:14px 16px;margin:18px 0 0;font-size:14px;display:grid;gap:4px}
.success-screen .credentials strong{color:var(--muted);font-weight:600}
.acoes-fim{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:22px}
.acoes-fim .btn{min-height:48px}
.rodape{max-width:1040px;margin:18px auto 0;text-align:center;font-size:12.5px;color:var(--muted)}

@media (max-width:600px){
    .row,.row-3{grid-template-columns:1fr}
    .wizard-header,.wizard-body{padding-left:18px;padding-right:18px}
    .steps-nav{padding-left:18px;padding-right:18px}
    .step-dot span{display:none}
    .step-dot.active span{display:block;overflow:visible}
    .acoes-fim{grid-template-columns:1fr}
    .row-3 .field:nth-child(2),.row-3 .field:nth-child(3){display:inline-block;width:calc(50% - 7px)}
    .row-3 .field:nth-child(3){margin-left:10px}
    .row-3{display:block}
}
@media (min-width:900px){
    .palco{grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:48px;padding-top:24px}
    .valor{display:block;position:sticky;top:32px}
    .wizard-header{display:none}
    .steps-nav{padding-top:22px}
}
</style>
</head>
<body>

<header class="topo">
    <a class="marca" href="index.php"><?= icon_logo(28) ?><span>DOT-ON</span></a>
    <span class="entrar">Já tem conta? <a href="admin/login.php">Entrar</a></span>
</header>

<div class="palco">
<aside class="valor">
    <h1 class="valor-h1">Ponto eletrônico da sua empresa, no ar hoje</h1>
    <p class="lead">Funciona para quem está no escritório e para quem trabalha de casa.</p>
    <ul>
        <li><span class="ic-wrap"><?= icon('smartphone', 18) ?></span><div><strong>Bate ponto no celular ou no PC</strong>Pelo navegador, com localização, ou pelo agente Windows.</div></li>
        <li><span class="ic-wrap"><?= icon('shield', 18) ?></span><div><strong>Comprovante a cada batida</strong>Com QR Code para conferência, conforme a Portaria MTP 671/2021.</div></li>
        <li><span class="ic-wrap"><?= icon('espelho', 18) ?></span><div><strong>Espelho, banco de horas e AFD/AEJ</strong>Tudo calculado e pronto para exportar.</div></li>
    </ul>
    <p class="preco"><strong style="color:var(--text)">30 dias grátis, sem cartão.</strong></p>
</aside>

<main class="wizard">
<div class="wizard-header">
    <h1>Criar conta grátis</h1>
    <div class="sub">4 etapas curtas · 30 dias grátis · sem cartão de crédito</div>
</div>

<ol class="steps-nav" aria-label="Etapas do cadastro">
    <li class="step-dot active" data-num="1" id="snav-1"><span>1. Você</span></li>
    <li class="step-dot" data-num="2" id="snav-2"><span>2. Empresa</span></li>
    <li class="step-dot" data-num="3" id="snav-3"><span>3. Jornada</span></li>
    <li class="step-dot" data-num="4" id="snav-4"><span>4. Equipe</span></li>
    <li class="step-dot" data-num="5" id="snav-5"><span>Pronto</span></li>
</ol>

<form class="wizard-body" id="wizard_form" novalidate onsubmit="event.preventDefault(); goNext();">

<!-- ETAPA 1: CONTA -->
<div class="step" id="step-1">
<h2>Quem vai administrar a conta?</h2>
<p class="step-desc">Você entra no painel com este e-mail e esta senha.</p>
<label class="field" for="f_nome">Seu nome completo
    <input type="text" id="f_nome" placeholder="Ex.: Maria Silva" autocomplete="name" required>
    <span class="err" role="alert"></span>
</label>
<label class="field" for="f_email">E-mail de trabalho
    <input type="email" id="f_email" placeholder="voce@suaempresa.com.br" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" required>
    <span class="err" role="alert"></span>
</label>
<div class="row">
<label class="field" for="f_senha">Crie uma senha
    <input type="password" id="f_senha" placeholder="Mínimo de 8 caracteres" minlength="8" autocomplete="new-password" required>
    <span class="err" role="alert"></span>
</label>
<label class="field" for="f_celular">Celular <span class="opc">(opcional)</span>
    <input type="tel" id="f_celular" placeholder="(11) 99999-9999" autocomplete="tel" inputmode="tel">
</label>
</div>
<div class="box"><?= icon('certificado', 17) ?><span>Sua senha é guardada criptografada (bcrypt). Ninguém da equipe DOT-ON consegue vê-la.</span></div>
</div>

<!-- ETAPA 2: EMPRESA -->
<div class="step" id="step-2" style="display:none">
<h2>Sua empresa</h2>
<p class="step-desc">Digite o CNPJ: buscamos a razão social e o endereço na Receita Federal para você.</p>
<div class="row">
<label class="field" for="f_cnpj">CNPJ
    <input type="text" id="f_cnpj" class="mono-in" placeholder="00.000.000/0001-00" maxlength="18" inputmode="numeric" autocomplete="off" required>
    <span class="err" role="alert"></span>
</label>
<label class="field" for="f_razao">Razão social
    <input type="text" id="f_razao" placeholder="EMPRESA LTDA" autocomplete="organization">
    <span class="err" role="alert"></span>
</label>
</div>
<label class="field" for="f_fantasia">Nome fantasia <span class="opc">(opcional)</span>
    <input type="text" id="f_fantasia" placeholder="Como a equipe chama a empresa">
</label>
<div class="row">
<label class="field" for="f_tel">Telefone <span class="opc">(opcional)</span>
    <input type="tel" id="f_tel" placeholder="(11) 3000-0000" autocomplete="tel" inputmode="tel">
</label>
<label class="field" for="f_setor">Setor <span class="opc">(opcional)</span>
    <select id="f_setor"><option value="">Selecione</option><option>Comércio</option><option>Indústria</option><option>Serviços</option><option>Tecnologia</option><option>Saúde</option><option>Educação</option><option>Construção</option><option>Outro</option></select>
</label>
</div>
<div class="row">
<label class="field" for="f_cep">CEP <span class="opc">(opcional)</span>
    <input type="text" id="f_cep" class="mono-in" placeholder="00000-000" maxlength="9" inputmode="numeric" autocomplete="postal-code">
</label>
<label class="field" for="f_cidade">Cidade / UF <span class="opc">(opcional)</span>
    <input type="text" id="f_cidade" placeholder="São Paulo / SP" autocomplete="address-level2">
</label>
</div>
<label class="field" for="f_endereco">Endereço <span class="opc">(opcional)</span>
    <input type="text" id="f_endereco" placeholder="Rua, número, bairro" autocomplete="street-address">
</label>
</div>

<!-- ETAPA 3: JORNADA -->
<div class="step" id="step-3" style="display:none">
<h2>Jornada padrão</h2>
<p class="step-desc">O horário da maioria da equipe. Escalas diferentes você ajusta depois, por funcionário.</p>
<div class="row-3">
<label class="field" for="f_entrada">Entrada
    <input type="time" id="f_entrada" class="mono-in" value="08:00">
</label>
<label class="field" for="f_almoco_ini">Saída p/ almoço
    <input type="time" id="f_almoco_ini" class="mono-in" value="12:00">
</label>
<label class="field" for="f_almoco_fim">Volta do almoço
    <input type="time" id="f_almoco_fim" class="mono-in" value="13:00">
</label>
</div>
<div class="row">
<label class="field" for="f_saida">Saída
    <input type="time" id="f_saida" class="mono-in" value="17:00">
</label>
<label class="field" for="f_tolerancia">Tolerância (minutos)
    <input type="number" id="f_tolerancia" class="mono-in" value="10" min="0" max="60" inputmode="numeric">
</label>
</div>
<fieldset class="field" style="border:0" id="dias_field">
<legend style="margin-bottom:6px">Dias de trabalho</legend>
<div class="checkbox-group">
<label><input type="checkbox" value="1" checked> <span>Seg</span></label>
<label><input type="checkbox" value="2" checked> <span>Ter</span></label>
<label><input type="checkbox" value="4" checked> <span>Qua</span></label>
<label><input type="checkbox" value="8" checked> <span>Qui</span></label>
<label><input type="checkbox" value="16" checked> <span>Sex</span></label>
<label><input type="checkbox" value="32"> <span>Sáb</span></label>
<label><input type="checkbox" value="64"> <span>Dom</span></label>
</div>
<span class="err" role="alert"></span>
</fieldset>
<div class="box"><?= icon('clock', 17) ?><span>Carga semanal: <strong class="mono" id="carga_calc">40h/semana</strong> · <span id="carga_msg">Padrão CLT</span></span></div>
</div>

<!-- ETAPA 4: FUNCIONÁRIOS -->
<div class="step" id="step-4" style="display:none">
<h2>Traga sua equipe</h2>
<p class="step-desc">Envie uma planilha com os funcionários. Se preferir, pule esta etapa e cadastre depois pelo painel.</p>

<div class="upload-zone" id="upload_zone" role="button" tabindex="0" onclick="document.getElementById('f_funcs').click()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
<div class="icon"><?= icon('upload', 20) ?></div>
<div class="title">Toque para escolher a planilha</div>
<div class="hint">CSV ou XLSX com as colunas <strong>nome</strong> e <strong>email</strong>. CPF e matrícula são opcionais.</div>
<input type="file" id="f_funcs" accept=".csv,.xlsx,.xls" style="display:none">
</div>

<div class="preview" id="preview" style="display:none"></div>

<div class="toggle-row">
<label for="f_enviar_email">Mandar e-mail de boas-vindas para cada funcionário, com o link de acesso e uma senha temporária</label>
<label class="switch"><input type="checkbox" id="f_enviar_email" checked><span class="slider"></span></label>
</div>

<div class="box"><?= icon('downloads', 17) ?><span>Não tem a planilha pronta? <a href="#" id="dl_modelo">Baixe o modelo (CSV)</a> e preencha.</span></div>
</div>

<!-- ETAPA 5: CONFIRMAÇÃO -->
<div class="step" id="step-5" style="display:none">
<div class="success-screen">
<div class="check"><?= icon('check', 26) ?></div>
<h2>Conta criada</h2>
<p class="step-desc" id="success_msg">Sua conta está pronta para usar.</p>

<div class="credentials" id="creds_box">
<span id="creds_email"></span>
<span id="creds_senha"></span>
</div>

<div class="box success" id="box_emails"><?= icon('mail', 17) ?><span><strong>E-mails de boas-vindas enviados.</strong> Cada funcionário recebeu o link de acesso e uma senha temporária.</span></div>

<div class="acoes-fim">
<a href="admin/login.php" class="btn btn-primary"><?= icon('login', 18) ?>Entrar no painel</a>
<a href="downloads/DOT-ON-Agent.exe" class="btn btn-secondary"><?= icon('downloads', 18) ?>Baixar agente Windows</a>
</div>
</div>
</div>

<div class="btns" id="btns_nav">
<button type="button" class="btn btn-ghost" id="btn_back" onclick="goStep(currentStep-1)" style="visibility:hidden"><span style="display:inline-flex;transform:scaleX(-1)"><?= icon('arrow-right', 17) ?></span>Voltar</button>
<button type="submit" class="btn btn-primary" id="btn_next">Continuar</button>
</div>
</form>
</main>
</div>

<p class="rodape">Ao criar a conta, você começa o teste grátis de 30 dias. Sem cartão de crédito.</p>

<script>
let currentStep = 1;
const data = {};
const TOTAL = 5;

// Formatação de CNPJ
document.getElementById('f_cnpj').addEventListener('input', e => {
    let v = e.target.value.replace(/\D/g,'');
    if (v.length > 14) v = v.slice(0,14);
    v = v.replace(/^(\d{2})(\d)/,'$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/,'$1.$2.$3').replace(/\.(\d{3})(\d)/,'.$1/$2').replace(/(\d{4})(\d)/,'$1-$2');
    e.target.value = v;
});

// Busca CNPJ ao perder foco
document.getElementById('f_cnpj').addEventListener('blur', async e => {
    const cnpj = e.target.value.replace(/\D/g,'');
    if (cnpj.length !== 14) return;
    try {
        const r = await fetch('api/cnpj/' + cnpj);
        const j = await r.json();
        if (j.ok && j.dados) {
            if (!document.getElementById('f_razao').value) document.getElementById('f_razao').value = j.dados.razao_social || '';
            if (!document.getElementById('f_fantasia').value) document.getElementById('f_fantasia').value = j.dados.nome_fantasia || '';
            if (!document.getElementById('f_cep').value) document.getElementById('f_cep').value = j.dados.cep || '';
            if (!document.getElementById('f_endereco').value) document.getElementById('f_endereco').value = j.dados.endereco || '';
            if (!document.getElementById('f_cidade').value && j.dados.cidade) document.getElementById('f_cidade').value = j.dados.cidade + ' / ' + (j.dados.uf || '');
        }
    } catch(e){}
});

// CEP
document.getElementById('f_cep').addEventListener('input', e => {
    let v = e.target.value.replace(/\D/g,'');
    if (v.length > 8) v = v.slice(0,8);
    e.target.value = v.replace(/^(\d{5})(\d)/,'$1-$2');
});

// Carga horária
function calcCarga() {
    const ent = document.getElementById('f_entrada').value;
    const said = document.getElementById('f_saida').value;
    const ai = document.getElementById('f_almoco_ini').value;
    const af = document.getElementById('f_almoco_fim').value;
    const dias = document.querySelectorAll('.checkbox-group input:checked').length;
    if (!ent || !said) return;
    const toMin = h => h.split(':').reduce((a,b,i)=>a+parseInt(b)*(i===0?60:1),0);
    let total = toMin(said) - toMin(ent);
    if (ai && af) total -= (toMin(af) - toMin(ai));
    const semana = (total * dias) / 60;
    document.getElementById('carga_calc').textContent = semana.toFixed(0) + 'h/semana';
    document.getElementById('carga_msg').textContent = semana <= 44 ? 'Dentro do limite da CLT (44h)' : 'Acima do limite da CLT (44h)';
}
['f_entrada','f_saida','f_almoco_ini','f_almoco_fim'].forEach(id=>document.getElementById(id).addEventListener('change',calcCarga));
document.querySelectorAll('.checkbox-group input').forEach(c=>c.addEventListener('change',calcCarga));

// Upload de funcionários
let funcs = [];
document.getElementById('f_funcs').addEventListener('change', e => {
    const file = e.target.files[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('arquivo', file);
    fetch('api/parse_funcionarios', {method:'POST', body:fd})
        .then(r=>r.json())
        .then(j=>{
            if (!j.ok) { alert('Erro: ' + j.erro); return; }
            funcs = j.funcionarios;
            document.getElementById('upload_zone').classList.add('has-file');
            document.getElementById('upload_zone').querySelector('.title').textContent = funcs.length + (funcs.length === 1 ? ' funcionário carregado' : ' funcionários carregados') + '. Toque para trocar a planilha.';
            renderPreview();
        }).catch(e=>alert('Erro ao processar arquivo: ' + e));
});

function renderPreview() {
    const div = document.getElementById('preview');
    if (!funcs.length) { div.style.display='none'; return; }
    let html = '<table><thead><tr><th>Nome</th><th>E-mail</th><th>CPF</th><th>Matrícula</th></tr></thead><tbody>';
    const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    funcs.slice(0,20).forEach(f => html += `<tr><td>${esc(f.nome)}</td><td>${esc(f.email)}</td><td>${esc(f.cpf)}</td><td>${esc(f.matricula)}</td></tr>`);
    if (funcs.length > 20) html += `<tr><td colspan=4 style='text-align:center;color:var(--muted)'>e mais ${funcs.length-20} funcionários</td></tr>`;
    html += '</tbody></table>';
    div.innerHTML = html;
    div.style.display = 'block';
}

// Download modelo CSV
document.getElementById('dl_modelo').addEventListener('click', e => {
    e.preventDefault();
    const csv = "nome,email,cpf,matricula\nMaria Silva,maria@empresa.com.br,12345678901,001\nJoão Souza,joao@empresa.com.br,23456789012,002\n";
    const blob = new Blob([csv], {type:'text/csv;charset=utf-8'});
    const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'modelo_funcionarios.csv'; a.click();
});

function goStep(n) {
    if (n < 1 || n > TOTAL) return;
    document.querySelectorAll('.step').forEach(s=>s.style.display='none');
    document.getElementById('step-'+n).style.display='block';
    for (let i=1; i<=TOTAL; i++) {
        const dot = document.getElementById('snav-'+i);
        dot.classList.remove('active','done');
        if (i < n) dot.classList.add('done');
        else if (i === n) dot.classList.add('active');
    }
    currentStep = n;
    document.getElementById('btn_back').style.visibility = n > 1 && n < TOTAL ? 'visible' : 'hidden';
    document.getElementById('btn_next').textContent = n === 4 ? 'Criar conta' : (n === TOTAL ? '' : 'Continuar');
    const primeiro = document.querySelector('#step-'+n+' input:not([type=hidden]):not([type=checkbox]):not([type=file])');
    if (primeiro && n < TOTAL && window.innerWidth > 600) primeiro.focus({preventScroll:true});
    window.scrollTo({top:0, behavior:'smooth'});
    if (n === TOTAL) document.getElementById('btns_nav').style.display = 'none';
    else document.getElementById('btns_nav').style.display = 'flex';
}

// Erro ao lado do campo (em vez de alert)
function erroCampo(id, msg) {
    const el = document.getElementById(id);
    const f = el.closest('.field');
    f.classList.add('has-error');
    f.querySelector('.err').textContent = msg;
    el.setAttribute('aria-invalid', 'true');
    el.focus();
    return false;
}
document.addEventListener('input', e => {
    const f = e.target.closest && e.target.closest('.field.has-error');
    if (f) { f.classList.remove('has-error'); e.target.removeAttribute('aria-invalid'); }
});
document.addEventListener('change', e => {
    const f = e.target.closest && e.target.closest('.field.has-error');
    if (f) f.classList.remove('has-error');
});

function validStep(n) {
    if (n === 1) {
        const nome=document.getElementById('f_nome').value.trim();
        const email=document.getElementById('f_email').value.trim();
        const senha=document.getElementById('f_senha').value;
        if (!nome || nome.length < 3) return erroCampo('f_nome', 'Informe seu nome completo.');
        if (!email || !email.includes('@')) return erroCampo('f_email', 'Confira o e-mail: ele precisa ter o formato nome@empresa.com.br.');
        if (senha.length < 8) return erroCampo('f_senha', 'A senha precisa ter pelo menos 8 caracteres.');
        data.gestor = {nome, email, celular: document.getElementById('f_celular').value, senha};
    }
    if (n === 2) {
        const cnpj = document.getElementById('f_cnpj').value.replace(/\D/g,'');
        const razao = document.getElementById('f_razao').value.trim();
        if (cnpj.length !== 14) return erroCampo('f_cnpj', 'O CNPJ tem 14 dígitos. Confira o número.');
        if (!razao) return erroCampo('f_razao', 'Informe a razão social (ela aparece no comprovante de ponto).');
        data.empresa = {
            cnpj, razao_social: razao,
            nome_fantasia: document.getElementById('f_fantasia').value,
            telefone: document.getElementById('f_tel').value,
            setor: document.getElementById('f_setor').value,
            cep: document.getElementById('f_cep').value.replace(/\D/g,''),
            cidade_uf: document.getElementById('f_cidade').value,
            endereco: document.getElementById('f_endereco').value,
        };
    }
    if (n === 3) {
        const dias = Array.from(document.querySelectorAll('.checkbox-group input:checked')).reduce((a,c)=>a+parseInt(c.value),0);
        if (!dias) { const f = document.getElementById('dias_field'); f.classList.add('has-error'); f.querySelector('.err').textContent = 'Marque pelo menos um dia de trabalho.'; return false; }
        data.jornada = {
            entrada: document.getElementById('f_entrada').value,
            almoco_ini: document.getElementById('f_almoco_ini').value,
            almoco_fim: document.getElementById('f_almoco_fim').value,
            saida: document.getElementById('f_saida').value,
            tolerancia: parseInt(document.getElementById('f_tolerancia').value),
            dias_semana: dias,
        };
    }
    if (n === 4) {
        if (!funcs.length) {
            if (!confirm('Criar a conta sem funcionários? Você pode cadastrar a equipe depois, pelo painel.')) return false;
        }
        data.funcionarios = funcs;
        data.enviar_email = document.getElementById('f_enviar_email').checked;
    }
    return true;
}

async function goNext() {
    if (!validStep(currentStep)) return;
    if (currentStep < 4) { goStep(currentStep+1); return; }
    // Etapa 4 → enviar tudo
    const btn = document.getElementById('btn_next');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner show"></span> Criando sua conta…';
    try {
        const r = await fetch('api/signup', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(data)});
        const j = await r.json();
        if (!j.ok) { alert('Erro: ' + (j.erro || 'tente novamente')); btn.disabled=false; btn.textContent='Criar conta'; return; }
        document.getElementById('creds_email').innerHTML = '<strong>Login:</strong> ' + String(j.gestor.email).replace(/[&<>"']/g, '');
        document.getElementById('creds_senha').innerHTML = '<strong>Senha:</strong> a que você criou na primeira etapa';
        document.getElementById('box_emails').hidden = !(data.enviar_email && j.funcionarios_criados > 0);
        document.getElementById('success_msg').textContent = j.mensagem || 'Sua conta foi criada. Verifique o e-mail.';
        goStep(5);
    } catch(e) {
        alert('Erro de conexão: ' + e.message);
        btn.disabled = false; btn.textContent = 'Criar conta';
    }
}

calcCarga();
</script>

</body>
</html>
