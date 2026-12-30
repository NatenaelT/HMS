/* Betanor Hospitality — progressive enhancement.
   No framework; the app works without JS, this just improves it. */
(function () {
    'use strict';

    /* Collapsible sidebar (responsive management console) */
    function setupSidebar() {
        var toggle = document.querySelector('[data-menu-toggle]');
        var sidebar = document.querySelector('[data-sidebar]');
        var scrim = document.querySelector('[data-scrim]');
        if (!toggle || !sidebar) return;

        function open() { sidebar.classList.add('is-open'); if (scrim) scrim.classList.add('is-open'); toggle.setAttribute('aria-expanded', 'true'); }
        function close() { sidebar.classList.remove('is-open'); if (scrim) scrim.classList.remove('is-open'); toggle.setAttribute('aria-expanded', 'false'); }

        toggle.addEventListener('click', function () {
            sidebar.classList.contains('is-open') ? close() : open();
        });
        if (scrim) scrim.addEventListener('click', close);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    }

    /* Confirmation on destructive actions (forms/links marked data-confirm) */
    function setupConfirm() {
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (form.matches('[data-confirm]') && !window.confirm(form.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
        document.addEventListener('click', function (e) {
            var el = e.target.closest('[data-confirm]');
            if (el && el.tagName === 'A' && !window.confirm(el.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    }

    /* Toasts from a server flash (session status), auto-dismiss */
    function setupToasts() {
        document.querySelectorAll('.toast[data-auto]').forEach(function (t) {
            setTimeout(function () { t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 250); }, 4000);
        });
    }

    /* Live colour preview on the branding admin form */
    function setupBrandingPreview() {
        var root = document.documentElement;
        var primary = document.querySelector('[data-brand-primary]');
        var accent = document.querySelector('[data-brand-accent]');
        if (primary) primary.addEventListener('input', function () { if (/^#[0-9a-fA-F]{6}$/.test(primary.value)) root.style.setProperty('--brand-primary', primary.value); });
        if (accent) accent.addEventListener('input', function () { if (/^#[0-9a-fA-F]{6}$/.test(accent.value)) root.style.setProperty('--brand-accent', accent.value); });

        document.querySelectorAll('[data-preset]').forEach(function (el) {
            el.addEventListener('change', function () {
                var p = el.getAttribute('data-preset-primary');
                var a = el.getAttribute('data-preset-accent');
                if (p) { root.style.setProperty('--brand-primary', p); if (primary) primary.value = p; }
                if (a) { root.style.setProperty('--brand-accent', a); if (accent) accent.value = a; }
            });
        });
    }

    /* Opt-in help: reveal the page's help panel only when the user taps Help.
       The panel ships hidden; if a page has none, the toggle removes itself. */
    function setupHelpToggle() {
        var toggle = document.querySelector('[data-help-toggle]');
        if (!toggle) return;
        var panel = document.querySelector('[data-help]');
        if (!panel) { toggle.remove(); return; }
        toggle.hidden = false;
        toggle.addEventListener('click', function () {
            var show = panel.hasAttribute('hidden');
            if (show) {
                panel.removeAttribute('hidden');
                panel.setAttribute('open', '');
                panel.classList.add('help--revealed');
                toggle.setAttribute('aria-pressed', 'true');
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            } else {
                panel.setAttribute('hidden', '');
                panel.removeAttribute('open');
                toggle.setAttribute('aria-pressed', 'false');
            }
        });
    }

    /* Topbar account menu (logout lives here, reachable on every screen size). */
    function setupAccountMenu() {
        var wrap = document.querySelector('[data-account]');
        if (!wrap) return;
        var btn = wrap.querySelector('[data-account-toggle]');
        function close() { wrap.removeAttribute('data-open'); btn.setAttribute('aria-expanded', 'false'); }
        function open() { wrap.setAttribute('data-open', ''); btn.setAttribute('aria-expanded', 'true'); }
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            wrap.hasAttribute('data-open') ? close() : open();
        });
        document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) close(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    }

    document.addEventListener('DOMContentLoaded', function () {
        setupSidebar();
        setupConfirm();
        setupToasts();
        setupBrandingPreview();
        setupHelpToggle();
        setupAccountMenu();
    });
})();
