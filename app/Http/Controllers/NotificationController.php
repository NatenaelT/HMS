<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Access\AccessManager;
use App\Domain\Notifications\NotificationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * In-app notification center (brief §28). Shows the signed-in user their own
 * notifications with read/unread state, on any host. Tenant admins can post an
 * announcement to their team; platform staff can post to platform staff.
 */
class NotificationController
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly TenantContext $context,
        private readonly AccessManager $access,
    ) {}

    public function index(): View
    {
        $user = Auth::user();
        $tenant = $this->context->tenant();

        return view('notifications.index', [
            'items' => $this->notifications->forUser($user),
            'unread' => $this->notifications->unreadCount($user),
            'canAnnounceTenant' => $tenant !== null && $this->access->tenantAllows($user, $tenant, 'tenant.users.manage'),
            'canAnnouncePlatform' => (bool) $user->is_platform_staff,
            'tenant' => $tenant,
        ]);
    }

    public function markRead(int $id): RedirectResponse
    {
        $this->notifications->markRead(Auth::user(), $id);

        return back();
    }

    public function markAllRead(): RedirectResponse
    {
        $this->notifications->markAllRead(Auth::user());

        return back()->with('status', 'All caught up.');
    }

    public function announce(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $tenant = $this->context->tenant();

        $data = $request->validate([
            'scope' => ['required', 'in:tenant,platform'],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['scope'] === 'tenant') {
            abort_if($tenant === null, 404);
            abort_unless($this->access->tenantAllows($user, $tenant, 'tenant.users.manage'), 403);
            $this->notifications->notifyTenantMembers($tenant, 'announcement', $data['title'], ['level' => 'info', 'body' => $data['body'] ?? null]);
        } else {
            abort_unless($user->is_platform_staff, 403);
            $this->notifications->notifyPlatformStaff('announcement', $data['title'], ['level' => 'info', 'body' => $data['body'] ?? null]);
        }

        return redirect()->route('notifications.index')->with('status', 'Announcement sent.');
    }
}
