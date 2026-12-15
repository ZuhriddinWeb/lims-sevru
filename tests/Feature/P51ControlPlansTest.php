<?php

namespace Tests\Feature;

use App\Models\ControlPlan;
use App\Models\ControlSample;
use App\Models\CustomerDepartment;
use App\Models\LabShift;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use App\Models\WorksheetTemplate;
use App\Services\Control\ControlPlanImporter;
use App\Services\Control\ControlPlans;
use App\Services\Samples\SampleRequests;
use Carbon\Carbon;
use Database\Seeders\ControlModuleSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleIntakeModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** [Paket 51] Nazorat rejasi: smena namunalari, seriya bilan qabul, smenalik ishchi varaq zanjiri, JSON import */
class P51ControlPlansTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private int $lab;
    private int $group;
    private array $el = [];
    private LabShift $day;
    private LabShift $night;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:30')); // dushanba
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, SampleIntakeModuleSeeder::class, ControlModuleSeeder::class]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->lab = DB::table('laboratories')->insertGetId(['code' => 'ZML', 'name_ru' => 'ЦЗЛ', 'name_uz' => 'ZML', 'name_en' => 'CL'] + $now);
        $this->group = DB::table('laboratory_groups')->insertGetId(['laboratory_id' => $this->lab, 'code' => 'FNG', 'name_uz' => 'FNG', 'name_ru' => 'FNG', 'name_en' => 'FNG', 'kind' => 'executor', 'is_active' => true] + $now);
        foreach ([['pH', "Vodorod ko'rsatkichi (pH)", 'pH'], ['NaCN', 'Natriy sianid (NaCN)', 'mg/l'], ['Au', 'Erigan oltin (Au)', 'mg/l'],
            ['Ag', 'Erigan kumush (Ag)', 'mg/l'], ['Au', 'Oltin ekstraksiyasi', 'mg/l'], ['CNS', 'Tiosianat (CNS)', 'mg/l'],
            ['Fe²⁺', 'Temir (Fe²⁺)', 'g/l'], ['Fe³⁺', 'Temir (Fe³⁺)', 'g/l']] as [$sym, $name, $unit]) {
            $this->el[$name] = DB::table('elements')->insertGetId(['symbol' => $sym, 'name_ru' => $name, 'name_uz' => $name, 'name_en' => $name, 'default_unit' => $unit, 'is_active' => true] + $now);
        }
        $role = fn ($n) => Role::where('name', $n)->first()->id;
        $this->admin = User::factory()->create(['role_id' => $role('admin'), 'laboratory_id' => $this->lab]);
        $this->operator = User::factory()->create(['role_id' => $role('operator'), 'laboratory_id' => $this->lab, 'laboratory_group_id' => $this->group]);
        $this->day = LabShift::create(['name' => 'Kunduzgi', 'start_time' => '08:00', 'end_time' => '20:00', 'sort_order' => 1, 'is_active' => true]);
        $this->night = LabShift::create(['name' => 'Tungi', 'start_time' => '20:00', 'end_time' => '08:00', 'sort_order' => 2, 'is_active' => true]);
        CustomerDepartment::create(['code' => 'S3', 'name' => 'Sianlash sexi', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function importFng505(): ControlPlan
    {
        $data = json_decode(file_get_contents(base_path('database/control_plans/fng_505.json')), true);
        ['plan' => $plan, 'report' => $r] = app(ControlPlanImporter::class)->import($data, ['department' => 'S3']);
        $this->assertSame([], $r['errors']);
        $this->assertSame([], $r['missing_elements'], 'FNG namunasidagi elementlar topilishi kerak');
        $this->assertNotNull($plan);

        return $plan;
    }

    public function test_fng_505_import_and_shift_generation(): void
    {
        $plan = $this->importFng505();
        $this->assertSame($this->group, $plan->laboratory_group_id);
        $this->assertSame(8, $plan->points()->count());
        $this->assertSame(4, $plan->rules()->count());
        $this->assertTrue((bool) $plan->rules()->where('title', 'like', 'Rodanid%')->value('is_active'), 'SCN — dushanba, chorshanba, juma 08:00 (javob keldi)');

        // Qayta import — takrorlanmaydi
        $this->importFng505();
        $this->assertSame(1, ControlPlan::count());
        $this->assertSame(8, $plan->points()->count());

        // Dushanba kunduzgi smena 08:00–20:00: 08,12,16 — 8 nuqta (24); qolgan 9 soat — 4 nuqta (36) = 60
        $svc = app(ControlPlans::class);
        $svc->generate($plan, Carbon::parse('2026-12-07'), $this->day);
        $rows = ControlSample::where('control_plan_id', $plan->id)->get();
        $this->assertCount(60, $rows);
        $at8 = $rows->filter(fn ($r) => $r->due_at->format('H:i') === '08:00');
        $this->assertCount(8, $at8);
        $ag = $this->el['Erigan kumush (Ag)'];
        $this->assertTrue($at8->every(fn ($r) => in_array($ag, $r->element_ids, true)), 'Dushanba 08:00 — Ag qo\'shiladi');
        $this->assertFalse($rows->filter(fn ($r) => $r->due_at->format('H:i') === '12:00')->contains(fn ($r) => in_array($ag, $r->element_ids, true)));

        // Qayta generatsiya — idempotent
        $this->assertSame(0, $svc->generate($plan, Carbon::parse('2026-12-07'), $this->day));

        // Tungi smena (yarim tundan o'tadi): 20,00,04 — 24; 21,22,23,01,02,03,05,06,07 — 36
        $svc->generate($plan, Carbon::parse('2026-12-07'), $this->night);
        $this->assertSame(120, ControlSample::where('control_plan_id', $plan->id)->count());
        $this->assertSame(8, ControlSample::where('control_plan_id', $plan->id)->where('due_at', Carbon::parse('2026-12-08 04:00'))->count());

        // Seshanba — Ag yo'q
        $svc->generate($plan, Carbon::parse('2026-12-08'), $this->day);
        $tue = ControlSample::where('control_plan_id', $plan->id)->where('due_at', Carbon::parse('2026-12-08 08:00'))->get();
        $this->assertCount(8, $tue);
        $this->assertFalse($tue->contains(fn ($r) => in_array($ag, $r->element_ids, true)));

        // shiftAt: 07:30 — oldingi kunning tungi smenasi
        [$d, $s] = ControlPlans::shiftAt(Carbon::parse('2026-12-07 07:30'));
        $this->assertSame('2026-12-06', $d->toDateString());
        $this->assertSame($this->night->id, $s->id);
    }

    public function test_receive_series_creates_samples_and_shift_worksheet_chain(): void
    {
        $plan = $this->importFng505();
        $tpl = WorksheetTemplate::create(['code' => '505-SM', 'name_uz' => '505 smena', 'default_rows' => 1, 'max_samples' => 5, 'is_active' => true]);
        foreach (['pH', 'NaCN', 'Au'] as $i => $k) {
            $tpl->columns()->create(['scope' => 'summary', 'key' => strtolower($k), 'type' => 'input', 'label_uz' => $k, 'sort_order' => $i,
                'element_id' => $this->el[['pH' => "Vodorod ko'rsatkichi (pH)", 'NaCN' => 'Natriy sianid (NaCN)', 'Au' => 'Erigan oltin (Au)'][$k]]]);
        }
        $plan->update(['worksheet_template_id' => $tpl->id]);

        Carbon::setTestNow(Carbon::parse('2026-12-07 08:20'));
        $board = $this->actingAs($this->operator)->getJson("/api/control-board/{$plan->id}?date=2026-12-07&shift_id={$this->day->id}")->assertOk()->json();
        $this->assertSame(60, $board['counts']['expected']);
        $slot8 = collect($board['slots'])->firstWhere('time', '08:00');
        $this->assertCount(8, $slot8['items']);
        $this->assertContains('Ag', $slot8['items'][0]['elements']);

        $ids = collect($slot8['items'])->pluck('id')->all();
        $res = $this->postJson("/api/control-board/{$plan->id}/receive?date=2026-12-07&shift_id={$this->day->id}", ['ids' => $ids])->assertOk()->json();
        $this->assertSame(8, $res['received']);
        $samples = Sample::whereIn('id', ControlSample::whereIn('id', $ids)->pluck('sample_id'))->get();
        $this->assertCount(8, $samples);
        $s1 = $samples->firstWhere('sample_number', '505-1');
        $this->assertSame($this->group, (int) $s1->assigned_group_id);
        $this->assertSame('assigned', $s1->status);
        $this->assertSame(5, $s1->sampleElements()->count()); // pH, NaCN, Au, Ag, SCN (dushanba 08:00)
        $this->assertStringStartsWith('PR-202612-', $s1->code);

        // Varaq zanjiri: 8 proba, varaqqa 5 tadan — 2 varaq (5 + 3)
        $this->assertCount(2, $res['board']['sheets']);
        $sheets = DB::table('control_shift_sheets')->orderBy('seq')->pluck('worksheet_id');
        $this->assertSame(5, DB::table('worksheet_samples')->where('worksheet_id', $sheets[0])->count());
        $this->assertSame(3, DB::table('worksheet_samples')->where('worksheet_id', $sheets[1])->count());

        // Keyingi soat: 4 proba — avval 2-varaqdagi 2 bo'sh joy, keyin 3-varaq
        $slot9 = collect($res['board']['slots'])->firstWhere('time', '09:00');
        $res2 = $this->postJson("/api/control-board/{$plan->id}/receive?date=2026-12-07&shift_id={$this->day->id}", ['ids' => collect($slot9['items'])->pluck('id')->all()])->assertOk()->json();
        $this->assertCount(3, $res2['board']['sheets']);
        $this->assertSame(5, DB::table('worksheet_samples')->where('worksheet_id', $sheets[1])->count());

        // Qayta qabul — yo'q
        $this->postJson("/api/control-board/{$plan->id}/receive", ['ids' => $ids])->assertStatus(422);

        // O'tkazish va qaytarish
        $slot10 = collect($res2['board']['slots'])->firstWhere('time', '10:00');
        $one = [$slot10['items'][0]['id']];
        $this->postJson("/api/control-board/{$plan->id}/skip", ['ids' => $one, 'reason' => 'x'])->assertStatus(422);
        $this->postJson("/api/control-board/{$plan->id}/skip", ['ids' => $one, 'reason' => "Nasos to'xtagan"])->assertOk()->assertJsonPath('skipped', 1);
        $this->assertSame('skipped', ControlSample::find($one[0])->status);
        $this->postJson("/api/control-board/{$plan->id}/restore", ['ids' => $one])->assertOk()->assertJsonPath('restored', 1);

        // Kechikish: 08:20 da 09:00 hali kechikmagan; 10:40 da 10:00 kechikkan (30 daqiqa)
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:40'));
        $b = $this->getJson("/api/control-board/{$plan->id}?date=2026-12-07&shift_id={$this->day->id}")->json();
        $this->assertTrue(collect($b['slots'])->firstWhere('time', '10:00')['items'][0]['late']);
        $this->assertFalse(collect($b['slots'])->firstWhere('time', '11:00')['items'][0]['late']);

        // Smena tugagach — kelmadi
        $missed = app(ControlPlans::class)->closeMissed(Carbon::parse('2026-12-07 21:30'));
        $this->assertSame(60 - 12, $missed);
    }

    public function test_plan_editor_and_permissions(): void
    {
        $viewer = User::factory()->create(['role_id' => Role::where('name', 'viewer')->first()->id]);
        $this->actingAs($viewer)->getJson('/api/control-plans')->assertStatus(403);
        $this->actingAs($viewer)->getJson('/api/control-board/context')->assertOk();

        $payload = [
            'code' => 'FNG-FE', 'name_uz' => 'Temir', 'laboratory_group_id' => $this->group, 'late_minutes' => 20,
            'points' => [['code' => '11-reaktor'], ['code' => '12-reaktor']],
            'rules' => [['title' => 'Har 6 soat', 'times' => ['8:00', '14:00', '20:00', '02:00'],
                'element_ids' => [$this->el['Temir (Fe²⁺)'], $this->el['Temir (Fe³⁺)']]]],
        ];
        $this->actingAs($this->operator)->postJson('/api/control-plans', $payload)->assertStatus(403);
        $id = $this->actingAs($this->admin)->postJson('/api/control-plans', $payload)->assertCreated()->json('id');
        $plan = ControlPlan::find($id);
        $this->assertSame(['02:00', '08:00', '14:00', '20:00'], $plan->rules()->first()->times);

        // Rejada yo'q nuqta — xato
        $bad = $payload;
        $bad['rules'][0]['point_codes'] = ['99-reaktor'];
        $this->putJson("/api/control-plans/{$id}", $bad)->assertStatus(422);

        // Nuqta olib tashlansa — kutilayotgan namunalari ham ketadi
        app(ControlPlans::class)->generate($plan, Carbon::parse('2026-12-07'), $this->day);
        $this->assertSame(4, ControlSample::where('control_plan_id', $id)->count()); // 08:00, 14:00 × 2
        $payload['points'] = [['code' => '11-reaktor']];
        $this->putJson("/api/control-plans/{$id}", $payload)->assertOk();
        app(ControlPlans::class)->generate($plan->fresh(), Carbon::parse('2026-12-07'), $this->day);
        $this->assertSame(2, ControlSample::where('control_plan_id', $id)->count());

        $this->getJson('/api/control-plans/options')->assertOk()->assertJsonStructure(['elements', 'groups', 'templates']);
        $this->deleteJson("/api/control-plans/{$id}")->assertOk();
        $this->assertSame(0, ControlSample::count());
    }

    public function test_fng_fe_example_and_code_counter_beyond_9999(): void
    {
        $data = json_decode(file_get_contents(base_path('database/control_plans/fng_fe.json')), true);
        ['plan' => $plan, 'report' => $r] = app(ControlPlanImporter::class)->import($data, [], true);
        $this->assertNull($plan, 'dry-run hech narsa yozmaydi');
        $this->assertSame(60, $r['points']);
        $this->assertSame([], $r['missing_elements']);
        $this->assertSame(0, ControlPlan::count());

        // Oyiga 9999 dan ko'p proba: PR-202612-9999 dan keyin 10000, keyin 10001 (satr tartibida 10000 < 9999)
        $base = ['registering_lab_id' => $this->lab, 'state_of_matter' => 'liquid', 'status' => 'registered', 'period_month' => '2026-12', 'sample_number' => 'X'];
        Sample::create($base + ['code' => 'PR-202612-9999']);
        $this->assertSame('PR-202612-10000', app(SampleRequests::class)->nextSampleCode());
        Sample::create($base + ['code' => 'PR-202612-10000']);
        $this->assertSame('PR-202612-10001', app(SampleRequests::class)->nextSampleCode());
    }
}
