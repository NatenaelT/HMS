@extends('layouts.app')
@section('layout', 'plain')
@section('title', 'Design system')

@section('content')
<div class="stack" style="max-width:var(--maxw);margin:0 auto">
    <div class="page-head">
        <div>
            <div class="eyebrow">Betanor design system</div>
            <h1>Component reference</h1>
            <p class="muted">Living showcase of the shared tokens and components (DS). Dev-only. See <code>docs/design-system.md</code>.</p>
        </div>
    </div>

    <div class="card">
        <h2>Colour tokens</h2>
        <div class="ds-grid" style="margin-top:12px">
            @foreach ([
                'Primary navy' => 'var(--brand-primary)', 'Brand gold' => 'var(--brand-accent)',
                'App background' => 'var(--bg)', 'Surface' => 'var(--surface)',
                'Primary text' => 'var(--ink)', 'Secondary text' => 'var(--muted)',
                'Border' => 'var(--line)', 'Success' => 'var(--ok-fg)',
                'Warning' => 'var(--warn-fg)', 'Error' => 'var(--err-fg)', 'Information' => 'var(--info-fg)',
            ] as $name => $var)
                <div class="ds-swatch">
                    <span class="ds-swatch__chip" style="background:{{ $var }}"></span>
                    <div><div style="font-weight:600;font-size:13px">{{ $name }}</div>
                    <div class="muted mono" style="font-size:12px">{{ $var }}</div></div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <h2>Typography</h2>
        <div style="font-size:var(--fs-marketing);font-weight:700;letter-spacing:-.02em;line-height:1.05">Marketing heading</div>
        <h1 style="margin-top:12px">Page title</h1>
        <h2>Section heading</h2>
        <h3>Card heading</h3>
        <p>Body text — the quick brown fox jumps over the lazy dog. ኣዲስ ግራንድ ሆቴል።</p>
        <p class="muted">Supporting text with tabular numerals: <span class="num">1,234,567.89</span> · 2026-12-31</p>
    </div>

    <div class="card">
        <h2>Buttons</h2>
        <div class="btn-row" style="margin-top:10px">
            <button class="btn">Primary</button>
            <button class="btn-ghost">Secondary</button>
            <button class="btn-outline">Outline</button>
            <button class="btn-text">Text</button>
            <button class="btn-danger">Destructive</button>
            <button class="btn btn-icon" aria-label="Icon"><x-icon name="settings" size="16"/></button>
            <button class="btn" aria-busy="true">Loading</button>
            <button class="btn" disabled>Disabled</button>
        </div>
    </div>

    <div class="card">
        <h2>Status indicators</h2>
        <p class="muted">Icon/dot + label — never colour alone (a11y).</p>
        <div class="btn-row">
            <span class="status-chip status-chip--ok">Active</span>
            <span class="status-chip status-chip--muted">Inactive</span>
            <span class="status-chip status-chip--warn">Pending</span>
            <span class="status-chip status-chip--ok">Approved</span>
            <span class="status-chip status-chip--err">Rejected</span>
            <span class="status-chip status-chip--ok">Paid</span>
            <span class="status-chip status-chip--err">Unpaid</span>
            <span class="status-chip status-chip--info">Processing</span>
            <span class="status-chip status-chip--ok">Completed</span>
            <span class="status-chip status-chip--muted">Cancelled</span>
            <span class="status-chip status-chip--warn">Synchronizing</span>
            <span class="status-chip status-chip--err">Failed</span>
        </div>
    </div>

    <div class="card">
        <h2>Form controls</h2>
        <div class="form-row">
            <div class="field"><label for="ds-t">Text</label><input id="ds-t" type="text" placeholder="e.g. Addis Grand"></div>
            <div class="field"><label for="ds-s">Select</label><select id="ds-s"><option>Standard</option><option>Deluxe</option></select></div>
        </div>
        <div class="field"><label for="ds-a">Textarea</label><textarea id="ds-a" rows="2"></textarea></div>
        <label class="checkbox"><input type="checkbox"> Checkbox option</label>
    </div>

    <div class="card">
        <h2>Data table → mobile cards</h2>
        <table>
            <thead><tr><th>Room</th><th>Guest</th><th>Status</th><th class="num">Folio</th></tr></thead>
            <tbody>
                <tr><td>101</td><td>Hanna B.</td><td><span class="status-chip status-chip--ok">In house</span></td><td class="num">4,500.00</td></tr>
                <tr><td>102</td><td>Samuel T.</td><td><span class="status-chip status-chip--warn">Due out</span></td><td class="num">12,300.00</td></tr>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Dialog / drawer / sheet</h2>
        <div class="btn-row">
            <button class="btn" data-modal-open="ds-modal">Open dialog</button>
            <button class="btn-ghost" data-modal-open="ds-drawer">Open drawer</button>
            <button class="btn-ghost" data-modal-open="ds-sheet">Open bottom sheet</button>
        </div>
    </div>

    <div class="card">
        <h2>Tabs &amp; breadcrumb</h2>
        <nav class="breadcrumb" aria-label="Breadcrumb"><a href="#">Home</a><span class="breadcrumb__sep">/</span><a href="#">Rooms</a><span class="breadcrumb__sep">/</span><span>101</span></nav>
        <div class="tabs" style="margin-top:12px">
            <button class="tabs__tab is-active">Overview</button>
            <button class="tabs__tab">Activity</button>
            <button class="tabs__tab">Billing</button>
        </div>
    </div>
</div>

<div class="modal" id="ds-modal">
    <div class="modal__scrim"></div>
    <div class="modal__panel">
        <div class="modal__head"><h2>Dialog title</h2><button class="modal__close" data-modal-close aria-label="Close">×</button></div>
        <div class="modal__body"><p>Focused task content. Body scrolls; header and footer stay fixed.</p></div>
        <div class="modal__foot"><button class="btn-ghost" data-modal-close>Cancel</button><button class="btn">Save</button></div>
    </div>
</div>
<div class="modal modal--drawer" id="ds-drawer">
    <div class="modal__scrim"></div>
    <div class="modal__panel">
        <div class="modal__head"><h2>Detail drawer</h2><button class="modal__close" data-modal-close aria-label="Close">×</button></div>
        <div class="modal__body"><p>Supplementary details slide in from the side on desktop, full-width on phones.</p></div>
    </div>
</div>
<div class="modal modal--sheet" id="ds-sheet">
    <div class="modal__scrim"></div>
    <div class="modal__panel">
        <div class="modal__head"><h3>Bottom sheet</h3><button class="modal__close" data-modal-close aria-label="Close">×</button></div>
        <div class="modal__body"><p>On phones, forms needing space rise as a bottom sheet.</p></div>
        <div class="modal__foot"><button class="btn btn-block">Confirm</button></div>
    </div>
</div>
@endsection
