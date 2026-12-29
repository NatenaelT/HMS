<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domain\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Self-service business (tenant) registration. A new operator signs up, which
 * provisions a tenant, its owner account, subdomain and baseline roles via the
 * same TenantProvisioner the control plane uses — so a self-served tenant is
 * identical to an admin-onboarded one (PLT-01). No plan is attached; the owner
 * chooses one from their billing screen after signing in.
 */
class RegisterController
{
    public function __construct(private readonly TenantProvisioner $provisioner) {}

    public function show(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9-]*$/'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
            'owner_password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
            'default_locale' => ['nullable', 'string', 'in:en,am'],
        ], [], ['owner_email' => 'email']);

        try {
            $tenant = $this->provisioner->create([
                'name' => $data['business_name'],
                'slug' => $data['slug'] ?? null,
                'default_locale' => $data['default_locale'] ?? 'en',
                'owner_name' => $data['owner_name'],
                'owner_email' => $data['owner_email'],
                'owner_password' => $data['owner_password'],
            ]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['slug' => $e->getMessage()]);
        }

        // The owner's console lives on the tenant subdomain; sign-in resolves the
        // tenant from that host. Send them there with their new address.
        $consoleUrl = $request->getScheme().'://'.$this->provisioner->subdomain($tenant->slug).'/login';

        return redirect()->away($consoleUrl)
            ->with('status', "Your workspace is ready at {$this->provisioner->subdomain($tenant->slug)}. Sign in to continue.");
    }
}
