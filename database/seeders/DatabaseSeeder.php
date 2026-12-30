<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CommercialCatalogSeeder::class, // features, meters, plans
            ErpModuleSeeder::class,         // central 50-module ERP registry (§8)
            AddonSeeder::class,             // starter add-on catalogue (§10)
            MasterDataSeeder::class,        // platform reference catalogues (§27)
            PlatformCmsSeeder::class,       // commercial site marketing pages (§15)
            PlatformSeeder::class,          // locales, permissions, platform roles/admin, central hosts
            BaseTranslationSeeder::class,   // EN/AM base catalogue
            TenantsSeeder::class,           // two fictional tenants
            RestaurantDemoSeeder::class,    // sample menus + floor plans (POS/KDS)
            PmsDemoSeeder::class,           // sample rooms + rates (PMS)
            InventoryDemoSeeder::class,     // sample ingredients, stock + recipes (INV)
            FinanceDemoSeeder::class,       // chart of accounts + current period (FIN)
            WebDemoSeeder::class,           // public QR menu tokens (WEB)
            CrmDemoSeeder::class,           // sample guests, loyalty, coupon, venue (CRM)
            HrDemoSeeder::class,            // sample staff + payroll run (HR)
        ]);
    }
}
