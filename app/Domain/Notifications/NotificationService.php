<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Models\AppNotification;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * In-app notifications (brief §28). Creates per-recipient notifications and
 * reads/marks them. Delivery is database-only here; email templates and
 * transports are prepared elsewhere (messaging outbox). A tenant notification
 * fans out to the tenant's active members; a platform notification targets
 * platform staff.
 */
class NotificationService
{
    public const LEVELS = ['info', 'success', 'warning', 'security'];

    public function __construct(private readonly NotificationComposer $composer) {}

    /**
     * Fan a bilingual Phase 2 event (spec §33) out to a tenant's members,
     * rendered in the tenant's default locale (English fallback).
     *
     * @param  array<string, scalar|null>  $params
     */
    public function notifyTenantMembersTemplated(Tenant $tenant, string $eventKey, array $params = [], array $opts = []): int
    {
        $rendered = $this->composer->render($eventKey, (string) ($tenant->default_locale ?? 'en'), $params);

        return $this->notifyTenantMembers($tenant, $eventKey, $rendered['title'], array_merge($opts, [
            'tenant_id' => $tenant->id,
            'body' => $rendered['body'],
        ]));
    }

    /**
     * Notify a single user of a Phase 2 event in a chosen locale.
     *
     * @param  array<string, scalar|null>  $params
     */
    public function notifyUserTemplated(User $user, string $eventKey, string $locale, array $params = [], array $opts = []): AppNotification
    {
        $rendered = $this->composer->render($eventKey, $locale, $params);

        return $this->notify($user, $eventKey, $rendered['title'], array_merge($opts, ['body' => $rendered['body']]));
    }

    /**
     * Notify platform staff of a Phase 2 event (always in English).
     *
     * @param  array<string, scalar|null>  $params
     */
    public function notifyPlatformStaffTemplated(string $eventKey, array $params = [], array $opts = []): int
    {
        $rendered = $this->composer->render($eventKey, 'en', $params);

        return $this->notifyPlatformStaff($eventKey, $rendered['title'], array_merge($opts, ['body' => $rendered['body']]));
    }

    public function notify(User $user, string $type, string $title, array $opts = []): AppNotification
    {
        return AppNotification::create([
            'user_id' => $user->id,
            'tenant_id' => $opts['tenant_id'] ?? null,
            'type' => $type,
            'level' => $this->level($opts),
            'title' => $title,
            'body' => $opts['body'] ?? null,
            'link' => $opts['link'] ?? null,
            'data' => $opts['data'] ?? null,
        ]);
    }

    /** Clamp the requested level to a known one. */
    private function level(array $opts): string
    {
        $level = $opts['level'] ?? 'info';

        return in_array($level, self::LEVELS, true) ? $level : 'info';
    }

    /** Fan out to every active member of a tenant. Returns the number created. */
    public function notifyTenantMembers(Tenant $tenant, string $type, string $title, array $opts = []): int
    {
        $userIds = Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->pluck('user_id')
            ->unique();

        $count = 0;
        foreach ($userIds as $uid) {
            AppNotification::create([
                'user_id' => $uid,
                'tenant_id' => $tenant->id,
                'type' => $type,
                'level' => $this->level($opts),
                'title' => $title,
                'body' => $opts['body'] ?? null,
                'link' => $opts['link'] ?? null,
                'data' => $opts['data'] ?? null,
            ]);
            $count++;
        }

        return $count;
    }

    /** Fan out to all platform staff (membership-independent). */
    public function notifyPlatformStaff(string $type, string $title, array $opts = []): int
    {
        $count = 0;
        foreach (User::query()->where('is_platform_staff', true)->pluck('id') as $uid) {
            AppNotification::create([
                'user_id' => $uid,
                'tenant_id' => null,
                'type' => $type,
                'level' => $this->level($opts),
                'title' => $title,
                'body' => $opts['body'] ?? null,
                'link' => $opts['link'] ?? null,
                'data' => $opts['data'] ?? null,
            ]);
            $count++;
        }

        return $count;
    }

    /** @return Collection<int, AppNotification> */
    public function forUser(User $user, int $limit = 30): Collection
    {
        return AppNotification::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit($limit)
            ->get();
    }

    public function unreadCount(User $user): int
    {
        return AppNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count();
    }

    public function markRead(User $user, int $id): void
    {
        AppNotification::query()
            ->where('user_id', $user->id)
            ->where('id', $id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAllRead(User $user): void
    {
        AppNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
