@php
    $user = auth()->user();
    $tenant = app(\App\Support\Tenancy\TenantContext::class)->tenant();
    $access = app(\App\Domain\Access\AccessManager::class);
    $can = fn (string $perm) => $user && $tenant && $access->tenantAllows($user, $tenant, $perm);
    $canPlatform = fn (string $perm) => $user && $access->platformAllows($user, $perm);
    $active = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'is-active' : '';
@endphp

@if ($tenant)
    <a class="navlink {{ $active('home') }}" href="{{ route('home') }}"><span class="ic">◉</span> Overview</a>

    @if ($can('pms.frontdesk.operate') || $can('pms.reservations.view'))
        <div class="sidebar__section">Operations</div>
        <a class="navlink {{ $active('frontdesk.*') }}" href="{{ route('frontdesk.index') }}"><span class="ic">🛎</span> Front desk</a>
    @endif
    @if ($can('pos.operate'))
        <a class="navlink {{ $active('pos.*') }}" href="{{ route('pos.index') }}"><span class="ic">🧾</span> POS</a>
    @endif
    @if ($can('kds.operate'))
        <a class="navlink {{ $active('kds.*') }}" href="{{ route('kds.board') }}"><span class="ic">🍳</span> Kitchen display</a>
    @endif

    @if ($can('inventory.view') || $can('finance.view') || $can('crm.customers.view') || $can('hr.view'))
        <div class="sidebar__section">Back office</div>
        @if ($can('inventory.view'))<a class="navlink {{ $active('inventory.*') }}" href="{{ route('inventory.index') }}"><span class="ic">📦</span> Inventory</a>@endif
        @if ($can('finance.view') || $can('finance.reports.view'))<a class="navlink {{ $active('finance.*') }}" href="{{ route('finance.index') }}"><span class="ic">💱</span> Finance</a>@endif
        @if ($can('crm.customers.view'))<a class="navlink {{ $active('crm.*') }}" href="{{ route('crm.index') }}"><span class="ic">👥</span> CRM & events</a>@endif
        @if ($can('hr.view'))<a class="navlink {{ $active('hr.*') }}" href="{{ route('hr.index') }}"><span class="ic">🧑‍💼</span> HR & payroll</a>@endif
    @endif

    @if ($can('web.cms.manage') || $can('branding.manage') || $can('domains.manage') || $can('translations.view'))
        <div class="sidebar__section">Site & settings</div>
        @if ($can('web.cms.manage'))<a class="navlink {{ $active('cms.*') }}" href="{{ route('cms.index') }}"><span class="ic">🌐</span> Website</a>@endif
        @if ($can('branding.manage'))<a class="navlink {{ $active('branding.*') }}" href="{{ route('branding.index') }}"><span class="ic">🎨</span> Theme & branding</a>@endif
        @if ($can('domains.manage'))<a class="navlink {{ $active('domains.*') }}" href="{{ route('domains.index') }}"><span class="ic">🔗</span> Custom domains</a>@endif
        @if ($can('translations.view'))<a class="navlink {{ $active('translations.*') }}" href="{{ route('translations.index') }}"><span class="ic">🗣</span> Translations</a>@endif
    @endif
@endif

@if ($canPlatform('platform.tenants.view'))
    <div class="sidebar__section">Platform</div>
    <a class="navlink {{ $active('platform.tenants') }}" href="{{ route('platform.tenants') }}"><span class="ic">🏢</span> Tenants</a>
    @if ($canPlatform('platform.domains.manage'))
        <a class="navlink {{ $active('platform.domains') }}" href="{{ route('platform.domains') }}"><span class="ic">🔗</span> Domains</a>
    @endif
@endif
