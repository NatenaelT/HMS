<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Services;

use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Services\ConsentGate;
use App\Domain\Messaging\Contracts\MessageTransport;
use App\Domain\Messaging\Models\OutboxMessage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Composes and queues guest messages, enforcing consent (CRM-03) at the single
 * decision point and recording every outcome in the outbox. Marketing without
 * consent is stored as 'suppressed' and never handed to a transport. Queueing is
 * idempotent on (tenant_id, source_key). Delivery runs through the bound
 * transport, which is a simulator by default.
 */
class NotificationService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ConsentGate $consent,
        private readonly MessageTransport $transport,
    ) {}

    /**
     * Queue a message for a known guest, honouring consent for its category.
     * Returns the outbox row (sent, suppressed, or queued).
     */
    public function queueForCustomer(
        Customer $customer,
        string $category,
        string $channel,
        string $body,
        string $sourceKey,
        ?string $subject = null,
    ): OutboxMessage {
        $to = $channel === 'sms' ? (string) $customer->phone : (string) $customer->email;

        $existing = $this->find($sourceKey);
        if ($existing !== null) {
            return $existing; // idempotent replay
        }

        if (! $this->consent->allows($customer, $category)) {
            return $this->record($customer, $category, $channel, $to, $subject, $body, $sourceKey,
                OutboxMessage::STATUS_SUPPRESSED, 'no consent for '.$category);
        }

        if ($to === '') {
            return $this->record($customer, $category, $channel, $to, $subject, $body, $sourceKey,
                OutboxMessage::STATUS_FAILED, 'no '.$channel.' address on file');
        }

        $message = $this->record($customer, $category, $channel, $to, $subject, $body, $sourceKey,
            OutboxMessage::STATUS_QUEUED, null);

        return $this->send($message);
    }

    /**
     * Queue a transactional (service) message to a raw address — e.g. a public
     * booking confirmation where there is no stored guest profile.
     */
    public function queueServiceToAddress(
        string $channel,
        string $to,
        string $body,
        string $sourceKey,
        ?string $subject = null,
    ): OutboxMessage {
        $existing = $this->find($sourceKey);
        if ($existing !== null) {
            return $existing;
        }

        if ($to === '') {
            return $this->record(null, ConsentGate::SERVICE, $channel, $to, $subject, $body, $sourceKey,
                OutboxMessage::STATUS_FAILED, 'no address');
        }

        $message = $this->record(null, ConsentGate::SERVICE, $channel, $to, $subject, $body, $sourceKey,
            OutboxMessage::STATUS_QUEUED, null);

        return $this->send($message);
    }

    private function send(OutboxMessage $message): OutboxMessage
    {
        try {
            if ($this->transport->deliver($message)) {
                $message->update(['status' => OutboxMessage::STATUS_SENT, 'sent_at' => now(), 'reason' => null]);
            } else {
                $message->update(['status' => OutboxMessage::STATUS_FAILED, 'reason' => 'transport declined']);
            }
        } catch (\Throwable $e) {
            $message->update(['status' => OutboxMessage::STATUS_FAILED, 'reason' => 'transport error']);
        }

        return $message->refresh();
    }

    private function find(string $sourceKey): ?OutboxMessage
    {
        return OutboxMessage::query()->where('source_key', $sourceKey)->first();
    }

    private function record(
        ?Customer $customer,
        string $category,
        string $channel,
        string $to,
        ?string $subject,
        string $body,
        string $sourceKey,
        string $status,
        ?string $reason,
    ): OutboxMessage {
        return DB::transaction(fn () => OutboxMessage::create([
            'tenant_id' => $this->context->id(),
            'customer_id' => $customer?->id,
            'channel' => $channel,
            'category' => $category,
            'to_address' => $to,
            'subject' => $subject,
            'body' => $body,
            'status' => $status,
            'reason' => $reason,
            'source_key' => $sourceKey,
            'sent_at' => null,
        ]));
    }
}
