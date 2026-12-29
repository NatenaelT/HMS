<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Services\ConsentGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * CRM-03 — marketing messages require explicit marketing consent; service
 * (transactional) messages are allowed unless the guest opts out of service.
 */
class CrmConsentTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_consent_gate_separates_marketing_from_service(): void
    {
        $tenant = $this->makeTenant('consent_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $gate = app(ConsentGate::class);

            $noMarketing = Customer::create([
                'tenant_id' => $tenant->id, 'name' => 'No Ads',
                'consent_marketing' => false, 'consent_service' => true,
            ]);
            $this->assertFalse($gate->allows($noMarketing, ConsentGate::MARKETING));
            $this->assertTrue($gate->allows($noMarketing, ConsentGate::SERVICE));

            $optedIn = Customer::create([
                'tenant_id' => $tenant->id, 'name' => 'Opted In',
                'consent_marketing' => true, 'consent_service' => false,
            ]);
            $this->assertTrue($gate->allows($optedIn, ConsentGate::MARKETING));
            $this->assertFalse($gate->allows($optedIn, ConsentGate::SERVICE));
        });
    }
}
