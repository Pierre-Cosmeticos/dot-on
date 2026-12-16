/* DOT-ON · landing: menu do celular e borda do cabeçalho ao rolar. Sem dependências. */
(function () {
    'use strict';

    var header = document.querySelector('.site-header');
    var btn = document.querySelector('.menu-btn');
    var menu = document.getElementById('menu-mobile');
    var label = btn ? btn.querySelector('.sr-only') : null;

    function setMenu(open) {
        if (!btn || !menu) return;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (label) label.textContent = open ? 'Fechar menu' : 'Abrir menu';
        menu.hidden = !open;
        document.body.classList.toggle('menu-open', open);
    }

    if (btn && menu) {
        btn.addEventListener('click', function () {
            setMenu(btn.getAttribute('aria-expanded') !== 'true');
        });
        menu.addEventListener('click', function (e) {
            if (e.target.closest('a')) setMenu(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && btn.getAttribute('aria-expanded') === 'true') {
                setMenu(false);
                btn.focus();
            }
        });
        window.matchMedia('(min-width: 1061px)').addEventListener('change', function (mq) {
            if (mq.matches) setMenu(false);
        });
    }

    if (header) {
        var onScroll = function () {
            header.classList.toggle('is-scrolled', window.scrollY > 8);
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }
})();
