<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Betanor Hospitality platform configuration
|--------------------------------------------------------------------------
|
| Central, non-secret platform configuration. Secrets (Chapa keys, DB
| credentials) belong in the environment / secret manager, never here and
| never in source. See .env.example for placeholders.
|
| Requirement map: DOM-01/03 (hosts), BIL-08 (Chapa mode), HST-03 (scheduler).
*/

return [

    // Configurable root domain for tenant subdomains (DOM-01).
    'root_domain' => env('BETANOR_ROOT_DOMAIN', 'betanor.et'),

    // Reserved central hosts. A tenant slug can never match a reserved name.
    'hosts' => [
        // Betanor platform / control-plane console (PLT).
        'platform_admin' => env('BETANOR_HOST_PLATFORM_ADMIN', 'hospitality-admin.betanor.et'),
        // Billing / onboarding host (BIL).
        'billing' => env('BETANOR_HOST_BILLING', 'hospitality.betanor.et'),
    ],

    // Hosts that may never be claimed as a tenant slug (DOM-01).
    'reserved_slugs' => [
        'www', 'api', 'app', 'admin', 'hospitality', 'hospitality-admin',
        'mail', 'smtp', 'imap', 'ftp', 'cpanel', 'webmail', 'edge', 'status',
        'static', 'assets', 'cdn', 'billing', 'support', 'help',
    ],

    // Local development convenience host that resolves to the first seed tenant.
    // In production, tenants are resolved only from verified slug.betanor.et hosts.
    'local_dev_hosts' => array_filter(explode(',', (string) env('BETANOR_LOCAL_DEV_HOSTS', 'localhost,127.0.0.1'))),

    'chapa' => [
        /*
         * driver:
         *   "simulator" -> non-production, clearly-labelled fake gateway used for
         *                  local development and automated tests. NEVER processes
         *                  real money. (BIL-08, Master Prompt §4.)
         *   "live"/"test" -> real Chapa HTTP adapter. Requires real secret keys in
         *                  the environment; not used until merchant credentials are
         *                  verified and the user explicitly authorises it.
         */
        'driver' => env('CHAPA_DRIVER', 'simulator'),

        'base_url' => env('CHAPA_BASE_URL', 'https://api.chapa.co'),

        // Secret key is read from the environment only. Absent in simulator mode.
        'secret_key' => env('CHAPA_SECRET_KEY'),

        // Webhook authentication secret (used to validate signatures). Env only.
        'webhook_secret' => env('CHAPA_WEBHOOK_SECRET'),

        'currency' => env('BETANOR_BILLING_CURRENCY', 'ETB'),
    ],

    'messaging' => [
        /*
         * driver:
         *   "simulator" -> default. Records that a guest email/SMS would be sent
         *                  and reports success; NEVER contacts a real provider.
         *   (A real transport must be bound explicitly with verified credentials
         *    before anything is actually delivered.)
         */
        'driver' => env('BETANOR_MESSAGING_DRIVER', 'simulator'),
    ],

    // Localisation defaults (LOC-05 resolver tail).
    'default_locale' => env('BETANOR_DEFAULT_LOCALE', 'en'),
    'supported_locales' => ['en', 'am'],

    // Scheduler heartbeat key written to cache each run (HST-03 / HST-05).
    'heartbeat_cache_key' => 'betanor:scheduler:heartbeat',

    // Renewal reminder lead times in days (spec §17). Configurable without code
    // via the environment; admins can tune these without a deploy.
    'renewal_reminder_days' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('BETANOR_RENEWAL_REMINDER_DAYS', '30,14,7,3,1')),
    ), fn ($d) => $d > 0)),

    // First-response SLA targets in hours, by ticket priority (spec §29).
    'support_sla_hours' => [
        'urgent' => (int) env('BETANOR_SLA_URGENT_HOURS', 2),
        'high' => (int) env('BETANOR_SLA_HIGH_HOURS', 8),
        'normal' => (int) env('BETANOR_SLA_NORMAL_HOURS', 24),
        'low' => (int) env('BETANOR_SLA_LOW_HOURS', 72),
    ],
];
