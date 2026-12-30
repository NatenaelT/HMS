<?php

declare(strict_types=1);

namespace App\Domain\Vip\Services;

use App\Domain\Access\Audit;
use App\Domain\Vip\Exceptions\VipException;
use App\Domain\Vip\Models\VipGuest;
use App\Domain\Vip\Models\VipGuestNote;

/**
 * VIP guest domain service. Runs inside the active tenant context; every
 * mutation is audited.
 */
class VipService
{
    /** @param array<string, mixed> $data */
    public function createProfile(array $data): VipGuest
    {
        $tier = $data['tier'] ?? 'silver';
        if (! in_array($tier, VipGuest::TIERS, true)) {
            throw new VipException('Unknown VIP tier.');
        }
        if (empty($data['name'])) {
            throw new VipException('Guest name is required.');
        }

        $guest = VipGuest::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'tier' => $tier,
            'preferences' => $data['preferences'] ?? null,
            'alert_on_arrival' => (bool) ($data['alert_on_arrival'] ?? true),
        ]);

        Audit::record('vip.profile.created', $guest->tenant_id, 'vip_guest', (string) $guest->id, null, [
            'name' => $guest->name, 'tier' => $tier,
        ]);

        return $guest;
    }

    public function setTier(VipGuest $guest, string $tier): VipGuest
    {
        if (! in_array($tier, VipGuest::TIERS, true)) {
            throw new VipException('Unknown VIP tier.');
        }
        $guest->update(['tier' => $tier]);
        Audit::record('vip.tier.set', $guest->tenant_id, 'vip_guest', (string) $guest->id, null, ['tier' => $tier]);

        return $guest;
    }

    public function addNote(VipGuest $guest, string $body, ?string $author = null): VipGuestNote
    {
        if (trim($body) === '') {
            throw new VipException('Note cannot be empty.');
        }
        $note = $guest->notes()->create(['body' => $body, 'author' => $author]);
        Audit::record('vip.note.added', $guest->tenant_id, 'vip_guest', (string) $guest->id, null, []);

        return $note;
    }
}
