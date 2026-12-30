<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Access\Audit;
use App\Domain\Notifications\NotificationService;
use App\Domain\Support\Exceptions\SupportException;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\Models\SupportTicketMessage;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Customer support workflow (spec §29): open -> respond (with SLA first-response
 * tracking) -> assign -> resolve -> satisfaction rating. Tenant tickets are
 * tenant-owned; platform staff act on them through audited cross-tenant reads,
 * so access is always scoped to one tenant at a time (defense-in-depth).
 */
final class SupportTicketService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly NotificationService $notifications,
    ) {}

    /** A tenant user opens a ticket; SLA target is derived from the priority. */
    public function open(Tenant $tenant, User $requester, array $data): SupportTicket
    {
        $priority = in_array($data['priority'] ?? 'normal', SupportTicket::PRIORITIES, true)
            ? ($data['priority'] ?? 'normal') : 'normal';
        $category = in_array($data['category'] ?? 'general', SupportTicket::CATEGORIES, true)
            ? ($data['category'] ?? 'general') : 'general';

        return $this->context->withTenant($tenant, function () use ($tenant, $requester, $data, $priority, $category) {
            $ticket = SupportTicket::create([
                'reference' => 'TKT-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'subject' => $data['subject'],
                'category' => $category,
                'priority' => $priority,
                'status' => 'open',
                'description' => $data['description'],
                'requester_id' => $requester->id,
                'sla_due_at' => now()->addHours($this->slaHours($priority)),
            ]);

            Audit::record('support.ticket.opened', $tenant->id, 'support_ticket', (string) $ticket->id, changes: ['priority' => $priority]);

            $this->notifications->notifyPlatformStaff('support.ticket.opened', 'New support ticket: '.$ticket->subject, [
                'level' => $priority === 'urgent' ? 'warning' : 'info',
                'data' => ['ticket_id' => $ticket->id, 'tenant_id' => $tenant->id],
            ]);

            return $ticket;
        });
    }

    /**
     * Add a reply. A platform reply that is NOT an internal note sets the
     * first-response timestamp (SLA) the first time, and notifies the tenant;
     * a tenant reply reopens a pending ticket and notifies platform staff.
     */
    public function reply(Tenant $tenant, SupportTicket $ticket, User $author, string $body, string $authorType, bool $internal = false): SupportTicketMessage
    {
        if (! in_array($authorType, ['tenant', 'platform'], true)) {
            throw new SupportException('Unknown author type.');
        }
        if ($internal && $authorType !== 'platform') {
            throw new SupportException('Only platform staff can leave an internal note.');
        }
        if ($ticket->status === 'closed') {
            throw new SupportException('A closed ticket cannot receive replies.');
        }

        return $this->context->withTenant($tenant, function () use ($tenant, $ticket, $author, $body, $authorType, $internal) {
            $message = SupportTicketMessage::create([
                'support_ticket_id' => $ticket->id,
                'author_id' => $author->id,
                'author_type' => $authorType,
                'body' => $body,
                'is_internal' => $internal,
            ]);

            if ($authorType === 'platform' && ! $internal) {
                $changes = [];
                if ($ticket->first_response_at === null) {
                    $changes['first_response_at'] = now();
                }
                $changes['status'] = 'pending'; // awaiting the customer
                $ticket->update($changes);

                $this->notifications->notifyTenantMembers($tenant, 'support.ticket.replied', 'Support replied: '.$ticket->subject, [
                    'tenant_id' => $tenant->id,
                    'data' => ['ticket_id' => $ticket->id],
                ]);
            } elseif ($authorType === 'tenant') {
                if ($ticket->status === 'pending') {
                    $ticket->update(['status' => 'open']);
                }
                $this->notifications->notifyPlatformStaff('support.ticket.customer_replied', 'Customer replied: '.$ticket->subject, [
                    'data' => ['ticket_id' => $ticket->id, 'tenant_id' => $tenant->id],
                ]);
            }

            Audit::record('support.ticket.replied', $tenant->id, 'support_ticket', (string) $ticket->id, changes: ['author_type' => $authorType, 'internal' => $internal]);

            return $message;
        });
    }

    public function assign(Tenant $tenant, SupportTicket $ticket, User $assignee): SupportTicket
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $ticket, $assignee) {
            $ticket->update(['assignee_id' => $assignee->id]);
            Audit::record('support.ticket.assigned', $tenant->id, 'support_ticket', (string) $ticket->id, changes: ['assignee_id' => $assignee->id]);

            return $ticket->refresh();
        });
    }

    public function resolve(Tenant $tenant, SupportTicket $ticket): SupportTicket
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $ticket) {
            if ($ticket->status === 'closed') {
                throw new SupportException('A closed ticket cannot be resolved.');
            }
            $ticket->update(['status' => 'resolved', 'resolved_at' => now()]);
            Audit::record('support.ticket.resolved', $tenant->id, 'support_ticket', (string) $ticket->id);

            $this->notifications->notifyTenantMembers($tenant, 'support.ticket.resolved', 'Ticket resolved: '.$ticket->subject, [
                'tenant_id' => $tenant->id,
                'data' => ['ticket_id' => $ticket->id],
            ]);

            return $ticket->refresh();
        });
    }

    public function close(Tenant $tenant, SupportTicket $ticket): SupportTicket
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $ticket) {
            $ticket->update(['status' => 'closed', 'closed_at' => now()]);
            Audit::record('support.ticket.closed', $tenant->id, 'support_ticket', (string) $ticket->id);

            return $ticket->refresh();
        });
    }

    /** The tenant rates a resolved/closed ticket (1..5). */
    public function rate(Tenant $tenant, SupportTicket $ticket, int $rating, ?string $comment = null): SupportTicket
    {
        if ($rating < 1 || $rating > 5) {
            throw new SupportException('Rating must be between 1 and 5.');
        }

        return $this->context->withTenant($tenant, function () use ($tenant, $ticket, $rating, $comment) {
            if (! in_array($ticket->status, ['resolved', 'closed'], true)) {
                throw new SupportException('Only a resolved or closed ticket can be rated.');
            }
            $ticket->update(['satisfaction_rating' => $rating, 'satisfaction_comment' => $comment]);
            Audit::record('support.ticket.rated', $tenant->id, 'support_ticket', (string) $ticket->id, changes: ['rating' => $rating]);

            return $ticket->refresh();
        });
    }

    private function slaHours(string $priority): int
    {
        $map = (array) config('betanor.support_sla_hours', []);

        return (int) ($map[$priority] ?? 24);
    }
}
