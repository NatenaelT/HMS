<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Localization\Exceptions\TranslationEditorException;
use App\Domain\Localization\LocaleResolver;
use App\Domain\Localization\Models\BaseTranslationKey;
use App\Domain\Localization\Models\TenantTranslationVersion;
use App\Domain\Localization\TranslationEditor;
use App\Domain\Localization\TranslationResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Role-gated translation editor (LOC-03/04). Every action re-checks permission;
 * {version} binding is tenant-scoped so another tenant's version 404s (NFR-01).
 */
class TranslationController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TranslationEditor $editor,
        private readonly TranslationResolver $resolver,
        private readonly AccessManager $access,
        private readonly LocaleResolver $locales,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('translations.view');

        $tenant = $this->context->tenant();
        $locale = $this->locale($request);

        $keys = BaseTranslationKey::query()->orderBy('module')->orderBy('key')->get();
        $effective = $this->resolver->map($tenant, $locale);

        $draft = TenantTranslationVersion::query()
            ->where('locale', $locale)->where('state', 'draft')->latest('version')->first();

        $versions = TenantTranslationVersion::query()
            ->where('locale', $locale)->orderByDesc('version')->get();

        return view('tenant.translations', [
            'tenant' => $tenant,
            'locale' => $locale,
            'locales' => $this->locales->tenantLocales($tenant),
            'keys' => $keys,
            'effective' => $effective,
            'draft' => $draft,
            'versions' => $versions,
        ]);
    }

    public function startDraft(Request $request): RedirectResponse
    {
        $this->authorize('translations.edit');
        $draft = $this->editor->createDraft($this->context->tenant(), $this->locale($request));

        return redirect()->route('translations.index', ['locale' => $draft->locale])
            ->with('status', "Draft v{$draft->version} started.");
    }

    public function putEntry(Request $request, TenantTranslationVersion $version): RedirectResponse
    {
        $this->authorize('translations.edit');

        $data = $request->validate([
            'key' => ['required', 'string'],
            'value' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $this->editor->putEntry($version, $data['key'], $data['value']);
        } catch (TranslationEditorException $e) {
            return back()->withErrors(['key' => $e->getMessage()]);
        }

        return back()->with('status', 'Saved to draft.');
    }

    public function publish(Request $request, TenantTranslationVersion $version): RedirectResponse
    {
        $this->authorize('translations.publish');

        try {
            $this->editor->publish($version);
        } catch (TranslationEditorException $e) {
            return back()->withErrors(['publish' => $e->getMessage()]);
        }

        return redirect()->route('translations.index', ['locale' => $version->locale])
            ->with('status', "Published v{$version->version}.");
    }

    public function rollback(Request $request): RedirectResponse
    {
        $this->authorize('translations.rollback');

        $data = $request->validate([
            'locale' => ['required', 'string'],
            'version' => ['required', 'integer'],
        ]);

        try {
            $new = $this->editor->rollbackTo($this->context->tenant(), $data['locale'], (int) $data['version']);
        } catch (TranslationEditorException $e) {
            return back()->withErrors(['rollback' => $e->getMessage()]);
        }

        return redirect()->route('translations.index', ['locale' => $new->locale])
            ->with('status', "Rolled back to v{$data['version']} (new published v{$new->version}).");
    }

    private function authorize(string $permission): void
    {
        abort_unless(
            $this->access->tenantAllows(Auth::user(), $this->context->tenant(), $permission),
            403,
        );
    }

    private function locale(Request $request): string
    {
        $tenant = $this->context->tenant();
        $allowed = $this->locales->tenantLocales($tenant);
        $locale = (string) $request->input('locale', $tenant->default_locale);

        return in_array($locale, $allowed, true) ? $locale : $tenant->default_locale;
    }
}
