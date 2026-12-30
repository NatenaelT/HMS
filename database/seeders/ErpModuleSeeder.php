<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Registry\Models\ErpModule;
use Illuminate\Database\Seeder;

/**
 * Registers the 50 Betanor ERP modules (brief §8). All 50 are catalogued in
 * Phase 1; only modules wired to an implemented feature flag are exposed as
 * commercially available. Amharic names are seeded defaults — fully editable in
 * the registry. Release/implementation statuses reflect the current codebase.
 */
class ErpModuleSeeder extends Seeder
{
    /**
     * [code, category, name_en, name_am, release_status, implementation_status, feature_key, icon, dependsOn[]]
     */
    private const DEFAULT_PERMS = ['view', 'create', 'update', 'delete', 'export', 'configure'];

    public function run(): void
    {
        $modules = $this->modules();

        $order = 0;
        foreach ($modules as [$code, $category, $en, $am, $release, $impl, $feature, $icon]) {
            $order++;
            ErpModule::updateOrCreate(
                ['code' => $code],
                [
                    'category' => $category,
                    'name_en' => $en,
                    'name_am' => $am,
                    'release_status' => $release,
                    'implementation_status' => $impl,
                    'feature_key' => $feature,
                    'icon' => $icon,
                    'availability_status' => $feature !== null ? 'available' : 'unavailable',
                    'permissions' => self::DEFAULT_PERMS,
                    'menu_position' => $order,
                    'sort_order' => $order,
                ],
            );
        }

        // Dependencies (module code => depends-on codes).
        $deps = [
            'kds' => ['pos'],
            'bar_management' => ['pos'],
            'recipe_costing' => ['inventory'],
            'room_service' => ['pms', 'pos'],
            'supplier_management' => ['procurement'],
            'accounts_receivable' => ['financial_accounting'],
            'accounts_payable' => ['financial_accounting'],
            'cash_treasury' => ['financial_accounting'],
            'workforce_management' => ['hr'],
            'payroll' => ['hr'],
        ];

        $byCode = ErpModule::query()->get()->keyBy('code');
        foreach ($deps as $code => $dependsOn) {
            $module = $byCode->get($code);
            if ($module === null) {
                continue;
            }
            $ids = collect($dependsOn)
                ->map(fn ($c) => $byCode->get($c)?->id)
                ->filter()
                ->values()
                ->all();
            $module->dependencies()->sync($ids);
        }
    }

    /** @return array<int, array{0:string,1:string,2:string,3:string,4:string,5:string,6:?string,7:string}> */
    private function modules(): array
    {
        $H = 'hotel_operations';
        $R = 'restaurant_operations';
        $F = 'finance_erp';
        $G = 'guest_experience';
        $P = 'hr_compliance';
        $D = 'digital_admin';

        return [
            // Hotel operations
            ['pms', $H, 'Property Management System', 'የንብረት አስተዳደር ሥርዓት', 'production_ready', 'implemented', 'pms', 'building-office'],
            ['crs', $H, 'Central Reservation System', 'ማዕከላዊ የቦታ ማስያዣ ሥርዓት', 'planned', 'not_started', null, 'calendar'],
            ['front_office', $H, 'Front Office', 'የእንግዳ መቀበያ', 'production_ready', 'implemented', 'pms', 'identification'],
            ['revenue_management', $H, 'Revenue Management', 'የገቢ አስተዳደር', 'planned', 'not_started', null, 'chart-bar'],
            ['channel_management', $H, 'Channel Management', 'የማሰራጫ መስመሮች አስተዳደር', 'planned', 'not_started', null, 'share'],
            ['housekeeping', $H, 'Housekeeping', 'የክፍል ጽዳት', 'production_ready', 'implemented', 'pms', 'sparkles'],
            ['laundry', $H, 'Laundry Management', 'የልብስ ማጠቢያ አስተዳደር', 'production_ready', 'implemented', 'laundry', 'beaker'],
            ['minibar', $H, 'Minibar Management', 'ሚኒባር አስተዳደር', 'production_ready', 'implemented', 'minibar', 'cube'],
            ['night_audit', $H, 'Night Audit', 'የሌሊት ኦዲት', 'production_ready', 'implemented', 'pms', 'moon'],
            ['concierge', $H, 'Concierge and Butler Services', 'የኮንሲየርጅ እና አገልጋይ አገልግሎት', 'production_ready', 'implemented', 'concierge', 'bell'],

            // Restaurant operations
            ['pos', $R, 'Restaurant POS', 'የምግብ ቤት መሸጫ ነጥብ', 'production_ready', 'implemented', 'pos', 'calculator'],
            ['kds', $R, 'Kitchen Display System', 'የኩሽና ማሳያ ሥርዓት', 'production_ready', 'implemented', 'kds', 'tv'],
            ['bar_management', $R, 'Bar Management', 'የመጠጥ ቤት አስተዳደር', 'production_ready', 'implemented', 'bar_management', 'glass'],
            ['table_reservation', $R, 'Table Reservation', 'የጠረጴዛ ቦታ ማስያዣ', 'production_ready', 'implemented', 'table_reservation', 'table-cells'],
            ['recipe_costing', $R, 'Recipe and Food Costing', 'የምግብ አሰራር እና ወጪ ስሌት', 'production_ready', 'implemented', 'inventory', 'book-open'],
            ['room_service', $R, 'Room Service', 'የክፍል አገልግሎት', 'production_ready', 'implemented', 'room_service', 'truck'],
            ['banquet_catering', $R, 'Banquet and Catering', 'የድግስ እና ምግብ አቅርቦት', 'beta', 'implemented', 'events', 'cake'],
            ['food_delivery', $R, 'Food Delivery and Tracking', 'የምግብ አቅርቦት እና ክትትል', 'production_ready', 'implemented', 'food_delivery', 'map-pin'],
            ['food_safety', $R, 'Food Safety Management', 'የምግብ ደህንነት አስተዳደር', 'production_ready', 'implemented', 'food_safety', 'shield-check'],

            // Finance & enterprise resources
            ['financial_accounting', $F, 'Financial Accounting', 'የፋይናንስ ሒሳብ', 'production_ready', 'implemented', 'finance', 'banknotes'],
            ['accounts_receivable', $F, 'Accounts Receivable', 'የሚሰበሰብ ሒሳብ', 'production_ready', 'implemented', 'accounts_receivable', 'arrow-down-tray'],
            ['accounts_payable', $F, 'Accounts Payable', 'የሚከፈል ሒሳብ', 'production_ready', 'implemented', 'finance', 'arrow-up-tray'],
            ['cash_treasury', $F, 'Cash and Treasury', 'ገንዘብ እና ግምጃ ቤት', 'production_ready', 'implemented', 'cash_treasury', 'wallet'],
            ['budget_cost_control', $F, 'Budget and Cost Control', 'በጀት እና ወጪ ቁጥጥር', 'production_ready', 'implemented', 'budget_cost_control', 'scale'],
            ['procurement', $F, 'Procurement', 'ግዥ', 'production_ready', 'implemented', 'procurement', 'shopping-cart'],
            ['supplier_management', $F, 'Supplier Management', 'የአቅራቢ አስተዳደር', 'beta', 'implemented', 'procurement', 'truck'],
            ['inventory', $F, 'Inventory and Warehouse', 'የቁሳቁስ እና መጋዘን', 'production_ready', 'implemented', 'inventory', 'archive-box'],
            ['fixed_assets', $F, 'Fixed Asset Management', 'የቋሚ ንብረት አስተዳደር', 'production_ready', 'implemented', 'fixed_assets', 'wrench'],
            ['tax_fiscal', $F, 'Tax and Fiscal Management', 'የግብር እና ፊስካል አስተዳደር', 'production_ready', 'implemented', 'tax_fiscal', 'receipt-percent'],

            // Luxury guest experience
            ['guest_crm', $G, 'Guest CRM', 'የእንግዳ ግንኙነት አስተዳደር', 'production_ready', 'implemented', 'loyalty', 'users'],
            ['vip_guest', $G, 'VIP Guest Management', 'የቪአይፒ እንግዳ አስተዳደር', 'production_ready', 'implemented', 'vip_guest', 'star'],
            ['loyalty', $G, 'Loyalty and Membership', 'ታማኝነት እና አባልነት', 'production_ready', 'implemented', 'loyalty', 'gift'],
            ['spa_wellness', $G, 'Spa and Wellness', 'ስፓ እና ጤና', 'production_ready', 'implemented', 'spa_wellness', 'heart'],
            ['gym_recreation', $G, 'Gym and Recreation', 'ጂም እና መዝናኛ', 'production_ready', 'implemented', 'gym_recreation', 'bolt'],
            ['transportation_fleet', $G, 'Transportation and Fleet Management', 'ትራንስፖርት እና ተሽከርካሪ አስተዳደር', 'production_ready', 'implemented', 'transportation_fleet', 'truck'],
            ['events_conferences', $G, 'Events and Conferences', 'ዝግጅቶች እና ጉባኤዎች', 'production_ready', 'implemented', 'events', 'calendar-days'],
            ['guest_portal', $G, 'Guest Experience Portal', 'የእንግዳ አገልግሎት መድረክ', 'beta', 'in_progress', null, 'globe-alt'],
            ['guest_feedback', $G, 'Guest Feedback and Service Recovery', 'የእንግዳ አስተያየት እና አገልግሎት ማስተካከያ', 'beta', 'implemented', 'loyalty', 'chat-bubble'],

            // Human resources & compliance
            ['hr', $P, 'Human Resource Management', 'የሰው ኃይል አስተዳደር', 'production_ready', 'implemented', 'hr', 'user-group'],
            ['workforce_management', $P, 'Workforce Management', 'የሠራተኛ ኃይል አስተዳደር', 'production_ready', 'implemented', 'workforce_management', 'clock'],
            ['payroll', $P, 'Payroll Management', 'የደመወዝ አስተዳደር', 'production_ready', 'implemented', 'hr', 'currency-dollar'],
            ['engineering_maintenance', $P, 'Engineering and Maintenance', 'ኢንጂነሪንግ እና ጥገና', 'production_ready', 'implemented', 'maintenance', 'wrench-screwdriver'],
            ['security_incident', $P, 'Security and Incident Management', 'ደህንነት እና አደጋ አስተዳደር', 'production_ready', 'implemented', 'security_incident', 'shield-exclamation'],
            ['quality_compliance', $P, 'Quality and Compliance Management', 'ጥራት እና ተገዢነት አስተዳደር', 'production_ready', 'implemented', 'quality_compliance', 'clipboard-check'],
            ['sustainability', $P, 'Sustainability Management', 'የዘላቂነት አስተዳደር', 'production_ready', 'implemented', 'sustainability', 'leaf'],

            // Digital & enterprise administration
            ['website_cms', $D, 'Website Builder and CMS', 'ድረ-ገጽ ገንቢ እና CMS', 'production_ready', 'implemented', null, 'window'],
            ['bi_analytics', $D, 'Business Intelligence and Analytics', 'የንግድ ኢንተለጀንስ እና ትንታኔ', 'production_ready', 'implemented', 'bi_analytics', 'presentation-chart'],
            ['multi_property', $D, 'Multi-Property Management', 'የብዙ ንብረት አስተዳደር', 'beta', 'in_progress', 'multi_property', 'building-office-2'],
            ['integration_devices', $D, 'Integration and Device Management', 'ውህደት እና መሣሪያ አስተዳደር', 'beta', 'in_progress', 'lan_edge', 'cpu-chip'],
            ['saas_admin', $D, 'SaaS Administration', 'የSaaS አስተዳደር', 'production_ready', 'implemented', null, 'cog'],
        ];
    }
}
