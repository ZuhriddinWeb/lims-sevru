<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * [Paket 50] Kiosk, yo'nalishlar, agent roli. Qayta ishga tushirish xavfsiz (faqat yo'q narsani yaratadi;
 * admin rollarga bergan/olgan ruxsatlar qayta yozilmaydi):
 *   php artisan db:seed --class=AgentModuleSeeder --force   (lims:upgrade o'zi chaqiradi)
 *
 *   kiosk.use            — kiosk orqali buyurtma berish (Agent roli)
 *   agent_routes.manage  — laboratoriya: barcha bo'limlar yo'nalishlari va agentlari (lab_head)
 *   portal.routes        — buyurtmachi mas'uli: o'z bo'limi yo'nalishlari va agentlari (hech bir rolga berilmaydi — admin beradi)
 *   «Agent» roli: portal.view, portal.request, kiosk.use
 *   Menyu: Kataloglar → «Yo'nalishlar va agentlar»; portalda — «Yo'nalishlar» (portal.routes bo'lsa)
 */
class AgentModuleSeeder extends Seeder
{
    private const PERMISSIONS = [
        'kiosk.use' => ['portal', 'Киоск — подача заявки', 'Kiosk — buyurtma berish', 'Kiosk — submit requests'],
        'agent_routes.manage' => ['lab', 'Направления и агенты — все подразделения', "Yo'nalishlar va agentlar — barcha bo'limlar", 'Routes & agents — all departments'],
        'portal.routes' => ['lab', 'Портал — направления и агенты своего подразделения', "Portal — o'z bo'limi yo'nalishlari va agentlari", 'Portal — own department routes & agents'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $sort = (int) Permission::max('sort_order') + 1;
            $created = [];
            foreach (self::PERMISSIONS as $name => [$group, $ru, $uz, $en]) {
                [$module, $ability] = explode('.', $name);
                $p = Permission::firstOrCreate(['name' => $name], [
                    'module' => $module, 'ability' => $ability, 'group' => $group,
                    'label_ru' => $ru, 'label_uz' => $uz, 'label_en' => $en, 'sort_order' => $sort++,
                ]);
                if ($p->wasRecentlyCreated) {
                    $created[] = $name;
                }
            }

            $agent = Role::firstOrCreate(['name' => 'agent'], [
                'display_name_ru' => 'Агент (доставка проб)',
                'display_name_uz' => 'Agent (namuna eltuvchi)',
                'display_name_en' => 'Agent (sample courier)',
                'description'     => "Buyurtmachi bo'lim xodimi: kioskda tabel + PIN bilan buyurtma beradi",
                'is_system'       => false,
            ]);
            if ($agent->wasRecentlyCreated) {
                $agent->permissions()->syncWithoutDetaching(
                    Permission::whereIn('name', ['portal.view', 'portal.request', 'kiosk.use'])->pluck('id')->all()
                );
            }
            if (in_array('agent_routes.manage', $created, true) && ($head = Role::where('name', 'lab_head')->first())) {
                $head->permissions()->syncWithoutDetaching(Permission::where('name', 'agent_routes.manage')->pluck('id')->all());
            }

            MenuItem::firstOrCreate(['key' => 'agent_routes'], [
                'title_uz' => "Yo'nalishlar va agentlar", 'title_ru' => 'Направления и агенты', 'title_en' => 'Routes & agents',
                'icon' => 'route', 'route' => 'agent-routes', 'permission' => 'agent_routes.manage',
                'parent_id' => MenuItem::where('key', 'catalog')->value('id'), 'sort_order' => 8, 'is_active' => true,
            ]);
            MenuItem::firstOrCreate(['key' => 'portal_agent_routes'], [
                'title_uz' => "Yo'nalishlar", 'title_ru' => 'Направления', 'title_en' => 'Routes',
                'icon' => 'route', 'route' => 'agent-routes', 'permission' => 'portal.routes',
                'parent_id' => null, 'sort_order' => 5, 'is_active' => true,
            ]);
        });
    }
}
