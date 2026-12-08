/* Панель доступности и меню языков. Настройки хранятся в localStorage и
   применяются классами на <html>; ранний вызов apply() до отрисовки. */
(function () {
    var KEY = 'vestnik-a11y';
    var root = document.documentElement;
    var state = { font: '0', contrast: '', toggles: [] };
    try { state = Object.assign(state, JSON.parse(localStorage.getItem(KEY) || '{}')); } catch (e) {}

    function apply() {
        root.className = root.className.replace(/\ba11y-\S+/g, '').trim();
        if (state.font !== '0') root.classList.add('a11y-font-' + state.font);
        if (state.contrast) root.classList.add('a11y-contrast-' + state.contrast);
        state.toggles.forEach(function (t) { root.classList.add('a11y-' + t); });
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
        document.querySelectorAll('[data-a11y]').forEach(function (b) {
            var kind = b.dataset.a11y, v = b.dataset.value, on = null;
            if (kind === 'font') on = state.font === v;
            else if (kind === 'contrast') on = state.contrast === v;
            else if (kind === 'toggle') on = state.toggles.indexOf(v) !== -1;
            if (on !== null) b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }
    apply();

    function dropdown(box, toggleSel, panelSel) {
        var toggle = box.querySelector(toggleSel), panel = box.querySelector(panelSel);
        if (!toggle || !panel) return;
        function set(open) {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        toggle.addEventListener('click', function () { set(panel.hidden); });
        document.addEventListener('click', function (e) { if (!box.contains(e.target)) set(false); });
        box.addEventListener('keydown', function (e) { if (e.key === 'Escape') { set(false); toggle.focus(); } });
    }

    function init() {
        apply();
        document.addEventListener('click', function (e) {
            var opener = e.target.closest('[data-vestnik-open]');
            if (opener) {
                var d = document.getElementById(opener.dataset.vestnikOpen);
                if (d && d.showModal) d.showModal();
                return;
            }
            // Клик по затемнению закрывает окно.
            if (e.target.tagName === 'DIALOG' && e.target.classList.contains('vestnik_passport_dialog')) e.target.close();
        });
        var lang = document.querySelector('[data-vestnik-lang]');
        if (lang) dropdown(lang, '.vestnik_lang__toggle', '.vestnik_lang__list');
        var box = document.querySelector('[data-vestnik-a11y]');
        if (!box) return;
        dropdown(box, '.vestnik_a11y__toggle', '.vestnik_a11y__panel');
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-a11y]');
            if (!b) return;
            var kind = b.dataset.a11y, v = b.dataset.value;
            if (kind === 'font') state.font = v;
            else if (kind === 'contrast') state.contrast = v;
            else if (kind === 'toggle') {
                var i = state.toggles.indexOf(v);
                if (i === -1) state.toggles.push(v); else state.toggles.splice(i, 1);
            } else if (kind === 'reset') state = { font: '0', contrast: '', toggles: [] };
            else if (kind === 'speak') {
                var text = String(window.getSelection() || '').trim() || (document.querySelector('main, .pkp_structure_main') || document.body).innerText.slice(0, 3000);
                if ('speechSynthesis' in window) {
                    speechSynthesis.cancel();
                    var u = new SpeechSynthesisUtterance(text);
                    u.lang = document.documentElement.lang || 'ru';
                    speechSynthesis.speak(u);
                }
                return;
            }
            apply();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
