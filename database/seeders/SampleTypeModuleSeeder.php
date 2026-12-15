<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\SampleState;
use Illuminate\Database\Seeder;

/**
 * [Paket 48] Namuna turlari va holatlari — boshlang'ich holatlar va menyu. Qayta ishga tushirish xavfsiz
 * (faqat yo'q narsani yaratadi; admin o'zgartirgan nom va tartibga tegmaydi):
 *   php artisan db:seed --class=SampleTypeModuleSeeder --force   (lims:upgrade o'zi chaqiradi)
 *
 * Ruxsatlar — mavjud catalog.view / catalog.manage (sinov profillari bilan bir xil).
 * Namuna turlarining o'zi yaratilmaydi: ularni laboratoriya kiritadi
 * (yoki «Sinov profillari → Turlarni belgilash» oynasida profillar nomidan yaratadi).
 */
class SampleTypeModuleSeeder extends Seeder
{
    public const STATES = [
        ['liquid',   'Жидкая',   'Suyuq',          'Liquid',   'liquid', 1],
        ['pulp',     'Пульпа',   'Quyuq (pulpa)',  'Pulp',     'liquid', 2],
        ['solid',    'Твёрдая',  'Qattiq',         'Solid',    'solid',  3],
        ['powder',   'Порошок',  'Kukun',          'Powder',   'solid',  4],
        ['solution', 'Раствор',  'Eritma',         'Solution', 'liquid', 5],
    ];

    public function run(): void
    {
        foreach (self::STATES as [$code, $ru, $uz, $en, $matter, $sort]) {
            SampleState::firstOrCreate(['code' => $code], [
                'name_ru' => $ru, 'name_uz' => $uz, 'name_en' => $en,
                'matter' => $matter, 'sort_order' => $sort, 'is_active' => true,
            ]);
        }

        $catalog = MenuItem::where('key', 'catalog')->value('id');
        MenuItem::firstOrCreate(['key' => 'sample_types'], [
            'title_uz' => 'Namuna turlari', 'title_ru' => 'Виды проб', 'title_en' => 'Sample types',
            'icon' => 'flask-round', 'route' => 'sample-types', 'permission' => 'catalog.view',
            'parent_id' => $catalog, 'sort_order' => 5, 'is_active' => true,
        ]);
        MenuItem::firstOrCreate(['key' => 'sample_states'], [
            'title_uz' => 'Namuna holatlari', 'title_ru' => 'Состояния проб', 'title_en' => 'Sample states',
            'icon' => 'droplets', 'route' => 'sample-states', 'permission' => 'catalog.view',
            'parent_id' => $catalog, 'sort_order' => 6, 'is_active' => true,
        ]);
    }
}
