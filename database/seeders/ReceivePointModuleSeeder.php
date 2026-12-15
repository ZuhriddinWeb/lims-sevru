<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use Illuminate\Database\Seeder;

/**
 * [Paket 49] Qabul nuqtalari — menyu. Qayta ishga tushirish xavfsiz (faqat yo'q narsani yaratadi):
 *   php artisan db:seed --class=ReceivePointModuleSeeder --force   (lims:upgrade o'zi chaqiradi)
 *
 * Ruxsatlar — mavjud catalog.view / catalog.manage. Nuqtalarning o'zi yaratilmaydi: ularni laboratoriya kiritadi.
 */
class ReceivePointModuleSeeder extends Seeder
{
    public function run(): void
    {
        MenuItem::firstOrCreate(['key' => 'receive_points'], [
            'title_uz' => 'Qabul nuqtalari', 'title_ru' => 'Пункты приёма', 'title_en' => 'Receiving points',
            'icon' => 'door-open', 'route' => 'receive-points', 'permission' => 'catalog.view',
            'parent_id' => MenuItem::where('key', 'catalog')->value('id'), 'sort_order' => 7, 'is_active' => true,
        ]);
    }
}
