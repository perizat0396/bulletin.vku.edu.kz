/* OJS toggles the mobile menu by class; expose the same state to assistive tech. */
(function () {
    function init() {
        const button = document.querySelector('.pkp_site_nav_toggle');
        const nav = document.getElementById('vestnikSiteNav');
        if (!button || !nav) return;

        const sync = () => button.setAttribute(
            'aria-expanded',
            nav.classList.contains('pkp_site_nav_menu--isOpen') ? 'true' : 'false'
        );
        sync();
        new MutationObserver(sync).observe(nav, { attributes: true, attributeFilter: ['class'] });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
