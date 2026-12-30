<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Platform\Models\MasterDataItem;
use Illuminate\Database\Seeder;

/**
 * Seeds the platform reference catalogues (brief §27) with a sensible Ethiopian
 * hospitality baseline, English + Amharic. Idempotent (updateOrCreate on
 * catalog+code) so it is safe to re-run in any environment.
 */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            'business_category' => [
                ['restaurant', 'Restaurant', 'ምግብ ቤት'],
                ['cafe', 'Café', 'ካፌ'],
                ['bar', 'Bar', 'bar'],
                ['guesthouse', 'Guesthouse', 'የእንግዳ ማረፊያ'],
                ['hotel', 'Hotel', 'ሆቴል'],
                ['resort', 'Resort', 'ሪዞርት'],
                ['catering', 'Catering company', 'የምግብ አቅርቦት'],
                ['hotel_group', 'Hotel group', 'የሆቴል ቡድን'],
            ],
            'property_type' => [
                ['city_hotel', 'City hotel', null],
                ['resort', 'Resort', null],
                ['guesthouse', 'Guesthouse', null],
                ['standalone_outlet', 'Standalone outlet', null],
            ],
            'employment_type' => [
                ['full_time', 'Full time', 'ሙሉ ጊዜ'],
                ['part_time', 'Part time', 'ትርፍ ጊዜ'],
                ['casual', 'Casual', null],
                ['contract', 'Contract', 'ውል'],
            ],
            'currency' => [
                ['ETB', 'Ethiopian Birr', 'የኢትዮጵያ ብር'],
                ['USD', 'US Dollar', null],
                ['EUR', 'Euro', null],
            ],
            'language' => [
                ['en', 'English', 'እንግሊዝኛ'],
                ['am', 'Amharic', 'አማርኛ'],
            ],
            'payment_method_type' => [
                ['cash', 'Cash', 'ጥሬ ገንዘብ'],
                ['card', 'Card', 'ካርድ'],
                ['chapa', 'Chapa', 'ቻፓ'],
                ['bank_transfer', 'Bank transfer', 'የባንክ ዝውውር'],
                ['mobile_money', 'Mobile money', null],
            ],
            'tax_category' => [
                ['vat_15', 'VAT 15%', 'ተእታ 15%'],
                ['service_charge_10', 'Service charge 10%', 'የአገልግሎት ክፍያ 10%'],
                ['exempt', 'Exempt', null],
            ],
            'document_type' => [
                ['business_license', 'Business license', 'የንግድ ፈቃድ'],
                ['tin_certificate', 'TIN certificate', null],
                ['id_card', 'ID card', 'መታወቂያ'],
                ['contract', 'Contract', 'ውል'],
            ],
            'device_category' => [
                ['pos_terminal', 'POS terminal', null],
                ['kitchen_display', 'Kitchen display', null],
                ['printer', 'Printer', null],
                ['tablet', 'Tablet', null],
            ],
            'notification_type' => [
                ['subscription', 'Subscription', 'ምዝገባ'],
                ['provisioning', 'Provisioning', null],
                ['security', 'Security', 'ደህንነት'],
                ['announcement', 'Announcement', 'ማስታወቂያ'],
            ],
            'service_category' => [
                ['rooms', 'Rooms', 'ክፍሎች'],
                ['food_beverage', 'Food & beverage', 'ምግብና መጠጥ'],
                ['spa', 'Spa & wellness', null],
                ['events', 'Events', 'ዝግጅቶች'],
            ],
            'administrative_status' => [
                ['active', 'Active', 'ንቁ'],
                ['pending', 'Pending', 'በመጠባበቅ ላይ'],
                ['suspended', 'Suspended', 'የታገደ'],
                ['archived', 'Archived', 'የተቀመጠ'],
            ],
            'job_position' => [
                ['general_manager', 'General manager', null],
                ['front_desk_agent', 'Front desk agent', null],
                ['waiter', 'Waiter', 'አስተናጋጅ'],
                ['chef', 'Chef', 'ሼፍ'],
                ['housekeeper', 'Housekeeper', null],
                ['accountant', 'Accountant', 'ሒሳብ ሹም'],
            ],
            'timezone' => [
                ['africa_addis_ababa', 'Africa/Addis Ababa', null],
                ['utc', 'UTC', null],
            ],
        ];

        foreach ($data as $catalog => $items) {
            foreach ($items as $i => [$code, $label, $labelAm]) {
                MasterDataItem::updateOrCreate(
                    ['catalog' => $catalog, 'code' => $code],
                    ['label' => $label, 'label_am' => $labelAm, 'sort_order' => $i, 'is_active' => true],
                );
            }
        }
    }
}
