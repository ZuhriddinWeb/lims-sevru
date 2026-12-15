<?php

namespace Tests\Feature;

use App\Models\CustomerDepartment;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\SampleRequest;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\ReceivePointModuleSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleIntakeModuleSeeder;
use Database\Seeders\SampleRequestModuleSeeder;
use Database\Seeders\ScheduleModuleSeeder;
use Database\Seeders\SvodkaModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** [Paket 49] Qabul nuqtalari (ko'p guruhli), buyurtmaga nuqta, nuqta bo'yicha ko'rinish, uzatish; foydalanuvchi profili */
class P49ReceivePointsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private CustomerDepartment $dept;
    private int $lab;
    private int $lab2;
    private int $au;
    private int $ss;
    private int $cu;
    private int $g1;
    private int $g2;
    private int $g3;
    private int $gOther;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 06:00'));
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, SampleIntakeModuleSeeder::class,
            SampleRequestModuleSeeder::class, SvodkaModuleSeeder::class, ScheduleModuleSeeder::class, ReceivePointModuleSeeder::class]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->lab = DB::table('laboratories')->insertGetId(['code' => 'TL', 'name_ru' => 'ЦЗЛ', 'name_uz' => 'MZL', 'name_en' => 'CL'] + $now);
        $this->lab2 = DB::table('laboratories')->insertGetId(['code' => 'TL2', 'name_ru' => 'Б', 'name_uz' => 'B', 'name_en' => 'B'] + $now);
        DB::table('laboratory_groups')->update(['is_active' => false]);
        $g = fn ($code, $lab) => DB::table('laboratory_groups')->insertGetId(['laboratory_id' => $lab, 'code' => $code, 'name_uz' => $code, 'name_ru' => $code, 'name_en' => $code, 'kind' => 'executor', 'is_active' => true] + $now);
        $this->g1 = $g('FNG', $this->lab);
        $this->g2 = $g('FAZA', $this->lab);
        $this->g3 = $g('NTG', $this->lab);
        $this->gOther = $g('BOSHQA', $this->lab2);

        $role = fn ($n) => Role::where('name', $n)->first()->id;
        $this->admin = User::factory()->create(['name' => 'Admin', 'role_id' => $role('admin'), 'laboratory_id' => $this->lab]);
        $this->customer = User::factory()->create(['name' => 'OTK vakil', 'role_id' => $role('customer')]);
        $this->dept = CustomerDepartment::create(['code' => 'OTK', 'name' => 'OTK', 'is_active' => true]);
        DB::table('customer_department_user')->insert(['customer_department_id' => $this->dept->id, 'user_id' => $this->customer->id]);
        $el = fn ($s) => DB::table('elements')->insertGetId(['symbol' => $s, 'name_ru' => $s, 'name_uz' => $s, 'name_en' => $s, 'default_unit' => 'mg/l', 'is_active' => true] + $now);
        $this->au = $el('Au');
        $this->ss = $el('S');
        $this->cu = $el('Cu');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function profile(string $code, array $groupIds, int $element): int
    {
        return (int) $this->actingAs($this->admin)->postJson('/api/test-profiles', [
            'code' => $code, 'name_ru' => $code, 'name_uz' => $code, 'name_en' => $code, 'laboratory_id' => $this->lab,
            'element_ids' => [$element], 'group_ids' => $groupIds, 'is_active' => true,
        ])->assertCreated()->json('id');
    }

    private function point(string $name, array $groups, array $extra = []): int
    {
        return (int) $this->actingAs($this->admin)->postJson('/api/receive-points', array_merge([
            'name_uz' => $name, 'name_ru' => $name, 'name_en' => $name, 'laboratory_id' => $this->lab,
            'building' => 'BIOX', 'room' => '2', 'group_ids' => $groups,
        ], $extra))->assertCreated()->json('id');
    }

    /** 3 guruhga bo'lingan buyurtma: g1, g2 — A nuqtada; g3 — B nuqtada */
    private array $profiles = [];

    private function submitSplit(): array
    {
        [$p1, $p2, $p3] = $this->profiles = $this->profiles ?: [
            $this->profile('AU', [$this->g1], $this->au),
            $this->profile('S', [$this->g2], $this->ss),
            $this->profile('CU', [$this->g3], $this->cu),
        ];
        $this->actingAs($this->customer)->postJson('/api/portal/requests', [
            'department_id' => $this->dept->id, 'contact_name' => 'Rahimov A.', 'submit' => true,
            'items' => [
                ['customer_code' => '605-1', 'test_profile_id' => $p1, 'element_ids' => [$this->au]],
                ['customer_code' => '605-1', 'test_profile_id' => $p2, 'element_ids' => [$this->ss]],
                ['customer_code' => '605-2', 'test_profile_id' => $p3, 'element_ids' => [$this->cu]],
            ],
        ])->assertSuccessful();

        return SampleRequest::orderBy('id')->get()->all();
    }

    public function test_point_serves_several_groups_and_menu(): void
    {
        $this->assertTrue(MenuItem::where('key', 'receive_points')->exists());
        $id = $this->point("BIOX binosi, 2-xona", [$this->g2, $this->g1]);
        $row = collect($this->actingAs($this->admin)->getJson('/api/receive-points?all=1')->json())->firstWhere('id', $id);
        $this->assertSame([$this->g2, $this->g1], array_column($row['groups'], 'id'));
        $this->assertSame('BIOX_BINOSI_2_XONA', $row['code']);

        $this->postJson('/api/receive-points', ['name_uz' => 'X', 'name_ru' => 'X', 'name_en' => 'X', 'laboratory_id' => $this->lab, 'group_ids' => [$this->gOther]])
            ->assertStatus(422)->assertJsonValidationErrors('group_ids');
        // guruh bo'yicha filtr
        $this->assertSame([$id], array_column($this->getJson("/api/receive-points?all=1&laboratory_group_id={$this->g1}")->json(), 'id'));
    }

    public function test_submitted_request_gets_group_default_point_and_customer_sees_it(): void
    {
        $a = $this->point('A xona', [$this->g1, $this->g2]);
        $b = $this->point('B xona', [$this->g3]);
        [$r1, $r2, $r3] = $this->submitSplit();
        $this->assertSame([$a, $a, $b], [(int) $r1->receive_point_id, (int) $r2->receive_point_id, (int) $r3->receive_point_id]);

        $list = $this->actingAs($this->customer)->getJson('/api/portal/requests')->assertOk()->json('data');
        $mine = collect($list)->firstWhere('id', $r3->id);
        $this->assertSame('B xona', $mine['receive_point']['name_uz']);

        // nofaol nuqta tanlanmaydi; guruhga nuqta bo'lmasa — bo'sh
        DB::table('receive_points')->update(['is_active' => false]);
        DB::table('sample_requests')->delete();
        DB::table('sample_request_items')->delete();
        [$x] = $this->submitSplit();
        $this->assertNull($x->receive_point_id);
    }

    public function test_point_staff_visibility_filter_and_move(): void
    {
        $a = $this->point('A xona', [$this->g1, $this->g2]);
        $b = $this->point('B xona', [$this->g3]);
        [$r1, $r2, $r3] = $this->submitSplit();
        $op = fn (array $x) => User::factory()->create(array_merge(['role_id' => Role::where('name', 'operator')->first()->id, 'laboratory_id' => $this->lab], $x));

        // g3 xodimi, ish joyi yo'q — faqat o'z guruhi
        $plain = $op(['laboratory_group_id' => $this->g3]);
        $this->assertSame([$r3->id], array_column($this->actingAs($plain)->getJson('/api/sample-requests?tab=waiting')->json('data'), 'id'));
        // g3 xodimi, ish joyi A — o'z guruhi + A nuqtadagi buyurtmalar
        $atA = $op(['laboratory_group_id' => $this->g3, 'receive_point_id' => $a]);
        $ids = array_column($this->actingAs($atA)->getJson('/api/sample-requests?tab=waiting')->json('data'), 'id');
        sort($ids);
        $this->assertSame([$r1->id, $r2->id, $r3->id], $ids);
        $this->assertSame([$r1->id, $r2->id], array_column($this->getJson('/api/sample-requests?tab=waiting&point_id=mine')->json('data'), 'id'));
        $opt = $this->getJson('/api/sample-requests/options')->json();
        $this->assertSame($a, $opt['my_point']['id']);
        $this->assertCount(2, $opt['points']);

        // uzatish: sabab majburiy; tarix saqlanadi
        $this->postJson("/api/sample-requests/{$r1->id}/move-point", ['receive_point_id' => $b, 'reason' => 'x'])->assertStatus(422);
        $this->postJson("/api/sample-requests/{$r1->id}/move-point", ['receive_point_id' => $a, 'reason' => 'Shu yerda'])->assertStatus(422);
        $res = $this->postJson("/api/sample-requests/{$r1->id}/move-point", ['receive_point_id' => $b, 'reason' => "Fe tahlili B xonada"])->assertOk();
        $this->assertSame($b, $res->json('receive_point_id'));
        $this->assertSame('A xona', $res->json('point_moves.0.from.name_uz'));
        $this->assertSame("Fe tahlili B xonada", $res->json('point_moves.0.reason'));
        $this->assertTrue($res->json('can.move_point'));
        // uzatilgan buyurtma A nuqta xodimidan (boshqa guruh) ketdi; B nuqtada — ikkalasi
        $this->assertSame([$r2->id, $r3->id], array_column($this->getJson('/api/sample-requests?tab=waiting')->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$r1->id, $r3->id], array_column($this->actingAs($this->admin)->getJson("/api/sample-requests?tab=waiting&point_id=$b")->json('data'), 'id'));
        $this->assertSame([$r2->id], array_column($this->getJson("/api/sample-requests?tab=waiting&point_id=$a")->json('data'), 'id'));

        // ko'ra olmaydigan buyurtmani uzatib bo'lmaydi
        $this->actingAs($plain)->postJson("/api/sample-requests/{$r2->id}/move-point", ['receive_point_id' => $b, 'reason' => 'Boshqa joy'])->assertNotFound();

        // ishlatilgan nuqta o'chmaydi
        $this->actingAs($this->admin)->deleteJson("/api/receive-points/$a")->assertStatus(422);
    }

    public function test_user_profile_employee_number_pin_and_photo(): void
    {
        Storage::fake('local');
        $a = $this->point('A xona', [$this->g1]);
        $base = ['name' => 'Shamsiyev', 'username' => 'shams', 'password' => 'secret1', 'role_id' => Role::where('name', 'operator')->first()->id];
        $u = $this->actingAs($this->admin)->postJson('/api/users', $base + ['employee_number' => ' 01234 ', 'receive_point_id' => $a, 'kiosk_pin' => '4821'])
            ->assertCreated();
        $id = $u->json('id');
        $this->assertSame('01234', $u->json('employee_number'));
        $this->assertTrue($u->json('has_kiosk_pin'));
        $this->assertArrayNotHasKey('kiosk_pin', $u->json());
        $this->assertSame($a, $u->json('receive_point.id'));
        $this->assertTrue(Hash::check('4821', DB::table('users')->where('id', $id)->value('kiosk_pin')));

        // tabel takrorlanmaydi; PIN 4–6 raqam
        $this->postJson('/api/users', array_merge($base, ['username' => 'b', 'employee_number' => '01234']))->assertStatus(422)->assertJsonValidationErrors('employee_number');
        $this->putJson("/api/users/$id", ['name' => 'Shamsiyev', 'username' => 'shams', 'kiosk_pin' => '12'])->assertStatus(422)->assertJsonValidationErrors('kiosk_pin');
        // PIN yuborilmasa — o'zgarmaydi; tozalash
        $this->putJson("/api/users/$id", ['name' => 'Shamsiyev', 'username' => 'shams', 'employee_number' => '01234'])->assertOk()->assertJson(['has_kiosk_pin' => true]);
        $this->putJson("/api/users/$id", ['name' => 'Shamsiyev', 'username' => 'shams', 'kiosk_pin_clear' => true])->assertOk()->assertJson(['has_kiosk_pin' => false]);

        // foto
        $up = $this->postJson("/api/users/$id/photo", ['photo' => UploadedFile::fake()->createWithContent('me.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))])->assertOk();
        $url = $up->json('photo_url');
        $this->assertStringStartsWith("/api/users/$id/photo?v=", $url);
        $this->get($url)->assertOk();
        $this->postJson("/api/users/$id/photo", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);
        $this->deleteJson("/api/users/$id/photo")->assertOk();
        $this->get("/api/users/$id/photo")->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles('user-photos'));

        // o'z profili: /api/me — tabel va ish joyi
        $me = User::find($id);
        $this->actingAs($me)->getJson('/api/me')->assertOk()->assertJson(['user' => ['employee_number' => '01234', 'receive_point' => ['id' => $a]]]);
    }
}
