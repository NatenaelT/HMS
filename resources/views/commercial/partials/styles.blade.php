{{-- Mobile-first styling for the public commercial site (spec §36). Scoped to
     .cm* classes so it never affects the console or tenant sites. --}}
<style>
    .cmnav{position:sticky;top:0;z-index:20;background:var(--brand-primary,#0f172a);color:#fff}
    .cmnav__in{max-width:1080px;margin:0 auto;display:flex;align-items:center;gap:14px;padding:12px 18px;flex-wrap:wrap}
    .cmnav__brand{color:#fff;font-weight:700;text-decoration:none;font-size:1.02rem}
    .cmnav__toggle{margin-left:auto;background:transparent;border:0;color:#fff;font-size:1.3rem;cursor:pointer;display:none}
    .cmnav__links{display:flex;align-items:center;gap:16px;margin-left:auto;flex-wrap:wrap}
    .cmnav__links a{color:rgba(255,255,255,.88);text-decoration:none;font-size:.94rem}
    .cmnav__links a.btn{color:inherit}
    .cmnav__lang a{padding:2px 6px;border-radius:6px;opacity:.7}
    .cmnav__lang a.is-on{background:rgba(255,255,255,.18);opacity:1}
    .cm-wrap{max-width:1080px;margin:0 auto;padding:28px 18px 60px}
    .cm-hero{text-align:center;padding:26px 0 14px}
    .cm-hero h1{font-size:clamp(1.7rem,4vw,2.6rem);margin:.2em 0}
    .cm-lede{max-width:620px;margin:0 auto}
    .cm-grid{display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));margin-top:22px}
    .cm-grid--sm{grid-template-columns:repeat(auto-fit,minmax(200px,1fr))}
    .cm-card{border:1px solid var(--line);border-radius:16px;padding:22px;background:var(--surface);display:flex;flex-direction:column;gap:12px}
    .cm-card__name{margin:0;font-size:1.25rem}
    .cm-card__desc{margin:0}
    .cm-prices{display:flex;flex-direction:column;gap:4px}
    .cm-price__amt{font-size:1.4rem;font-weight:700}
    .cm-price__cycle{margin-left:6px;color:var(--muted);font-size:.85rem}
    .cm-facts{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:5px;color:var(--ink-soft);font-size:.9rem}
    .cm-facts li::before{content:"✓ ";color:var(--ok-fg);font-weight:700}
    .cm-mods__h{font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);margin-bottom:6px}
    .cm-chips{display:flex;flex-wrap:wrap;gap:6px}
    .pill--ghost{background:transparent;border:1px dashed rgba(0,0,0,.25)}
    .cm-card .btn-block{margin-top:auto}
    .cm-compare,.cm-addons,.cm-cta{margin-top:40px}
    .cm-cta{text-align:center;background:var(--bg);border-radius:16px;padding:28px}
    .cm-table-scroll{overflow-x:auto}
    .cm-table{width:100%;border-collapse:collapse;min-width:520px}
    .cm-table th,.cm-table td{border-bottom:1px solid rgba(0,0,0,.08);padding:10px 12px;text-align:center}
    .cm-table th[scope=row]{text-align:left}
    .cm-yes{color:var(--ok-fg);font-weight:700}
    .cm-no{color:var(--muted)}
    .cm-addon{border:1px solid var(--line);border-radius:12px;padding:16px;background:var(--surface)}
    .cm-addon__price{font-weight:700;margin-top:8px}
    .cm-sections{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));margin-top:22px}
    .cm-feature{border:1px solid var(--line);border-radius:14px;padding:18px;background:var(--surface)}
    .cm-prose{max-width:720px;margin:0 auto;line-height:1.7}
    .cmnav__cta{color:var(--brand-primary) !important}
    .cmfoot{background:var(--brand-primary,#0f172a);color:rgba(255,255,255,.82);margin-top:56px}
    .cmfoot__in{max-width:1080px;margin:0 auto;display:grid;gap:26px;grid-template-columns:1.4fr repeat(3,1fr);padding:40px 18px}
    .cmfoot__brand strong{color:#fff;font-size:1.05rem}
    .cmfoot__brand p{margin:.5em 0 0;font-size:.9rem;max-width:260px}
    .cmfoot__col h4{color:#fff;font-size:.82rem;text-transform:uppercase;letter-spacing:.05em;margin:0 0 10px}
    .cmfoot__col a{display:block;color:rgba(255,255,255,.78);text-decoration:none;font-size:.9rem;margin-bottom:7px}
    .cmfoot__col a:hover{color:#fff}
    .cmfoot__note{border-top:1px solid rgba(255,255,255,.12);text-align:center;padding:16px;font-size:.82rem;color:rgba(255,255,255,.6)}
    @media (max-width:720px){.cmfoot__in{grid-template-columns:1fr 1fr}}
    @media (max-width:720px){
        .cmnav__toggle{display:block}
        .cmnav__links{display:none;flex-direction:column;align-items:flex-start;width:100%;margin-top:10px}
        .cmnav__links.is-open{display:flex}
    }
</style>
<script>
    document.querySelectorAll('[data-cmnav-toggle]').forEach(function(btn){
        btn.addEventListener('click',function(){
            var l=document.querySelector('[data-cmnav-links]');
            if(!l)return;var open=l.classList.toggle('is-open');
            btn.setAttribute('aria-expanded',open?'true':'false');
        });
    });
</script>
