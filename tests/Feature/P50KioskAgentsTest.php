<?php

namespace Tests\Feature;

use App\Models\CustomerDepartment;
use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SampleRequest;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AgentModuleSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\ReceivePointModuleSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleIntakeModuleSeeder;
use Database\Seeders\SampleRequestModuleSeeder;
use Database\Seeders\SampleTypeModuleSeeder;
use Database\Seeders\ScheduleModuleSeeder;
use Database\Seeders\SvodkaModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** [Paket 50] Yo'nalishlar (buyurtmachida), agent cheklovi, nusxalash, o'rinbosar; kiosk: tabel + PIN, buyurtma */
class P50KioskAgentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $head;
    private CustomerDepartment $dept;
    private CustomerDepartment $dept2;
    private int $lab;
    private int $g1;
    private int $g2;
    private int $pA;
    private int $pB;
    private int $pAu;
    private int $pS;
    private int $svodkaPoint;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 07:30'));
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, SampleIntakeModuleSeeder::class,
            SampleRequestModuleSeeder::class, SvodkaModuleSeeder::class, ScheduleModuleSeeder::class,
            SampleTypeModuleSeeder::class, ReceivePointModuleSeeder::class, AgentModuleSeeder::class]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->lab = DB::table('laboratories')->insertGetId(['code' => 'TL', 'name_ru' => 'ЦЗЛ', 'name_uz' => 'MZL', 'name_en' => 'CL'] + $now);
        DB::table('laboratory_groups')->update(['is_active' => false]);
        $g = fn ($code) => DB::table('laboratory_groups')->insertGetId(['laboratory_id' => $this->lab, 'code' => $code, 'name_uz' => $code, 'name_ru' => $code, 'name_en' => $code, 'kind' => 'executor', 'is_active' => true] + $now);
        $this->g1 = $g('FNG');
        $this->g2 = $g('SC');
        $role = fn ($n) => Role::where('name', $n)->first()->id;
        $this->admin = User::factory()->create(['name' => 'Admin', 'role_id' => $role('admin'), 'laboratory_id' => $this->lab]);
        $this->head = User::factory()->create(['name' => 'Bosh', 'role_id' => $role('lab_head'), 'laboratory_id' => $this->lab]);
        $this->dept = CustomerDepartment::create(['code' => 'S3', 'name' => '3-sex', 'is_active' => true]);
        $this->dept2 = CustomerDepartment::create(['code' => 'BIO', 'name' => 'Bioksidlash', 'is_active' => true]);
        $el = fn ($s) => DB::table('elements')->insertGetId(['symbol' => $s, 'name_ru' => $s, 'name_uz' => $s, 'name_en' => $s, 'default_unit' => 'mg/l', 'is_active' => true] + $now);
        $au = $el('Au');
        $s = $el('S');
        $this->pA = $this->point('A xona', [$this->g1]);
        $this->pB = $this->point('B xona', [$this->g2]);
        $this->pAu = $this->profile('AU', [$this->g1], $au);
        $this->pS = $this->profile('S', [$this->g2], $s);
        $sec = DB::table('svodka_sections')->insertGetId(['customer_department_id' => $this->dept->id, 'title' => 'B', 'sort_order' => 1] + $now);
        $this->svodkaPoint = DB::table('svodka_points')->insertGetId(['customer_department_id' => $this->dept->id, 'section_id' => $sec, 'name' => '605-1-9 maxfiy', 'sort_order' => 1] + $now);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function point(string $name, array $groups): int
    {
        return (int) $this->actingAs($this->admin)->postJson('/api/receive-points', [
            'name_uz' => $name, 'name_ru' => $name, 'name_en' => $name, 'laboratory_id' => $this->lab, 'group_ids' => $groups,
        ])->assertCreated()->json('id');
    }

    private function profile(string $code, array $groups, int $el): int
    {
        return (int) $this->actingAs($this->admin)->postJson('/api/test-profiles', [
            'code' => $code, 'name_ru' => $code, 'name_uz' => $code, 'name_en' => $code, 'laboratory_id' => $this->lab,
            'element_ids' => [$el], 'group_ids' => $groups, 'is_active' => true,
        ])->assertCreated()->json('id');
    }

    private function agent(string $name, string $tabel, array $depts, string $pin = '1234'): User
    {
        $u = User::factory()->create(['name' => $name, 'role_id' => Role::where('name', 'agent')->first()->id, 'employee_number' => $tabel]);
        DB::table('users')->where('id', $u->id)->update(['kiosk_pin' => Hash::make($pin)]);
        foreach ($depts as $d) {
            DB::table('customer_department_user')->insert(['customer_department_id' => $d, 'user_id' => $u->id]);
        }

        return $u->fresh();
    }

    private function route(string $title, int $profile, array $extra = [], ?User $as = null): int
    {
        return (int) $this->actingAs($as ?? $this->head)->postJson('/api/portal/agent-routes/routes', array_merge([
            'customer_department_id' => $this->dept->id, 'title' => $title, 'test_profile_id' => $profile,
        ], $extra))->assertCreated()->json('id');
    }

    /** Kioskka kirish; muvaffaqiyatli bo'lsa keyingi so'rovlar shu agent nomidan */
    private function kiosk(string $tabel, string $pin = '1234')
    {
        $this->app['auth']->forgetGuards();
        $res = $this->postJson('/api/portal/kiosk/login', ['employee_number' => $tabel, 'pin' => $pin]);
        if ($res->status() === 200) {
            $this->actingAs(User::where('employee_number', $tabel)->first());
        }

        return $res;
    }

    public function test_seeder_permissions_role_and_menu(): void
    {
        $agent = Role::where('name', 'agent')->first();
        $this->assertEqualsCanonicalizing(['portal.view', 'portal.request', 'kiosk.use'], $agent->permissions->pluck('name')->all());
        $this->assertTrue(Role::where('name', 'lab_head')->first()->permissions->contains('name', 'agent_routes.manage'));
        $this->assertTrue(MenuItem::where('key', 'agent_routes')->exists());
        $this->assertTrue(MenuItem::where('key', 'portal_agent_routes')->exists());
        $this->assertTrue(Permission::where('name', 'portal.routes')->exists());
    }

    public function test_routes_lab_and_customer_manager_svodka_privacy(): void
    {
        // laboratoriya: spravochnik nuqtasini yozmaydi va ko'rmaydi
        $id = $this->route('605-1-9 · 3-konteyner', $this->pAu, ['svodka_point_id' => $this->svodkaPoint, 'container_no' => '3']);
        $this->assertNull(DB::table('department_routes')->where('id', $id)->value('svodka_point_id'));
        $show = $this->getJson("/api/portal/agent-routes/departments/{$this->dept->id}")->assertOk();
        $this->assertArrayNotHasKey('svodka_point_id', $show->json('routes.0'));
        $this->assertSame([], $show->json('svodka_points'));
        $this->assertSame($this->pA, $show->json('routes.0.effective_point.id'));

        // buyurtmachi mas'uli: faqat o'z bo'limi, spravochnik nuqtasi bilan
        $mgr = User::factory()->create(['role_id' => Role::where('name', 'customer')->first()->id]);
        DB::table('customer_department_user')->insert(['customer_department_id' => $this->dept->id, 'user_id' => $mgr->id]);
        $this->actingAs($mgr)->getJson('/api/portal/agent-routes/context')->assertForbidden();
        $role = Role::where('name', 'customer')->first();
        $role->permissions()->syncWithoutDetaching(Permission::where('name', 'portal.routes')->pluck('id')->all());
        $mgr = $mgr->fresh();
        $ctx = $this->actingAs($mgr)->getJson('/api/portal/agent-routes/context')->assertOk();
        $this->assertSame([$this->dept->id], array_column($ctx->json('departments'), 'id'));
        $this->assertTrue($ctx->json('sees_svodka'));
        $this->putJson("/api/portal/agent-routes/routes/$id", ['title' => '605-1-9', 'test_profile_id' => $this->pAu, 'svodka_point_id' => $this->svodkaPoint])->assertOk();
        $this->assertSame($this->svodkaPoint, (int) DB::table('department_routes')->where('id', $id)->value('svodka_point_id'));
        $this->getJson("/api/portal/agent-routes/departments/{$this->dept2->id}")->assertForbidden();
        $this->postJson('/api/portal/agent-routes/routes', ['customer_department_id' => $this->dept2->id, 'title' => 'X', 'test_profile_id' => $this->pAu])->assertForbidden();

        // laboratoriya tahrirlasa — spravochnik nuqtasi saqlanib qoladi
        $this->actingAs($this->head)->putJson("/api/portal/agent-routes/routes/$id", ['title' => '605-1-9 (yangi)', 'test_profile_id' => $this->pAu])->assertOk();
        $this->assertSame($this->svodkaPoint, (int) DB::table('department_routes')->where('id', $id)->value('svodka_point_id'));

        // nusxalash: spravochnik nuqtasisiz, nomi takrorlanmaydi
        $this->postJson('/api/portal/agent-routes/copy-routes', ['from_department_id' => $this->dept->id, 'to_department_id' => $this->dept2->id])->assertJson(['copied' => 1]);
        $this->postJson('/api/portal/agent-routes/copy-routes', ['from_department_id' => $this->dept->id, 'to_department_id' => $this->dept2->id])->assertJson(['copied' => 0]);
        $this->assertNull(DB::table('department_routes')->where('customer_department_id', $this->dept2->id)->value('svodka_point_id'));
    }

    public function test_limits_copy_and_substitute(): void
    {
        $r1 = $this->route('605-1-9', $this->pAu);
        $r2 = $this->route('605-1-10', $this->pAu);
        $r3 = $this->route('DP', $this->pS);
        $a = $this->agent('Agent A', 'T100', [$this->dept->id]);
        $b = $this->agent('Agent B', 'T200', [$this->dept->id]);
        $c = $this->agent('Agent C', 'T300', [$this->dept2->id]);

        $this->actingAs($this->head)->putJson("/api/portal/agent-routes/agents/{$a->id}/limits", ['department_id' => $this->dept->id, 'route_ids' => [$r1, $r3]])->assertOk();
        $this->putJson("/api/portal/agent-routes/agents/{$c->id}/limits", ['department_id' => $this->dept->id, 'route_ids' => [$r1]])->assertStatus(422); // C bu bo'lim agenti emas
        $show = $this->getJson("/api/portal/agent-routes/departments/{$this->dept->id}")->json();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($show['agents'], 'id'));
        $this->assertEqualsCanonicalizing([$r1, $r3], collect($show['agents'])->firstWhere('id', $a->id)['limits']);

        $ids = fn ($ctx) => collect($ctx['departments'])->flatMap(fn ($d) => array_column($d['routes'], 'id'))->sort()->values()->all();
        $this->assertSame([$r1, $r3], $ids($this->kiosk('T100')->assertOk()->json()));
        $this->assertSame([$r1, $r2, $r3], $ids($this->kiosk('T200')->assertOk()->json()));

        // nusxalash A → B
        $this->actingAs($this->head)->postJson("/api/portal/agent-routes/agents/{$b->id}/copy-limits", ['department_id' => $this->dept->id, 'from_user_id' => $a->id])->assertOk();
        $this->assertSame([$r1, $r3], $ids($this->kiosk('T200')->json()));
        // cheklovni olib tashlash — hammasi
        $this->actingAs($this->head)->putJson("/api/portal/agent-routes/agents/{$b->id}/limits", ['department_id' => $this->dept->id, 'route_ids' => []])->assertOk();

        // o'rinbosar: C bugun A o'rniga — A ning bo'limi va cheklovi, «nomidan»
        $this->assertSame([], $this->kiosk('T300')->json('departments'));
        $sub = $this->actingAs($this->head)->postJson('/api/portal/agent-routes/substitutes', [
            'absent_user_id' => $a->id, 'substitute_user_id' => $c->id, 'date_from' => '2026-12-09', 'date_to' => '2026-12-12',
        ])->assertCreated()->json('id');
        $ctx = $this->kiosk('T300')->json();
        $this->assertSame([$r1, $r3], $ids($ctx));
        $this->assertSame('Agent A', $ctx['departments'][0]['via']);
        Carbon::setTestNow(Carbon::parse('2026-12-13 08:00'));
        $this->assertSame([], $this->kiosk('T300')->json('departments'));
        Carbon::setTestNow(Carbon::parse('2026-12-10 07:30'));
        $this->actingAs($this->head)->deleteJson("/api/portal/agent-routes/substitutes/$sub")->assertOk();
        $this->assertSame([], $this->kiosk('T300')->json('departments'));
    }

    public function test_kiosk_login_lockout_and_submit(): void
    {
        $r1 = $this->route('605-1-9', $this->pAu, ['default_code' => '605-1-9', 'container_no' => '3']);
        $r2 = $this->route('DP', $this->pS);
        $other = $this->actingAs($this->head)->postJson('/api/portal/agent-routes/routes', ['customer_department_id' => $this->dept2->id, 'title' => 'BIO', 'test_profile_id' => $this->pS])->json('id');
        $a = $this->agent('Agent A', 'T100', [$this->dept->id]);
        $plain = User::factory()->create(['role_id' => Role::where('name', 'customer')->first()->id, 'employee_number' => 'T900']);
        DB::table('users')->where('id', $plain->id)->update(['kiosk_pin' => Hash::make('1234')]);

        $this->kiosk('T100', '9999')->assertStatus(422)->assertJsonValidationErrors('pin');
        $this->kiosk('T900')->assertStatus(422); // kiosk huquqi yo'q
        for ($i = 0; $i < 4; $i++) {
            $this->kiosk('T100', '0000');
        }
        $this->kiosk('T100')->assertStatus(422); // 5 xato — qulf
        \Illuminate\Support\Facades\RateLimiter::clear('kiosk-login:t100');

        $ctx = $this->kiosk('T100')->assertOk()->json();
        $this->assertSame('Agent A', $ctx['user']['name']);
        $this->assertSame('A xona', collect($ctx['departments'][0]['routes'])->firstWhere('id', $r1)['effective_point']['name_uz']);

        // ruxsat etilmagan yo'nalish
        $this->postJson('/api/portal/kiosk/submit', ['department_id' => $this->dept->id, 'items' => [['route_id' => $other]]])->assertStatus(422);
        // portal devori: kiosk agenti laboratoriya API'siga kira olmaydi
        $this->getJson('/api/samples')->assertForbidden();

        $res = $this->postJson('/api/portal/kiosk/submit', ['department_id' => $this->dept->id, 'items' => [
            ['route_id' => $r1], ['route_id' => $r2, 'customer_code' => 'DP-08'],
        ]])->assertOk()->json('requests');
        $this->assertCount(2, $res);
        $byPoint = collect($res)->keyBy(fn ($r) => $r['receive_point']['name_uz']);
        $this->assertSame(['605-1-9'], $byPoint['A xona']['codes']);
        $this->assertSame(['DP-08'], $byPoint['B xona']['codes']);

        $reqs = SampleRequest::with('items')->orderBy('id')->get();
        $this->assertSame(['kiosk'], $reqs->pluck('origin')->unique()->values()->all());
        $this->assertSame(['submitted'], $reqs->pluck('status')->unique()->values()->all());
        $this->assertSame('Agent A', $reqs[0]->contact_name);
        $this->assertSame('Konteyner: 3', $reqs->firstWhere('receive_point_id', $this->pA)->items[0]->notes);

        // laboratoriya ko'radi
        $list = $this->actingAs($this->head)->getJson('/api/sample-requests?tab=waiting')->json('data');
        $this->assertCount(2, $list);

        // [P54] Avtomatik shifr: agent kod yozmaydi — tizim beradi, kiosk yorliqni chop etadi
        DB::table('customer_departments')->where('id', $this->dept->id)->update(['cipher_mode' => 'auto']);
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $this->assertTrue($this->kiosk('T100')->assertOk()->json('departments.0.cipher_auto'));
        $res = $this->postJson('/api/portal/kiosk/submit', ['department_id' => $this->dept->id, 'items' => [['route_id' => $r2]]])->assertOk()->json();
        $this->assertCount(1, $res['ciphers']);
        $this->assertSame($res['ciphers'], $res['requests'][0]['codes']);
        $this->assertSame('DP', DB::table('cipher_codes')->where('code', $res['ciphers'][0])->value('label'));
        $this->getJson('/api/portal/ciphers/labels?codes=' . $res['ciphers'][0])->assertOk()->assertJsonCount(1, 'labels');
    }
}
