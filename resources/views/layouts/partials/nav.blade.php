@php
    $user = auth()->user();
    $tenant = app(\App\Support\Tenancy\TenantContext::class)->tenant();
    $access = app(\App\Domain\Access\AccessManager::class);
    $can = fn (string $perm) => $user && $tenant && $access->tenantAllows($user, $tenant, $perm);
    $canPlatform = fn (string $perm) => $user && $access->platformAllows($user, $perm);
    $active = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'is-active' : '';
@endphp

@if ($tenant)
    <a class="navlink {{ $active('tenant.dashboard') }}" href="{{ route('tenant.dashboard') }}"><span class="ic"><x-icon name="overview"/></span> Dashboard</a>
    @if ($can('tenant.settings.manage'))
        <a class="navlink {{ $active('onboarding.*') }}" href="{{ route('onboarding.index') }}"><span class="ic"><x-icon name="sparkle"/></span> Getting started</a>
    @endif
    @if ($can('modules.view'))
        <a class="navlink {{ $active('modules.*') }}" href="{{ route('modules.index') }}"><span class="ic"><x-icon name="registry"/></span> My modules</a>
    @endif

    @if ($can('pms.frontdesk.operate') || $can('pms.reservations.view'))
        <div class="sidebar__section">Operations</div>
        <a class="navlink {{ $active('frontdesk.*') }}" href="{{ route('frontdesk.index') }}"><span class="ic"><x-icon name="frontdesk"/></span> Front desk</a>
    @endif
    @if ($can('pos.operate'))
        <a class="navlink {{ $active('pos.*') }}" href="{{ route('pos.index') }}"><span class="ic"><x-icon name="pos"/></span> POS</a>
    @endif
    @if ($can('kds.operate'))
        <a class="navlink {{ $active('kds.*') }}" href="{{ route('kds.board') }}"><span class="ic"><x-icon name="kds"/></span> Kitchen display</a>
    @endif

    @if ($can('inventory.view') || $can('finance.view') || $can('crm.customers.view') || $can('hr.view'))
        <div class="sidebar__section">Back office</div>
        @if ($can('inventory.view'))<a class="navlink {{ $active('inventory.*') }}" href="{{ route('inventory.index') }}"><span class="ic"><x-icon name="inventory"/></span> Inventory</a>@endif
        @if ($can('finance.view') || $can('finance.reports.view'))<a class="navlink {{ $active('finance.*') }}" href="{{ route('finance.index') }}"><span class="ic"><x-icon name="finance"/></span> Finance</a>@endif
        @if ($can('crm.customers.view'))<a class="navlink {{ $active('crm.*') }}" href="{{ route('crm.index') }}"><span class="ic"><x-icon name="crm"/></span> CRM &amp; events</a>@endif
        @if ($can('hr.view'))<a class="navlink {{ $active('hr.*') }}" href="{{ route('hr.index') }}"><span class="ic"><x-icon name="hr"/></span> HR &amp; payroll</a>@endif
    @endif

    @if ($can('billing.view'))
        <div class="sidebar__section">Account</div>
        <a class="navlink {{ $active('billing.*') }}" href="{{ route('billing.index') }}"><span class="ic"><x-icon name="billing"/></span> Subscription</a>
        <a class="navlink {{ $active('addons.*') }}" href="{{ route('addons.index') }}"><span class="ic"><x-icon name="plans"/></span> Add-ons</a>
    @endif
    @if ($can('support.view'))
        <a class="navlink {{ $active('support.*') }}" href="{{ route('support.index') }}"><span class="ic"><x-icon name="sparkle"/></span> Support</a>
    @endif

    @if ($can('tenant.settings.manage') || $can('structure.view') || $can('web.cms.manage') || $can('branding.manage') || $can('domains.manage') || $can('translations.view'))
        <div class="sidebar__section">Site &amp; settings</div>
        @if ($can('tenant.settings.manage'))<a class="navlink {{ $active('business-profile.*') }}" href="{{ route('business-profile.edit') }}"><span class="ic"><x-icon name="settings"/></span> Business profile</a>@endif
        @if ($can('structure.view'))<a class="navlink {{ $active('structure.*') }}" href="{{ route('structure.index') }}"><span class="ic"><x-icon name="tenants"/></span> Business structure</a>@endif
        @if ($can('tenant.users.manage'))<a class="navlink {{ $active('staff.*') }}" href="{{ route('staff.index') }}"><span class="ic"><x-icon name="hr"/></span> Team &amp; staff</a>@endif
        @if ($can('tenant.roles.manage'))<a class="navlink {{ $active('roles.*') }}" href="{{ route('roles.index') }}"><span class="ic"><x-icon name="shield"/></span> Roles &amp; permissions</a>@endif
        @if ($can('web.cms.manage'))<a class="navlink {{ $active('cms.*') }}" href="{{ route('cms.index') }}"><span class="ic"><x-icon name="website"/></span> Website</a>@endif
        @if ($can('web.cms.manage'))<a class="navlink {{ $active('website.*') }}" href="{{ route('website.index') }}"><span class="ic"><x-icon name="registry"/></span> Website builder</a>@endif
        @if ($can('branding.manage'))<a class="navlink {{ $active('branding.*') }}" href="{{ route('branding.index') }}"><span class="ic"><x-icon name="branding"/></span> Theme &amp; branding</a>@endif
        @if ($can('domains.manage'))<a class="navlink {{ $active('domains.*') }}" href="{{ route('domains.index') }}"><span class="ic"><x-icon name="domains"/></span> Custom domains</a>@endif
        @if ($can('translations.view'))<a class="navlink {{ $active('translations.*') }}" href="{{ route('translations.index') }}"><span class="ic"><x-icon name="translations"/></span> Translations</a>@endif
    @endif
@endif

@if ($canPlatform('platform.tenants.view'))
    {{-- Spec §38: grouped platform navigation. --}}
    <div class="sidebar__section">Platform</div>
    @if ($canPlatform('platform.health.view'))
        <a class="navlink {{ $active('platform.dashboard') }}" href="{{ route('platform.dashboard') }}"><span class="ic"><x-icon name="overview"/></span> Dashboard</a>
        <a class="navlink {{ $active('platform.health') }}" href="{{ route('platform.health') }}"><span class="ic"><x-icon name="health"/></span> System health</a>
    @endif
    <a class="navlink {{ $active('platform.tenants', 'platform.tenants.*') }}" href="{{ route('platform.tenants') }}"><span class="ic"><x-icon name="tenants"/></span> Tenants</a>
    @if ($canPlatform('platform.tenants.manage'))
        <a class="navlink {{ $active('platform.provisioning', 'platform.provisioning.*') }}" href="{{ route('platform.provisioning') }}"><span class="ic"><x-icon name="sparkle"/></span> Provisioning</a>
    @endif

    <div class="sidebar__section">Products</div>
    <a class="navlink {{ $active('platform.plans') }}" href="{{ route('platform.plans') }}"><span class="ic"><x-icon name="plans"/></span> Plans &amp; pricing</a>
    @if ($canPlatform('platform.modules.view') || $canPlatform('platform.modules.manage'))
        <a class="navlink {{ $active('platform.modules', 'platform.modules.*') }}" href="{{ route('platform.modules') }}"><span class="ic"><x-icon name="registry"/></span> Module registry</a>
    @endif
    <a class="navlink {{ $active('platform.packages', 'platform.packages.*') }}" href="{{ route('platform.packages') }}"><span class="ic"><x-icon name="plans"/></span> Packages</a>
    <a class="navlink {{ $active('platform.addons', 'platform.addons.*') }}" href="{{ route('platform.addons') }}"><span class="ic"><x-icon name="sparkle"/></span> Add-ons</a>

    @if ($canPlatform('billing.view') || $canPlatform('billing.manage'))
        <div class="sidebar__section">Billing</div>
        <a class="navlink {{ $active('platform.subscriptions', 'platform.subscriptions.*') }}" href="{{ route('platform.subscriptions') }}"><span class="ic"><x-icon name="billing"/></span> Subscriptions</a>
        <a class="navlink {{ $active('platform.billing.dashboard') }}" href="{{ route('platform.billing.dashboard') }}"><span class="ic"><x-icon name="overview"/></span> Billing dashboard</a>
    @endif

    @if ($canPlatform('platform.sales.view'))
        <div class="sidebar__section">Sales CRM</div>
        <a class="navlink {{ $active('platform.sales', 'platform.sales.*') }}" href="{{ route('platform.sales') }}"><span class="ic"><x-icon name="sparkle"/></span> Pipeline</a>
    @endif

    @if ($canPlatform('platform.support.view'))
        <div class="sidebar__section">Support</div>
        <a class="navlink {{ $active('platform.support', 'platform.support.*') }}" href="{{ route('platform.support') }}"><span class="ic"><x-icon name="sparkle"/></span> Support desk</a>
    @endif

    @if (($canPlatform('billing.view') || $canPlatform('billing.manage')) || $canPlatform('platform.domains.manage'))
        <div class="sidebar__section">Integrations</div>
        @if ($canPlatform('billing.view') || $canPlatform('billing.manage'))
            <a class="navlink {{ $active('platform.integrations.chapa') }}" href="{{ route('platform.integrations.chapa') }}"><span class="ic"><x-icon name="billing"/></span> Chapa integration</a>
        @endif
        @if ($canPlatform('platform.domains.manage'))
            <a class="navlink {{ $active('platform.domains') }}" href="{{ route('platform.domains') }}"><span class="ic"><x-icon name="domains"/></span> Domains</a>
        @endif
    @endif

    @if ($canPlatform('billing.view') || $canPlatform('billing.manage'))
        <div class="sidebar__section">Reports</div>
        <a class="navlink {{ $active('platform.billing.export') }}" href="{{ route('platform.billing.dashboard') }}#reports"><span class="ic"><x-icon name="finance"/></span> Financial reports</a>
    @endif

    @if ($canPlatform('platform.audit.view') || $canPlatform('platform.users.manage') || $canPlatform('platform.cms.manage') || $canPlatform('platform.masterdata.manage'))
        <div class="sidebar__section">Administration</div>
        @if ($canPlatform('platform.users.manage'))
            <a class="navlink {{ $active('platform.users', 'platform.users.*') }}" href="{{ route('platform.users') }}"><span class="ic"><x-icon name="user"/></span> Platform users</a>
        @endif
        @if ($canPlatform('platform.cms.manage'))
            <a class="navlink {{ $active('platform.cms', 'platform.cms.*') }}" href="{{ route('platform.cms') }}"><span class="ic"><x-icon name="website"/></span> Website content</a>
        @endif
        @if ($canPlatform('platform.masterdata.manage'))
            <a class="navlink {{ $active('platform.masterdata', 'platform.masterdata.*') }}" href="{{ route('platform.masterdata') }}"><span class="ic"><x-icon name="registry"/></span> Master data</a>
        @endif
        @if ($canPlatform('platform.audit.view'))
            <a class="navlink {{ $active('platform.audit') }}" href="{{ route('platform.audit') }}"><span class="ic"><x-icon name="shield"/></span> Audit logs</a>
        @endif
    @endif
@endif
