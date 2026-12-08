/* Шапка: шторка меню на телефоне и тень при прокрутке. */
(function () {
    var root = document.documentElement;
    function init() {
        var burger = document.querySelector('.vh__burger');
        var nav = document.getElementById('vestnikSiteNav');
        var bar = document.querySelector('.vh');
        if (bar) {
            var tick = false;
            var update = function () {
                bar.classList.toggle('is-stuck', window.scrollY > 8);
                tick = false;
            };
            update();
            window.addEventListener('scroll', function () {
                if (!tick) { tick = true; requestAnimationFrame(update); }
            }, { passive: true });
        }
        if (!burger || !nav) return;
        function set(open) {
            root.classList.toggle('vh-open', open);
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        burger.addEventListener('click', function () { set(!root.classList.contains('vh-open')); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && root.classList.contains('vh-open')) { set(false); burger.focus(); }
        });
        // Переход по ссылке без подменю закрывает шторку.
        nav.addEventListener('click', function (e) {
            var a = e.target.closest('a');
            if (a && a.getAttribute('href') && a.getAttribute('href').charAt(0) !== '#' && !a.parentElement.querySelector(':scope > ul')) set(false);
        });
        window.matchMedia('(min-width: 992px)').addEventListener('change', function (m) { if (m.matches) set(false); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
