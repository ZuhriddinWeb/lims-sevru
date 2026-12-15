<?php

namespace Tests\Feature;

use App\Models\DepartmentRoute;
use App\Models\Role;
use App\Models\Sample;
use App\Models\SampleType;
use App\Models\TestProfile;
use App\Models\User;
use App\Models\WorksheetTemplate;
use App\Services\Settings\SettingsImporter;
use Database\Seeders\AgentModuleSeeder;
use Database\Seeders\ElementSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleIntakeModuleSeeder;
use Database\Seeders\SampleTypeModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** [Paket 52] Jurnal raqami, profil me'yorlari, sozlama importi (FNG reagentlari) */
class P52JournalNormsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $lab;
    private int $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, ElementSeeder::class, SampleTypeModuleSeeder::class, SampleIntakeModuleSeeder::class, AgentModuleSeeder::class]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->lab = DB::table('laboratories')->insertGetId(['code' => 'ZML', 'name_ru' => 'ЦЗЛ', 'name_uz' => 'ZML', 'name_en' => 'CL'] + $now);
        $this->group = DB::table('laboratory_groups')->insertGetId(['laboratory_id' => $this->lab, 'code' => 'FNG', 'name_uz' => 'FNG', 'name_ru' => 'FNG', 'name_en' => 'FNG', 'kind' => 'executor', 'is_active' => true] + $now);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'admin')->first()->id, 'laboratory_id' => $this->lab]);
    }

    private function elementId(string $nameUz): int
    {
        return (int) DB::table('elements')->where('name_uz', $nameUz)->value('id');
    }

    public function test_profile_journal_and_norms_with_sample_assessment(): void
    {
        $naoh = $this->elementId('Natriy gidroksid (NaOH)');
        $hcl = $this->elementId('Xlorid kislota (HCl)');
        $id = $this->actingAs($this->admin)->postJson('/api/test-profiles', [
            'code' => 'R-NAOH', 'name_ru' => 'Щёлочь', 'name_uz' => 'Ishqor', 'name_en' => 'NaOH',
            'element_ids' => [$naoh, $hcl], 'journal_no' => ' 65 ',
        ])->assertCreated()->json('id');
        $this->assertSame('65', TestProfile::find($id)->journal_no);
        $this->getJson('/api/test-profiles?journal_no=65')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/test-profiles?journal_no=62')->assertOk()->assertJsonPath('total', 0);

        // Me'yorlar
        $this->getJson("/api/test-profiles/{$id}/norms")->assertOk()->assertJsonCount(2, 'items');
        $this->putJson("/api/test-profiles/{$id}/norms", ['items' => [['element_id' => $naoh, 'norm_min' => 10, 'norm_max' => 5]]])->assertStatus(422);
        $this->putJson("/api/test-profiles/{$id}/norms", ['items' => [['element_id' => 999999, 'norm_min' => 1]]])->assertStatus(422);
        $this->putJson("/api/test-profiles/{$id}/norms", ['items' => [
            ['element_id' => $naoh, 'norm_min' => 98, 'norm_max' => null, 'norm_note' => 'GOST 2263'],
            ['element_id' => $hcl, 'norm_min' => 31, 'norm_max' => 36],
        ]])->assertOk()->assertJsonPath('items.0.norm_min', 98);

        // Profil elementlari qayta saqlansa — me'yor saqlanib qoladi
        $this->putJson("/api/test-profiles/{$id}", ['code' => 'R-NAOH', 'name_ru' => 'Щёлочь', 'name_uz' => 'Ishqor', 'name_en' => 'NaOH', 'element_ids' => [$naoh, $hcl]])->assertOk();
        $this->assertEquals(98, DB::table('test_profile_element')->where('test_profile_id', $id)->where('element_id', $naoh)->value('norm_min'));

        // Probada baho
        $sample = Sample::create(['code' => 'PR-1', 'sample_number' => 'X', 'registering_lab_id' => $this->lab, 'state_of_matter' => 'solid',
            'status' => 'in_progress', 'period_month' => now()->format('Y-m'), 'test_profile_id' => $id]);
        $sample->sampleElements()->create(['element_id' => $naoh, 'status' => 'done', 'result_value' => 97.2, 'result_unit' => '%']);
        $sample->sampleElements()->create(['element_id' => $hcl, 'status' => 'done', 'result_value' => 33.5, 'result_unit' => '%']);
        $res = $this->getJson("/api/samples/{$sample->id}")->assertOk()->json('sample_elements');
        $by = collect($res)->keyBy('element_id');
        $this->assertSame('low', $by[$naoh]['assessment']);
        $this->assertSame('GOST 2263', $by[$naoh]['norm']['note']);
        $this->assertSame('ok', $by[$hcl]['assessment']);

        // Jurnal bo'yicha namunalar
        Sample::create(['code' => 'PR-2', 'sample_number' => 'Y', 'registering_lab_id' => $this->lab, 'state_of_matter' => 'solid', 'status' => 'registered', 'period_month' => now()->format('Y-m')]);
        $this->getJson('/api/samples?journal_no=65')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'PR-1');
    }

    public function test_worksheet_template_journal_number_in_definition(): void
    {
        $tpl = WorksheetTemplate::create(['code' => 'R-65', 'name_uz' => 'Reagentlar', 'default_rows' => 2, 'is_active' => true, 'journal_no' => '65']);
        $this->assertSame('65', $tpl->toDefinition()['journal_no']);
    }

    public function test_settings_import_fng_reagents(): void
    {
        $data = json_decode(file_get_contents(base_path('database/sozlamalar/fng_reagentlar.json')), true);
        $imp = app(SettingsImporter::class);

        $dry = $imp->import($data, true);
        $this->assertSame([], $dry['errors']);
        $this->assertSame(0, SampleType::where('code', 'like', 'R-%')->count(), 'dry-run hech narsa yozmaydi');
        $this->assertSame(0, DB::table('elements')->where('name_uz', 'NaCN miqdori (reagent)')->count());

        $r = $imp->import($data);
        $this->assertSame([], $r['errors']);
        $this->assertSame(7, SampleType::where('code', 'like', 'R-%')->count());
        $this->assertSame(8, TestProfile::where('code', 'like', 'R-%')->count());
        $this->assertSame(9, DepartmentRoute::count());
        $this->assertSame(1, DB::table('elements')->where('name_uz', 'NaCN miqdori (reagent)')->count());

        $nacn = SampleType::where('code', 'R-NACN')->first();
        $this->assertEqualsCanonicalizing(['solid', 'solution'], $nacn->states()->pluck('code')->all());
        $soda = TestProfile::where('code', 'R-NA2CO3')->first();
        $this->assertSame('65', $soda->journal_no);
        $this->assertSame(2, $soda->elements()->count());
        $this->assertSame([$this->group], $soda->groups()->pluck('laboratory_groups.id')->map(fn ($v) => (int) $v)->all());
        $route = DepartmentRoute::where('title', 'NaCN eritmasi')->first();
        $this->assertSame((int) TestProfile::where('code', 'R-NACN-E')->value('id'), (int) $route->test_profile_id);
        $this->assertSame((int) DB::table('sample_states')->where('code', 'solution')->value('id'), (int) $route->sample_state_id);
        $this->assertSame($this->group, (int) $route->laboratory_group_id);

        // Qayta import — takrorlanmaydi; profilga qo'lda kiritilgan me'yor faylda null bo'lsa ham yangilanadi (fayl ustun)
        $imp->import($data);
        $this->assertSame(7, SampleType::where('code', 'like', 'R-%')->count());
        $this->assertSame(9, DepartmentRoute::count());
        $this->assertSame(1, DB::table('elements')->where('name_uz', 'NaCN miqdori (reagent)')->count());

        // Topilmagan element — xato, hech narsa yozilmaydi
        $bad = ['profiles' => [['code' => 'X-1', 'name_uz' => 'X', 'elements' => [['element' => ['Yo\'q element'], 'min' => 1]]]]];
        $r2 = $imp->import($bad);
        $this->assertNotEmpty($r2['errors']);
        $this->assertNull(TestProfile::where('code', 'X-1')->first());
    }
}
