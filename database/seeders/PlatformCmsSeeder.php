<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Platform\Models\PlatformCmsPage;
use Illuminate\Database\Seeder;

/**
 * Seeds the commercial site's core pages (brief §15) in English, published, with
 * placeholder copy that platform staff can edit. Idempotent. The pricing page
 * intentionally carries no prices — the public pricing view reads published
 * plan records.
 */
class PlatformCmsSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            ['home', 'Betanor Hospitality — one platform for Ethiopian hospitality', 'Run your hotel, restaurant or café on one secure, bilingual platform. Rooms, POS, inventory, finance and more — by subscription.'],
            ['features', 'Features', 'Property management, restaurant POS, kitchen display, inventory, finance, CRM, HR and a website builder — add modules as you grow.'],
            ['pricing', 'Pricing', 'Simple subscription plans for every size of business. See the current plans and what each includes.'],
            ['about', 'About Betanor', 'Betanor General Trading P.L.C. builds enterprise hospitality software for Ethiopia and beyond.'],
            ['contact', 'Contact us', 'Talk to our team about getting your business online.'],
            ['terms', 'Terms & conditions', 'The terms that govern use of the Betanor Hospitality platform.'],
            ['privacy', 'Privacy policy', 'How Betanor handles your data and your customers’ data.'],
        ];

        foreach ($pages as $i => [$slug, $title, $body]) {
            PlatformCmsPage::updateOrCreate(
                ['slug' => $slug, 'locale' => 'en'],
                [
                    'title' => $title,
                    'body' => $body,
                    'published_body' => $body,
                    'meta_description' => mb_substr($body, 0, 200),
                    'status' => PlatformCmsPage::STATUS_PUBLISHED,
                    'sort_order' => $i,
                    'published_at' => now(),
                ],
            );
        }
    }
}
