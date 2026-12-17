<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * [Paket 53] Shifrlar. Qayta ishga tushirish xavfsiz (faqat yo'q narsani yaratadi):
 *   php artisan db:seed --class=CipherModuleSeeder --force   (lims:upgrade o'zi chaqiradi)
 *
 *   ciphers.print      — smena shifr varag'i va yorliqlarni chop etish (lab_head, operator)
 *   ciphers.manage     — yorliq sozlamalari (lab_head)
 *   ciphers.see_source — maxfiy namunaning nuqtasi va buyurtmachisini ko'rish (lab_head, operator).
 *                        Tahlilchida yo'q: maxfiy namunada faqat ichki shifrni ko'radi.
 *   portal.ciphers     — [P54] bo'lim xodimi: kunlik shifrlar va yorliqlar (customer, agent); menyu «Shifrlarim».
 */
class CipherModuleSeeder extends Seeder
{
    private const PERMISSIONS = [
        'ciphers.print' => [['lab_head', 'operator'], 'Шифры — печать', 'Shifrlar — chop etish', 'Ciphers — print'],
        'ciphers.manage' => [['lab_head'], 'Шифры — настройки этикеток', 'Shifrlar — yorliq sozlamalari', 'Ciphers — label settings'],
        'ciphers.see_source' => [['lab_head', 'operator'], 'Конфиденциальные пробы — видеть источник', "Maxfiy namuna — manbani ko'rish", 'Confidential samples — see source'],
        // [P54] Buyurtmachi bo'lim: kunlik shifrlar va yorliqlarni o'zi chop etadi (jadval / avtomatik rejim)
        'portal.ciphers' => [['customer', 'agent'], 'Портал — шифры и этикетки подразделения', "Portal — bo'lim shifrlari va yorliqlari", 'Portal — department ciphers & labels'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::PERMISSIONS as $name => [$roles, $ru, $uz, $en]) {
                [$module, $ability] = explode('.', $name);
                $p = Permission::firstOrCreate(['name' => $name], [
                    'module' => $module, 'ability' => $ability, 'group' => 'lab',
                    'label_ru' => $ru, 'label_uz' => $uz, 'label_en' => $en,
                    'sort_order' => (int) Permission::max('sort_order') + 1,
                ]);
                if ($p->wasRecentlyCreated) {
                    foreach (Role::whereIn('name', $roles)->get() as $role) {
                        $role->permissions()->syncWithoutDetaching([$p->id]);
                    }
                }
            }
            MenuItem::firstOrCreate(['key' => 'portal_ciphers'], [ // [P54] buyurtmachi menyusida «Shifrlarim»
                'title_uz' => 'Shifrlarim', 'title_ru' => 'Мои шифры', 'title_en' => 'My ciphers',
                'icon' => 'qr-code', 'route' => 'portal-ciphers', 'permission' => 'portal.ciphers',
                'parent_id' => null, 'sort_order' => 4, 'is_active' => true,
            ]);
            MenuItem::firstOrCreate(['key' => 'ciphers'], [
                'title_uz' => 'Shifrlar', 'title_ru' => 'Шифры', 'title_en' => 'Ciphers',
                'icon' => 'qr-code', 'route' => 'ciphers', 'permission' => 'ciphers.print',
                'parent_id' => null, 'sort_order' => 3, 'is_active' => true,
            ]);
        });
    }
}
