<?php

declare(strict_types=1);

namespace App\Domain\Localization;

use App\Domain\Localization\Models\UserLocalePreference;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;

/**
 * Resolves the effective locale (LOC-05):
 *   valid user/guest selection -> tenant/outlet default -> platform default.
 * Only locales supported by the platform AND enabled by the tenant are honoured.
 */
final class LocaleResolver
{
    public function resolve(?User $user, Tenant $tenant, ?string $explicitChoice = null): string
    {
        $allowed = $this->tenantLocales($tenant);

        // 1. Valid explicit (user/guest) choice.
        if ($explicitChoice !== null && in_array($explicitChoice, $allowed, true)) {
            return $explicitChoice;
        }

        // 2. Stored user preference for this tenant.
        if ($user !== null) {
            $pref = UserLocalePreference::query()
                ->where('user_id', $user->id)
                ->where('tenant_id', $tenant->id)
                ->value('locale');

            if ($pref !== null && in_array($pref, $allowed, true)) {
                return $pref;
            }

            // 2b. Membership display language.
            $display = $user->membershipFor($tenant->id)?->display_language;
            if ($display !== null && in_array($display, $allowed, true)) {
                return $display;
            }
        }

        // 3. Tenant default.
        if (in_array($tenant->default_locale, $allowed, true)) {
            return $tenant->default_locale;
        }

        // 4. Platform default.
        return (string) config('betanor.default_locale', 'en');
    }

    /** @return array<int, string> */
    public function tenantLocales(Tenant $tenant): array
    {
        $supported = (array) config('betanor.supported_locales', ['en']);
        $enabled = $tenant->enabled_locales ?: [$tenant->default_locale];

        $intersect = array_values(array_intersect($enabled, $supported));

        return $intersect !== [] ? $intersect : [$tenant->default_locale];
    }
}
