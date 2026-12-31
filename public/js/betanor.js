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

    /* Responsive data tables (RSP-02).
       Every data table is wrapped so it scrolls inside its card rather than
       pushing the whole page sideways. Simple tables (no spans, <= 6 columns)
       are additionally tagged .table--cards and given per-cell data-labels so
       CSS can render them as record cards on phones with all data + actions
       intact. Complex/wide tables keep controlled horizontal scrolling. */
    function setupResponsiveTables() {
        document.querySelectorAll('table').forEach(function (table) {
            if (table.closest('.modal')) { /* still enhance */ }
            // 1) Ensure a horizontal scroll container exists.
            var parent = table.parentElement;
            if (!parent || !parent.classList.contains('table-wrap')) {
                var wrap = document.createElement('div');
                wrap.className = 'table-wrap';
                parent.insertBefore(wrap, table);
                wrap.appendChild(table);
            }
            // 2) Normalise the header: if the table has no <thead> but its first
            //    row is all <th>, move it into a real <thead> so card mode can
            //    hide it (otherwise the header renders as a stray card).
            if (!table.tHead && table.rows.length) {
                var r0 = table.rows[0];
                var allTh = r0.cells.length > 0 && Array.prototype.every.call(r0.cells, function (c) {
                    return c.tagName === 'TH';
                });
                if (allTh) {
                    var thead = table.createTHead();
                    thead.appendChild(r0);
                }
            }
            // Collect header labels for this table.
            var headRow = table.tHead ? table.tHead.rows[0] : null;
            if (!headRow) return;
            var headers = Array.prototype.map.call(headRow.cells, function (c) {
                return (c.textContent || '').trim();
            });
            // 3) Label body cells so card mode can show the column name.
            var bodies = table.tBodies.length ? table.tBodies : [table];
            Array.prototype.forEach.call(bodies, function (tb) {
                Array.prototype.forEach.call(tb.rows, function (row) {
                    if (row === headRow) return;
                    Array.prototype.forEach.call(row.cells, function (cell, i) {
                        if (headers[i] && !cell.hasAttribute('data-label')) {
                            cell.setAttribute('data-label', headers[i]);
                        }
                    });
                });
            });
            // 4) Opt simple tables into mobile card layout.
            var hasSpans = table.querySelector('[colspan],[rowspan]');
            var optOut = table.classList.contains('table--scroll');
            if (!hasSpans && !optOut && headers.length && headers.length <= 6) {
                table.classList.add('table--cards');
            }
        });
    }

    /* Responsive modal / drawer / bottom-sheet (RSP-03).
       Markup: a trigger with [data-modal-open="<id>"] and a <div class="modal"
       id="<id>"> ... </div>. Close via [data-modal-close], the scrim, or Esc.
       Variants: add class modal--drawer or modal--sheet to the .modal. */
    function setupModals() {
        var openModal = null, lastFocus = null;

        function open(modal) {
            if (!modal) return;
            lastFocus = document.activeElement;
            modal.classList.add('is-open');
            document.body.classList.add('has-modal');
            openModal = modal;
            var focusable = modal.querySelector('input,select,textarea,button,[href],[tabindex]:not([tabindex="-1"])');
            if (focusable) { try { focusable.focus(); } catch (e) {} }
        }
        function close() {
            if (!openModal) return;
            openModal.classList.remove('is-open');
            document.body.classList.remove('has-modal');
            if (lastFocus) { try { lastFocus.focus(); } catch (e) {} }
            openModal = null;
        }

        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-modal-open]');
            if (trigger) {
                e.preventDefault();
                open(document.getElementById(trigger.getAttribute('data-modal-open')));
                return;
            }
            if (e.target.closest('[data-modal-close]') || e.target.classList.contains('modal__scrim')) {
                e.preventDefault();
                close();
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && openModal) close();
            // Simple focus trap.
            if (e.key === 'Tab' && openModal) {
                var f = openModal.querySelectorAll('input,select,textarea,button,[href],[tabindex]:not([tabindex="-1"])');
                if (!f.length) return;
                var first = f[0], last = f[f.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        });
    }

    /* Collapsible desktop sidebar rail (DS-07). Persists the user's preference
       and sets native tooltips on nav links so they stay identifiable when the
       sidebar is collapsed to an icon rail. */
    function setupRailToggle() {
        var toggle = document.querySelector('[data-rail-toggle]');
        var shell = document.querySelector('.shell');
        if (!toggle || !shell) return;

        // Give each nav link a tooltip from its own text (for collapsed mode).
        shell.querySelectorAll('.sidebar__nav .navlink').forEach(function (a) {
            if (!a.getAttribute('title')) a.setAttribute('title', (a.textContent || '').trim());
        });

        function apply(collapsed) {
            shell.classList.toggle('is-collapsed', collapsed);
            toggle.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
            toggle.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            toggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        }
        var saved = false;
        try { saved = localStorage.getItem('betanor:rail') === '1'; } catch (e) {}
        apply(saved);

        toggle.addEventListener('click', function () {
            var next = !shell.classList.contains('is-collapsed');
            apply(next);
            try { localStorage.setItem('betanor:rail', next ? '1' : '0'); } catch (e) {}
        });
    }

    /* Keep the sidebar menu where the user left it. Each console page is a full
       reload, which would otherwise reset the nav's scroll to the top, forcing
       the user to scroll down again after every click. We remember the nav's
       scroll offset (per session) and restore it immediately on load, and make
       sure the active item is in view. The sidebar itself is sticky in CSS, so
       this only governs the scrollable link list inside it. */
    function setupSidebarScrollMemory() {
        var nav = document.querySelector('.sidebar__nav');
        if (!nav) return;
        var KEY = 'betanor:navScroll';

        function save() {
            try { sessionStorage.setItem(KEY, String(nav.scrollTop)); } catch (e) {}
        }

        // Restore the remembered position; fall back to revealing the active link.
        var restored = false;
        try {
            var saved = sessionStorage.getItem(KEY);
            if (saved !== null) { nav.scrollTop = parseInt(saved, 10) || 0; restored = true; }
        } catch (e) {}

        var active = nav.querySelector('.navlink.is-active');
        if (active) {
            var top = active.offsetTop;
            var bottom = top + active.offsetHeight;
            if (!restored || top < nav.scrollTop || bottom > nav.scrollTop + nav.clientHeight) {
                // Center the active item without yanking the whole window.
                nav.scrollTop = Math.max(0, top - (nav.clientHeight / 2) + (active.offsetHeight / 2));
            }
        }

        // Persist on scroll (rAF-throttled), on navigation, and on tab hide.
        var ticking = false;
        nav.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(function () { save(); ticking = false; });
        }, { passive: true });
        nav.addEventListener('click', function (e) { if (e.target.closest('.navlink')) save(); });
        window.addEventListener('pagehide', save);
        window.addEventListener('beforeunload', save);
    }

    document.addEventListener('DOMContentLoaded', function () {
        setupSidebar();
        setupConfirm();
        setupToasts();
        setupBrandingPreview();
        setupHelpToggle();
        setupAccountMenu();
        setupResponsiveTables();
        setupModals();
        setupRailToggle();
        setupSidebarScrollMemory();
    });
})();
