<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Models\Coupon;
use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\EventBooking;
use App\Domain\Crm\Models\Feedback;
use App\Domain\Crm\Models\Venue;
use App\Domain\Crm\Services\CustomerService;
use App\Domain\Crm\Services\EventService;
use App\Domain\Crm\Services\LoyaltyService;
use App\Domain\Deposits\Exceptions\DepositException;
use App\Domain\Deposits\Models\Deposit;
use App\Domain\Deposits\Services\DepositService;
use App\Domain\Messaging\Models\OutboxMessage;
use App\Domain\Messaging\Services\NotificationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * CRM, loyalty and events console (CRM-01..04). Guest profiles with duplicate
 * merge, a signed loyalty ledger, coupons, feedback triage and venue event
 * bookings with conflict detection. Customer/loyalty/feedback are gated on the
 * 'loyalty' entitlement; venues/events on 'events'. Every query is tenant-scoped.
 */
class CrmController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly CustomerService $customers,
        private readonly LoyaltyService $loyalty,
        private readonly EventService $events,
        private readonly NotificationService $notifications,
        private readonly DepositService $deposits,
    ) {}

    public function index(): View
    {
        $this->gate('loyalty', 'crm.customers.view');

        $customers = Customer::query()->whereNull('merged_into_id')->orderBy('name')->take(50)->get();
        $balances = [];
        foreach ($customers as $customer) {
            $balances[$customer->id] = $this->loyalty->balance($customer);
        }

        return view('tenant.crm', [
            'tenant' => $this->context->tenant(),
            'customers' => $customers,
            'balances' => $balances,
            'coupons' => Coupon::query()->orderByDesc('id')->take(25)->get(),
            'feedback' => Feedback::query()->orderByDesc('id')->take(25)->get(),
            'venues' => Venue::query()->where('is_active', true)->orderBy('name')->get(),
            'messages' => OutboxMessage::query()->orderByDesc('id')->take(25)->get(),
            'eventBookings' => $this->upcomingEventsWithDeposits(),
            'eventsFeature' => $this->quota->isFeatureEnabled($this->context->tenant(), 'events'),
        ]);
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $this->gate('loyalty', 'crm.customers.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'consent_marketing' => ['sometimes', 'boolean'],
            'consent_service' => ['sometimes', 'boolean'],
        ]);

        Customer::create([
            'tenant_id' => $this->context->id(),
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'consent_marketing' => $request->boolean('consent_marketing'),
            'consent_service' => $request->boolean('consent_service', true),
        ]);

        return back()->with('status', 'Guest profile created.');
    }

    public function mergeCustomer(Request $request): RedirectResponse
    {
        $this->gate('loyalty', 'crm.customers.manage');
        $data = $request->validate([
            'primary_id' => ['required', 'integer'],
            'duplicate_id' => ['required', 'integer', 'different:primary_id'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $this->customers->merge(
                Customer::findOrFail($data['primary_id']),
                Customer::findOrFail($data['duplicate_id']),
                $data['reason'] ?? null,
            );
        } catch (CrmException $e) {
            return back()->withErrors(['crm' => $e->getMessage()]);
        }

        return back()->with('status', 'Guest profiles merged.');
    }

    public function adjustLoyalty(Request $request, Customer $customer): RedirectResponse
    {
        $this->gate('loyalty', 'crm.loyalty.manage');
        $data = $request->validate([
            'points' => ['required', 'integer', 'min:1'],
            'direction' => ['required', 'in:earn,redeem'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $sourceKey = 'manual:'.$customer->id.':'.now()->timestamp.':'.$data['direction'];

        try {
            $data['direction'] === 'earn'
                ? $this->loyalty->earn($customer, $data['points'], $sourceKey, $data['reference'] ?? null)
                : $this->loyalty->redeem($customer, $data['points'], $sourceKey, $data['reference'] ?? null);
        } catch (CrmException $e) {
            return back()->withErrors(['crm' => $e->getMessage()]);
        }

        return back()->with('status', 'Loyalty balance updated.');
    }

    public function storeFeedback(Request $request): RedirectResponse
    {
        $this->gate('loyalty', 'crm.feedback.manage');
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'kind' => ['required', 'in:review,complaint'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        Feedback::create([
            'tenant_id' => $this->context->id(),
            'customer_id' => $data['customer_id'] ?? null,
            'kind' => $data['kind'],
            'rating' => $data['rating'] ?? null,
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'] ?? null,
        ]);

        return back()->with('status', 'Feedback logged.');
    }

    public function resolveFeedback(Request $request, Feedback $feedback): RedirectResponse
    {
        $this->gate('loyalty', 'crm.feedback.manage');
        $data = $request->validate(['resolution' => ['required', 'string', 'max:2000']]);

        $feedback->update([
            'status' => 'resolved',
            'owner_id' => Auth::id(),
            'resolution' => $data['resolution'],
        ]);

        return back()->with('status', 'Feedback resolved.');
    }

    public function bookEvent(Request $request): RedirectResponse
    {
        $this->gate('events', 'crm.events.manage');
        $data = $request->validate([
            'venue_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'guest_count' => ['nullable', 'integer', 'min:0'],
            'quote_minor' => ['nullable', 'integer', 'min:0'],
            'deposit_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $booking = $this->events->book(
                Venue::findOrFail($data['venue_id']),
                Carbon::parse($data['start_at']),
                Carbon::parse($data['end_at']),
                [
                    'customer_id' => $data['customer_id'] ?? null,
                    'title' => $data['title'],
                    'guest_count' => $data['guest_count'] ?? 0,
                    'quote_minor' => $data['quote_minor'] ?? 0,
                    'deposit_minor' => $data['deposit_minor'] ?? 0,
                ],
            );

            if (($data['deposit_minor'] ?? 0) > 0) {
                $this->deposits->require(Deposit::HOLDER_EVENT, $booking->id, (int) $data['deposit_minor']);
            }
        } catch (CrmException $e) {
            return back()->withErrors(['crm' => $e->getMessage()]);
        }

        return back()->with('status', 'Event booked.');
    }

    public function payEventDeposit(Request $request, EventBooking $eventBooking): RedirectResponse
    {
        $this->gate('events', 'crm.events.manage');
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'in:cash,card_ref,mobile,bank'],
        ]);

        $deposit = Deposit::query()
            ->where('holder_type', Deposit::HOLDER_EVENT)
            ->where('holder_id', $eventBooking->id)
            ->firstOrFail();

        try {
            $this->deposits->pay($deposit, (int) $data['amount_minor'], $data['method'], 'event-dep:'.$eventBooking->id.':'.now()->timestamp);
        } catch (DepositException $e) {
            return back()->withErrors(['crm' => $e->getMessage()]);
        }

        return back()->with('status', 'Deposit recorded.');
    }

    public function sendMessage(Request $request, Customer $customer): RedirectResponse
    {
        $this->gate('loyalty', 'crm.messages.send');
        $data = $request->validate([
            'category' => ['required', 'in:marketing,service'],
            'channel' => ['required', 'in:email,sms'],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $message = $this->notifications->queueForCustomer(
            $customer,
            $data['category'],
            $data['channel'],
            $data['body'],
            'manual:'.$customer->id.':'.now()->timestamp,
            $data['subject'] ?? null,
        );

        $status = match ($message->status) {
            OutboxMessage::STATUS_SENT => 'Message sent (simulated).',
            OutboxMessage::STATUS_SUPPRESSED => 'Message suppressed — guest has not consented to '.$data['category'].'.',
            default => 'Message '.$message->status.'.',
        };

        return back()->with('status', $status);
    }

    /**
     * Upcoming event bookings with their deposit required/paid figures for the console.
     *
     * @return array<int, array{booking: EventBooking, required: int, paid: int, status: string}>
     */
    private function upcomingEventsWithDeposits(): array
    {
        $bookings = EventBooking::query()
            ->whereIn('status', EventBooking::ACTIVE_STATES)
            ->orderBy('start_at')
            ->take(25)
            ->get();

        return $bookings->map(function (EventBooking $booking) {
            $deposit = Deposit::query()
                ->where('holder_type', Deposit::HOLDER_EVENT)
                ->where('holder_id', $booking->id)
                ->first();

            return [
                'booking' => $booking,
                'required' => (int) ($deposit?->required_minor ?? 0),
                'paid' => $deposit ? $this->deposits->paid($deposit) : 0,
                'status' => $deposit?->status ?? 'none',
            ];
        })->all();
    }

    private function gate(string $feature, string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, $feature);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
