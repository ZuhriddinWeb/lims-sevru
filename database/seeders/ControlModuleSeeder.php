<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * [Paket 51] Nazorat rejalari va smena navbati. Qayta ishga tushirish xavfsiz (faqat yo'q narsani yaratadi;
 * admin rollarga bergan/olgan ruxsatlar qayta yozilmaydi):
 *   php artisan db:seed --class=ControlModuleSeeder --force   (lims:upgrade o'zi chaqiradi)
 *
 *   control_plans.manage  — rejalarni sozlash (lab_head)
 *   control_board.view    — smena navbatini ko'rish (lab_head, operator, analyst, viewer)
 *   control_board.receive — rejali namunalarni qabul qilish / o'tkazish (lab_head, operator)
 *   Menyu: Kataloglar → «Nazorat rejalari»; asosiy menyu → «Smena navbati»
 */
class ControlModuleSeeder extends Seeder
{
    private const PERMISSIONS = [
        'control_plans.manage' => [['lab_head'], 'План контроля — настройка', 'Nazorat rejalari — sozlash', 'Control plans — settings'],
        'control_board.view' => [['lab_head', 'operator', 'analyst', 'viewer'], 'Очередь смены — просмотр', "Smena navbati — ko'rish", 'Shift queue — view'],
        'control_board.receive' => [['lab_head', 'operator'], 'Очередь смены — приём / пропуск', "Smena navbati — qabul qilish / o'tkazish", 'Shift queue — receive / skip'],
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

            MenuItem::firstOrCreate(['key' => 'control_plans'], [
                'title_uz' => 'Nazorat rejalari', 'title_ru' => 'Планы контроля', 'title_en' => 'Control plans',
                'icon' => 'calendar-range', 'route' => 'control-plans', 'permission' => 'control_plans.manage',
                'parent_id' => MenuItem::where('key', 'catalog')->value('id'), 'sort_order' => 9, 'is_active' => true,
            ]);
            MenuItem::firstOrCreate(['key' => 'control_board'], [
                'title_uz' => 'Smena navbati', 'title_ru' => 'Очередь смены', 'title_en' => 'Shift queue',
                'icon' => 'list-checks', 'route' => 'control-board', 'permission' => 'control_board.view',
                'parent_id' => null, 'sort_order' => 2, 'is_active' => true,
            ]);
        });
    }
}
