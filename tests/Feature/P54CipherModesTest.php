<?php

namespace Tests\Feature;

use App\Models\ControlPlan;
use App\Models\ControlSample;
use App\Models\CustomerDepartment;
use App\Models\LabShift;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use App\Services\Ciphers\CipherModes;
use App\Services\Ciphers\Ciphers;
use App\Services\Control\ControlPlanImporter;
use App\Services\Control\ControlPlans;
use Carbon\Carbon;
use Database\Seeders\CipherModuleSeeder;
use Database\Seeders\ControlModuleSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleIntakeModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** [Paket 54] Shifr berish rejimlari: jadval bo'yicha oldindan, avtomatik; bo'lim sahifasi va yorliqlar */
class P54CipherModesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private User $analyst;
    private User $customer;
    private CustomerDepartment $dep;
    private int $lab;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:30')); // dushanba
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, SampleIntakeModuleSeeder::class, ControlModuleSeeder::class, CipherModuleSeeder::class]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->lab = DB::table('laboratories')->insertGetId(['code' => 'ZML', 'name_ru' => 'ЦЗЛ', 'name_uz' => 'ZML', 'name_en' => 'CL'] + $now);
        DB::table('laboratory_groups')->insert(['laboratory_id' => $this->lab, 'code' => 'FNG', 'name_uz' => 'FNG', 'name_ru' => 'FNG', 'name_en' => 'FNG', 'kind' => 'executor', 'is_active' => true] + $now);
        foreach ([['pH', "Vodorod ko'rsatkichi (pH)"], ['NaCN', 'Natriy sianid (NaCN)'], ['Au', 'Erigan oltin (Au)'], ['Ag', 'Erigan kumush (Ag)'], ['CNS', 'Tiosianat (CNS)']] as [$sym, $name]) {
            DB::table('elements')->insert(['symbol' => $sym, 'name_ru' => $name, 'name_uz' => $name, 'name_en' => $name, 'default_unit' => 'mg/l', 'is_active' => true] + $now);
        }
        $role = fn ($n) => Role::where('name', $n)->first()->id;
        $this->admin = User::factory()->create(['role_id' => $role('admin'), 'laboratory_id' => $this->lab]);
        $this->operator = User::factory()->create(['role_id' => $role('operator'), 'laboratory_id' => $this->lab]);
        $this->analyst = User::factory()->create(['role_id' => $role('analyst'), 'laboratory_id' => $this->lab]);
        $this->customer = User::factory()->create(['role_id' => $role('customer')]);
        LabShift::create(['name' => 'Kunduzgi', 'start_time' => '08:00', 'end_time' => '20:00', 'sort_order' => 1, 'is_active' => true]);
        LabShift::create(['name' => 'Tungi', 'start_time' => '20:00', 'end_time' => '08:00', 'sort_order' => 2, 'is_active' => true]);
        $this->dep = CustomerDepartment::create(['code' => 'S3', 'name' => 'Sianlash sexi', 'is_active' => true]);
        DB::table('customer_department_user')->insert(['customer_department_id' => $this->dep->id, 'user_id' => $this->customer->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function plan(): ControlPlan
    {
        $data = json_decode(file_get_contents(base_path('database/control_plans/fng_505.json')), true);

        return app(ControlPlanImporter::class)->import($data, ['department' => 'S3'])['plan'];
    }

    private function mode(?string $mode): void
    {
        DB::table('customer_departments')->where('id', $this->dep->id)->update(['cipher_mode' => $mode]);
    }

    public function test_seeder_and_modes_settings(): void
    {
        $this->assertTrue(MenuItem::where('key', 'portal_ciphers')->exists());
        $this->assertTrue($this->customer->fresh()->hasPermission('portal.ciphers'));
        $this->assertFalse($this->analyst->fresh()->hasPermission('portal.ciphers'));

        $modes = app(CipherModes::class);
        $this->assertSame('manual', $modes->modeFor($this->dep->id));

        // Umumiy rejim va bo'lim rejimi — faqat ciphers.manage
        $this->actingAs($this->operator)->putJson('/api/ciphers/modes', ['mode' => 'auto', 'days_ahead' => 1])->assertStatus(403);
        $this->actingAs($this->admin)->putJson('/api/ciphers/modes', ['mode' => 'auto', 'days_ahead' => 2, 'departments' => [$this->dep->id => 'schedule']])->assertOk();
        $this->assertSame('auto', app(Ciphers::class)->settings()['mode']);
        $this->assertSame('schedule', app(CipherModes::class)->modeFor($this->dep->id));

        // Yorliq sozlamasini saqlash rejimni o'chirib yubormaydi
        $this->actingAs($this->admin)->putJson('/api/ciphers/settings', ['page' => 'A4', 'cols' => 3, 'rows' => 8, 'label_w' => 60, 'label_h' => 30,
            'margin' => 8, 'gap' => 2, 'show_qr' => true, 'prefix' => 'S'])->assertOk();
        $s = app(Ciphers::class)->settings();
        $this->assertSame(['auto', 2, 3], [$s['mode'], $s['days_ahead'], $s['cols']]);

        // Bo'lim rejimi tozalansa — umumiy
        $this->actingAs($this->admin)->putJson('/api/ciphers/modes', ['mode' => 'auto', 'days_ahead' => 1, 'departments' => [$this->dep->id => null]])->assertOk();
        $this->assertSame('auto', app(CipherModes::class)->modeFor($this->dep->id));
    }

    public function test_schedule_mode_prepares_random_ciphers_and_receive_uses_them(): void
    {
        $plan = $this->plan();
        $modes = app(CipherModes::class);

        // Qo'lda rejimda hech narsa tayyorlanmaydi
        $this->assertSame(0, $modes->prepare(Carbon::parse('2026-12-07')));

        $this->mode('schedule');
        $n = $modes->prepare(Carbon::parse('2026-12-07'));
        $this->assertSame(120, $n, 'Dushanba: kunduzgi 60 + tungi 60 kutilayotgan namuna');
        $rows = ControlSample::where('control_plan_id', $plan->id)->whereDate('shift_date', '2026-12-07')->get();
        $this->assertTrue($rows->every(fn ($r) => (bool) preg_match('/^S261207-[ACDEFHJKMNPRTUVWXY3479]{4,5}$/', (string) $r->cipher_code)));
        $this->assertSame(120, $rows->pluck('cipher_code')->unique()->count());
        $this->assertSame(120, DB::table('cipher_batches')->where('source', 'plan')->where('shift_date', '2026-12-07')->value('quantity'));

        // Qayta chaqirish — takrorlamaydi; buyruq ham ishlaydi
        $this->assertSame(0, $modes->prepare(Carbon::parse('2026-12-07')));
        $this->artisan('lims:shifr-tayyorla', ['--date' => '2026-12-07'])->expectsOutputToContain('Berildi: 0')->assertSuccessful();

        // Rejadan qabul: namuna shifr bilan yaratiladi, shifr «ishlatilgan»
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:10'));
        $r8 = $rows->first(fn ($r) => $r->due_at->format('H:i') === '08:00');
        [$sample] = app(ControlPlans::class)->receive($plan, [$r8->id], $this->operator);
        $this->assertSame($r8->cipher_code, $sample->getAttributes()['customer_code']);
        $c = DB::table('cipher_codes')->where('code', $r8->cipher_code)->first();
        $this->assertSame(['used', $sample->id], [$c->status, (int) $c->sample_id]);

        // Smena navbatida shifr ko'rinadi (skaner bilan belgilash uchun)
        $board = $this->actingAs($this->operator)->getJson("/api/control-board/{$plan->id}?date=2026-12-07")->json();
        $this->assertNotNull(collect($board['slots'])->flatMap(fn ($s) => $s['items'])->firstWhere('id', $r8->id)['cipher']);

        // Bo'lim sahifasi: buyurtmachi o'z bo'limini, nuqtasi bilan ko'radi
        $day = $this->actingAs($this->customer)->getJson('/api/portal/ciphers?date=2026-12-07')->assertOk()->json();
        $this->assertSame($this->dep->id, $day['department_id']);
        $this->assertSame('schedule', $day['departments'][0]['mode']);
        $first = $day['slots'][0];
        $this->assertSame('08:00', $first['time']);
        $this->assertCount(8, $first['items']);
        $this->assertContains($first['items'][0]['label'], ['505-1', '505-2', '505-3', '505-4', '505-5', '505-6', '505-7', '505-8']);
        $this->assertContains('Ag', $first['items'][0]['elements']);
        $this->assertSame(1, collect($first['items'])->where('status', 'used')->count());

        // Tahlilchi — yo'q; boshqa bo'lim ko'rinmaydi
        $this->actingAs($this->analyst)->getJson('/api/portal/ciphers')->assertStatus(403);
        $other = CustomerDepartment::create(['code' => 'X', 'name' => 'Boshqa', 'is_active' => true]);
        $this->actingAs($this->customer)->getJson("/api/portal/ciphers?department_id={$other->id}&date=2026-12-07")->assertOk()
            ->assertJsonPath('department_id', $this->dep->id);

        // Yorliqlar so'ralgan tartibda; oddiy bo'limda nuqta yorliqda bor, maxfiy bo'limda — yo'q
        $codes = collect($first['items'])->pluck('code')->all();
        $labels = $this->getJson('/api/portal/ciphers/labels?codes=' . implode(',', $codes))->assertOk()->json('labels');
        $this->assertSame($codes, array_column($labels, 'code'));
        $this->assertStringContainsString('505-', $labels[0]['lines'][1]);
        $this->dep->forceFill(['is_confidential' => true])->save();
        $labels = $this->getJson('/api/portal/ciphers/labels?codes=' . $codes[0])->json('labels');
        $this->assertStringNotContainsString('505-', implode(' ', $labels[0]['lines']));
        $this->assertStringContainsString('07.12.2026 08:00', $labels[0]['lines'][1]);
        $this->postJson('/api/portal/ciphers/printed', ['codes' => $codes])->assertOk()->assertJsonPath('printed', 8);

        // Boshqa bo'lim shifrlari yorliqqa chiqmaydi
        $this->assertSame([], $this->actingAs($this->customer)->getJson('/api/portal/ciphers/labels?codes=NOPE')->json('labels'));
    }

    public function test_stale_ciphers_void_and_auto_mode(): void
    {
        $plan = $this->plan();
        $modes = app(CipherModes::class);
        $this->mode('schedule');
        $modes->prepare(Carbon::parse('2026-12-07'));

        // Smena tugadi, kelmaganlar — «kelmadi», shifrlari bekor
        Carbon::setTestNow(Carbon::parse('2026-12-07 21:30'));
        $engine = app(ControlPlans::class);
        $missed = $engine->closeMissed();
        $this->assertSame(60, $missed);
        $this->assertSame(60, $modes->voidStale());
        $this->assertSame(60, DB::table('cipher_codes')->where('status', 'free')->count(), 'Tungi smena shifrlari hali kutilmoqda');

        // Reja o'zgardi (qoida o'chirildi) — kutilayotgan yozuv o'chadi, shifri bekor
        $plan->rules()->update(['is_active' => false]);
        $engine->generate($plan, Carbon::parse('2026-12-07'), LabShift::where('name', 'Tungi')->first());
        $this->assertSame(0, DB::table('cipher_codes')->where('status', 'free')->count());

        // Avtomatik rejim: oldindan hech narsa yo'q, qabulda beriladi
        $plan->rules()->update(['is_active' => true]);
        $this->mode('auto');
        $this->assertSame(0, $modes->prepare(Carbon::parse('2026-12-08')));
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:10'));
        $engine->generate($plan, Carbon::parse('2026-12-08'), LabShift::where('name', 'Kunduzgi')->first());
        $row = ControlSample::where('control_plan_id', $plan->id)->where('due_at', Carbon::parse('2026-12-08 08:00'))->first();
        $this->assertNull($row->cipher_code);
        [$sample] = $engine->receive($plan, [$row->id], $this->operator);
        $code = $sample->getAttributes()['customer_code'];
        $this->assertMatchesRegularExpression('/^S261208-/', $code);
        $this->assertSame('auto', DB::table('cipher_batches')->where('id', DB::table('cipher_codes')->where('code', $code)->value('cipher_batch_id'))->value('source'));

        // Kiosk: avtomatik shifr; 3 kunda qabul qilinmasa — bekor
        $k = $modes->forKiosk($this->dep->id, "Sianlash · 505-1");
        $this->assertMatchesRegularExpression('/^S261208-/', $k);
        $this->mode('manual');
        $this->assertNull($modes->forKiosk($this->dep->id, 'x'));
        Carbon::setTestNow(Carbon::parse('2026-12-12 08:00'));
        $modes->voidStale();
        $this->assertSame('void', DB::table('cipher_codes')->where('code', $k)->value('status'));
        $this->assertSame('used', DB::table('cipher_codes')->where('code', $code)->value('status'));
    }
}
