<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Localization\Models\BaseTranslationKey;
use App\Domain\Localization\Models\BaseTranslationValue;
use Illuminate\Database\Seeder;

/**
 * Reviewed base English/Amharic catalogue using stable keys (LOC-01). This is a
 * representative Phase 1 slice of the catalogue, not the complete UI string set;
 * modules add their keys as they are built. Amharic text is entered/reviewed by
 * people — no machine-translation quality is claimed (LOC §).
 */
class BaseTranslationSeeder extends Seeder
{
    public function run(): void
    {
        // key => [module, is_protected, en, am]
        $catalog = [
            'nav.login' => ['Navigation', false, 'Log in', 'ግባ'],
            'nav.logout' => ['Navigation', false, 'Log out', 'ውጣ'],
            'actions.save' => ['Actions', false, 'Save', 'አስቀምጥ'],
            'actions.cancel' => ['Actions', false, 'Cancel', 'ሰርዝ'],
            'home.welcome' => ['Home', false, 'Welcome', 'እንኳን ደህና መጡ'],
            'home.signed_in_as' => ['Home', false, 'Signed in as', 'የገቡት እንደ'],
            'home.please_sign_in' => ['Home', false, 'Please sign in.', 'እባክዎ ይግቡ።'],
            'home.language' => ['Home', false, 'Language', 'ቋንቋ'],
            'pos.send_to_kitchen' => ['POS', false, 'Send to kitchen', 'ወደ ማብሰያ ክፍል ላክ'],
            'pos.pay' => ['POS', false, 'Pay', 'ክፈል'],
            'pos.table' => ['POS', false, 'Table', 'ጠረጴዛ'],
            'kds.ready' => ['KDS', false, 'Ready', 'ዝግጁ'],
            'kds.preparing' => ['KDS', false, 'Preparing', 'በመዘጋጀት ላይ'],
            'pms.check_in' => ['PMS', false, 'Check in', 'መግቢያ'],
            'pms.check_out' => ['PMS', false, 'Check out', 'መውጫ'],
            // Protected: an internal identifier that must never be overridden (LOC-12).
            'system.currency_code' => ['System', true, 'ETB', 'ETB'],
        ];

        foreach ($catalog as $key => [$module, $protected, $en, $am]) {
            $baseKey = BaseTranslationKey::updateOrCreate(
                ['key' => $key],
                ['module' => $module, 'is_protected' => $protected],
            );

            BaseTranslationValue::updateOrCreate(['base_translation_key_id' => $baseKey->id, 'locale' => 'en'], ['value' => $en]);
            BaseTranslationValue::updateOrCreate(['base_translation_key_id' => $baseKey->id, 'locale' => 'am'], ['value' => $am]);
        }
    }
}
