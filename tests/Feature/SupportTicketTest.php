<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Support\Exceptions\SupportException;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\SupportTicketService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §29 — customer support: SLA-timed first response, internal notes hidden
 * from tenants, satisfaction rating, and fail-closed tenant isolation for a new
 * tenant-owned table. Platform staff act through audited cross-tenant reads.
 */
class SupportTicketTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private SupportTicketService $service;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->service = app(SupportTicketService::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function tenantWithOwner(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $owner = $this->makeMember($tenant, 'tenant_owner', 'owner@'.$slug.'.test');

        return [$tenant, $owner];
    }

    public function test_open_sets_sla_from_priority(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner('alpha');

        $ticket = $this->service->open($tenant, $owner, [
            'subject' => 'POS offline', 'priority' => 'urgent', 'description' => 'Terminal will not connect.',
        ]);

        $this->assertSame('open', $ticket->status);
        $this->assertNotNull($ticket->sla_due_at);
        // urgent SLA is 2h by config.
        $this->assertEqualsWithDelta(2 * 60, $ticket->created_at->diffInMinutes($ticket->sla_due_at), 1);
    }

    public function test_platform_reply_sets_first_response_and_hides_internal_notes(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner('beta');
        $ticket = $this->service->open($tenant, $owner, ['subject' => 'Help', 'description' => 'x']);
        $this->assertNull($ticket->first_response_at);

        // An internal note must NOT count as the first response.
        $this->service->reply($tenant, $ticket, $this->admin(), 'triaging internally', 'platform', internal: true);
        $this->assertNull($ticket->refresh()->first_response_at);

        // A real platform reply sets first response and moves the ticket to pending.
        $this->service->reply($tenant, $ticket, $this->admin(), 'We are on it.', 'platform');
        $ticket->refresh();
        $this->assertNotNull($ticket->first_response_at);
        $this->assertSame('pending', $ticket->status);

        // The tenant view hides internal notes.
        $visibleToTenant = $this->withinTenant($tenant, fn () => $ticket->messages()->where('is_internal', false)->count());
        $this->assertSame(1, $visibleToTenant);
    }

    public function test_tenant_reply_reopens_pending_ticket(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner('gamma');
        $ticket = $this->service->open($tenant, $owner, ['subject' => 'Q', 'description' => 'x']);
        $this->service->reply($tenant, $ticket, $this->admin(), 'reply', 'platform');
        $this->assertSame('pending', $ticket->refresh()->status);

        $this->service->reply($tenant, $ticket->refresh(), $owner, 'still broken', 'tenant');
        $this->assertSame('open', $ticket->refresh()->status);
    }

    public function test_resolve_then_rate(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner('delta');
        $ticket = $this->service->open($tenant, $owner, ['subject' => 'Q', 'description' => 'x']);

        $this->service->resolve($tenant, $ticket);
        $this->assertSame('resolved', $ticket->refresh()->status);

        $this->service->rate($tenant, $ticket->refresh(), 5, 'Great help');
        $this->assertSame(5, $ticket->refresh()->satisfaction_rating);
    }

    public function test_cannot_rate_an_open_ticket(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner('epsilon');
        $ticket = $this->service->open($tenant, $owner, ['subject' => 'Q', 'description' => 'x']);

        $this->expectException(SupportException::class);
        $this->service->rate($tenant, $ticket, 4);
    }

    public function test_tickets_are_tenant_isolated(): void
    {
        [$alpha, $aOwner] = $this->tenantWithOwner('iso-a');
        [$beta, $bOwner] = $this->tenantWithOwner('iso-b');
        $this->service->open($alpha, $aOwner, ['subject' => 'A ticket', 'description' => 'x']);
        $this->service->open($beta, $bOwner, ['subject' => 'B ticket', 'description' => 'x']);

        $alphaCount = $this->withinTenant($alpha, fn () => SupportTicket::count());
        $this->assertSame(1, $alphaCount, 'A tenant must see only its own tickets.');
        $this->assertSame(2, SupportTicket::acrossTenants()->count()); // platform sees both
    }

    public function test_platform_desk_is_gated_tenant_cannot_reach_it(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/support')->assertOk();

        [$tenant, $owner] = $this->tenantWithOwner('gatecheck');
        $this->actingAs($owner)->get($this->adminBase.'/platform/support')->assertForbidden();
    }
}
