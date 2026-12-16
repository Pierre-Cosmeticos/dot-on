<?php
/**
 * DOT-ON · Comunicado de novidades para usuários existentes.
 *
 * Mostra UMA vez por navegador (localStorage) um <dialog> explicando as mudanças
 * de design e usabilidade. Para um novo comunicado, troque NOVIDADES_VERSAO e os
 * itens; quem já viu a versão anterior volta a ver a nova.
 *
 *   require_once __DIR__ . '/novidades.php';
 *   novidades_render('gestor', 'novidades.php');   // painel
 *   novidades_render('funcionario');                // portal /me
 */
require_once __DIR__ . '/icons.php';

const NOVIDADES_VERSAO = '2026-12-design-v3';

function novidades_itens(string $publico): array {
    if ($publico === 'funcionario') {
        return [
            ['clock',      'Bater ponto ficou mais rápido', 'O botão da próxima batida agora fica fixo e grande, no celular e no computador. Um toque e pronto.'],
            ['home',       'Presencial ou home office', 'Cada batida mostra de onde veio: pelo navegador (com a sua localização) ou pelo agente Windows do computador do trabalho.'],
            ['espelho',    'Seu dia em uma lista clara', 'Entradas, intervalos e saídas aparecem em ordem, com o total trabalhado e o saldo do mês.'],
            ['shield',     'Comprovante de cada batida', 'Cada batida tem um comprovante que qualquer pessoa pode conferir pelo link.'],
            ['moon',       'Modo escuro e letras mais legíveis', 'Nova tipografia e um tema escuro para quem trabalha à noite.'],
        ];
    }
    return [
        ['layout',      'Menu organizado por tarefa', 'As páginas agora estão agrupadas em Ponto, Relatórios, Equipe e Conta. Tudo continua no mesmo lugar, só ficou mais fácil de achar.'],
        ['dashboard',   'Visão geral com o que importa hoje', 'Quem já bateu ponto, o que está esperando a sua aprovação e as batidas dos últimos 14 dias, logo na abertura.'],
        ['batidas',     'Tabelas mais fáceis de conferir', 'Horários alinhados e cada tipo de batida com a sua cor. Fica fácil conferir de relance.'],
        ['smartphone',  'Painel que funciona no celular', 'Aprove horas extras e justificativas pelo telefone, com tabelas que rolam sem quebrar.'],
        ['moon',        'Novo visual e modo escuro revisado', 'Nova tipografia, mais contraste e um tema escuro revisado.'],
    ];
}

/** Renderiza o dialog. $link_tudo: página com a lista completa (opcional). */
function novidades_render(string $publico, ?string $link_tudo = null): void {
    $itens = novidades_itens($publico);
    $v = NOVIDADES_VERSAO;
    ?>
<dialog class="whatsnew" id="whatsnew" aria-labelledby="wn-title">
    <div class="wn-head">
        <span class="stamp"><?= icon('sparkles', 13) ?> Novidade</span>
        <h2 id="wn-title">O DOT-ON está de cara nova</h2>
        <p>Redesenhamos o sistema para deixar o seu dia a dia mais rápido. Nada mudou nas suas batidas, nos seus dados nem nas regras: só a forma de ver e usar.</p>
    </div>
    <ul>
        <?php foreach ($itens as [$ic, $tit, $txt]): ?>
        <li><span class="wn-ic"><?= icon($ic, 17) ?></span><div><strong><?= htmlspecialchars($tit) ?></strong><span><?= htmlspecialchars($txt) ?></span></div></li>
        <?php endforeach; ?>
    </ul>
    <div class="wn-foot">
        <?php if ($link_tudo): ?><a href="<?= htmlspecialchars($link_tudo) ?>">Ver todas as mudanças</a><?php else: ?><span></span><?php endif; ?>
        <button type="button" class="btn btn-primary" data-wn-close autofocus>Entendi, vamos lá</button>
    </div>
</dialog>
<script>
(function(){
    var KEY='dot-novidades', V=<?= json_encode($v) ?>, d=document.getElementById('whatsnew');
    if(!d||typeof d.showModal!=='function') return;
    var visto; try{visto=localStorage.getItem(KEY);}catch(e){}
    function fechar(){ try{localStorage.setItem(KEY,V);}catch(e){} d.close(); }
    d.querySelector('[data-wn-close]').addEventListener('click',fechar);
    d.addEventListener('cancel',function(){ try{localStorage.setItem(KEY,V);}catch(e){} });
    d.addEventListener('click',function(e){ if(e.target===d) fechar(); });
    window.dotAbrirNovidades=function(){ d.showModal(); };
    if(visto!==V) setTimeout(function(){ d.showModal(); },400);
})();
</script>
<?php
}
