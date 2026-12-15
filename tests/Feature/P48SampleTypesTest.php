<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Role;
use App\Models\Sample;
use App\Models\SampleState;
use App\Models\TestProfile;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleTypeModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** [Paket 48] Namuna turlari va holatlari: ma'lumotnoma, profil, namuna, eski profillarga tur taklifi */
class P48SampleTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $au;
    private int $ph;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, SampleTypeModuleSeeder::class]);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'admin')->first()->id]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $el = fn ($sym) => DB::table('elements')->insertGetId(['symbol' => $sym, 'name_ru' => $sym, 'name_uz' => $sym, 'name_en' => $sym] + $now);
        $this->au = $el('Au');
        $this->ph = $el('pH');
    }

    private function state(string $code): int
    {
        return SampleState::where('code', $code)->value('id');
    }

    private function profile(string $code, string $uz, string $ru = null, array $extra = []): int
    {
        return DB::table('test_profiles')->insertGetId(array_merge([
            'code' => $code, 'name_uz' => $uz, 'name_ru' => $ru ?? $uz, 'name_en' => $uz,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    public function test_seeder_creates_states_and_menu_and_is_idempotent(): void
    {
        $this->assertSame(5, SampleState::count());
        $this->assertTrue(MenuItem::where('key', 'sample_types')->exists());
        $this->assertTrue(MenuItem::where('key', 'sample_states')->exists());

        SampleState::where('code', 'liquid')->update(['name_uz' => 'Suyuqlik']);
        $this->seed(SampleTypeModuleSeeder::class);
        $this->assertSame(5, SampleState::count());
        $this->assertSame('Suyuqlik', SampleState::where('code', 'liquid')->value('name_uz')); // admin nomi saqlanadi
    }

    public function test_type_with_states_and_profile_state_rules(): void
    {
        $r = $this->actingAs($this->admin)->postJson('/api/sample-types', [
            'name_uz' => "Bo'tana", 'name_ru' => 'Пульпа', 'name_en' => 'Pulp',
            'state_ids' => [$this->state('liquid'), $this->state('pulp')],
        ])->assertCreated();
        $type = $r->json('id');
        $this->assertSame('BOTANA', $r->json('code'));
        $this->assertCount(2, $r->json('states'));

        // Holat turda yo'q — xato
        $this->postJson('/api/test-profiles', [
            'code' => 'P1', 'name_uz' => 'B Au', 'name_ru' => 'B Au', 'name_en' => 'B Au',
            'sample_type_id' => $type, 'sample_state_id' => $this->state('solid'),
        ])->assertStatus(422)->assertJsonValidationErrors('sample_state_id');

        $p = $this->postJson('/api/test-profiles', [
            'code' => 'P1', 'name_uz' => 'B Au', 'name_ru' => 'B Au', 'name_en' => 'B Au',
            'sample_type_id' => $type, 'sample_state_id' => $this->state('pulp'), 'element_ids' => [$this->au],
        ])->assertCreated();
        $this->assertSame($this->state('pulp'), $p->json('sample_state_id'));
        $this->assertSame($type, $p->json('sample_type.id'));

        // Turdan holat olib tashlansa — profil holati bo'shatiladi
        $this->putJson("/api/sample-types/$type", [
            'name_uz' => "Bo'tana", 'name_ru' => 'Пульпа', 'name_en' => 'Pulp', 'state_ids' => [$this->state('liquid')],
        ])->assertOk();
        $this->assertNull(TestProfile::find($p->json('id'))->sample_state_id);

        // Turda bitta holat — profilda avtomatik
        $p2 = $this->postJson('/api/test-profiles', [
            'code' => 'P2', 'name_uz' => 'B pH', 'name_ru' => 'B pH', 'name_en' => 'B pH', 'sample_type_id' => $type,
        ])->assertCreated();
        $this->assertSame($this->state('liquid'), $p2->json('sample_state_id'));

        // Filtr: shu tur profillari
        $this->assertCount(2, $this->getJson("/api/test-profiles?all=1&sample_type_id=$type")->json());

        // Ishlatilgan tur va holat o'chmaydi
        $this->deleteJson("/api/sample-types/$type")->assertStatus(422);
        $this->deleteJson('/api/sample-states/' . $this->state('liquid'))->assertStatus(422);
        $this->deleteJson('/api/sample-states/' . $this->state('powder'))->assertOk();
    }

    public function test_suggestions_candidates_and_assign(): void
    {
        $type = $this->actingAs($this->admin)->postJson('/api/sample-types', [
            'name_uz' => "Bo'tana", 'name_ru' => 'Пульпа', 'name_en' => 'Pulp',
            'state_ids' => [$this->state('liquid'), $this->state('solid')],
        ])->json('id');
        $a = $this->profile('BOT_AU', "Bo'tana Au");
        $b = $this->profile('BOT_LIQ', 'Bo‘tana — suyuq faza');          // boshqa apostrof
        $c = $this->profile('PULP_S', 'Faza S', 'Пульпа — сера');          // ruscha nomdan
        $d = $this->profile('RUDA_AU', 'Ruda Au');
        $e = $this->profile('RUDA_AG', 'Ruda Ag');
        $f = $this->profile('X', 'Boshqa');

        $s = $this->getJson('/api/test-profiles/type-suggestions')->assertOk();
        $items = collect($s->json('items'))->keyBy('id');
        $this->assertSame($type, $items[$a]['suggested_type_id']);
        $this->assertSame($type, $items[$b]['suggested_type_id']);
        $this->assertSame($this->state('liquid'), $items[$b]['suggested_state_id']);
        $this->assertSame($type, $items[$c]['suggested_type_id']);
        $this->assertNull($items[$d]['suggested_type_id']);
        $this->assertNull($items[$f]['suggested_type_id']);
        $cand = collect($s->json('candidates'));
        $this->assertSame(['Ruda'], $cand->pluck('name_uz')->all());
        $this->assertSame(2, $cand[0]['count']);

        // Holat turda yo'q — xato, hech narsa yozilmaydi
        $this->postJson('/api/test-profiles/assign-types', ['items' => [
            ['id' => $a, 'sample_type_id' => $type],
            ['id' => $b, 'sample_type_id' => $type, 'sample_state_id' => $this->state('pulp')],
        ]])->assertStatus(422);
        $this->assertNull(TestProfile::find($a)->sample_type_id);

        $this->postJson('/api/test-profiles/assign-types', ['items' => [
            ['id' => $a, 'sample_type_id' => $type],
            ['id' => $b, 'sample_type_id' => $type, 'sample_state_id' => $this->state('liquid')],
        ]])->assertOk()->assertJson(['updated' => 2]);
        $this->assertSame($this->state('liquid'), TestProfile::find($b)->sample_state_id);

        // Nomzoddan tur yaratilgach — Ruda profillariga taklif chiqadi
        $ruda = $this->postJson('/api/sample-types', ['name_uz' => 'Ruda', 'name_ru' => 'Ruda', 'name_en' => 'Ruda'])->json('id');
        $items = collect($this->getJson('/api/test-profiles/type-suggestions')->json('items'))->keyBy('id');
        $this->assertFalse($items->has($a));
        $this->assertSame($ruda, $items[$d]['suggested_type_id']);
        $this->assertSame($ruda, $items[$e]['suggested_type_id']);
    }

    public function test_sample_takes_type_and_state_from_profile_and_filters(): void
    {
        $type = $this->actingAs($this->admin)->postJson('/api/sample-types', [
            'name_uz' => "Bo'tana", 'name_ru' => 'Пульпа', 'name_en' => 'Pulp', 'state_ids' => [$this->state('pulp'), $this->state('solid')],
        ])->json('id');
        $profile = $this->postJson('/api/test-profiles', [
            'code' => 'P1', 'name_uz' => 'B', 'name_ru' => 'B', 'name_en' => 'B',
            'sample_type_id' => $type, 'sample_state_id' => $this->state('pulp'), 'element_ids' => [$this->au, $this->ph],
        ])->json('id');

        // Profildan: tur, holat va agregat holat (pulpa → suyuq)
        $s1 = $this->postJson('/api/samples', ['sample_number' => '1', 'state_of_matter' => 'solid', 'test_profile_id' => $profile])->assertCreated();
        $this->assertSame($type, $s1->json('sample_type_id'));
        $this->assertSame($this->state('pulp'), $s1->json('sample_state_id'));
        $this->assertSame('liquid', $s1->json('state_of_matter'));
        $this->assertCount(2, $s1->json('sample_elements'));

        // Holat turda yo'q — xato
        $this->postJson('/api/samples', ['sample_number' => '2', 'sample_type_id' => $type, 'sample_state_id' => $this->state('liquid'), 'element_ids' => [$this->au]])
            ->assertStatus(422);
        // Faqat holat bilan — agregat holat holatdan
        $s2 = $this->postJson('/api/samples', ['sample_number' => '2', 'sample_type_id' => $type, 'sample_state_id' => $this->state('solid'), 'element_ids' => [$this->au]])
            ->assertCreated();
        $this->assertSame('solid', $s2->json('state_of_matter'));
        // Turi yo'q namuna — avvalgidek
        $this->postJson('/api/samples', ['sample_number' => '3', 'state_of_matter' => 'liquid', 'element_ids' => [$this->au]])->assertCreated();

        $this->assertSame(2, $this->getJson("/api/samples?sample_type_id=$type")->json('total'));
        $this->assertSame(3, $this->getJson('/api/samples')->json('total'));

        // Tahrirda tur yuborilmasa (eski mijoz) — tur saqlanib qoladi
        $this->putJson('/api/samples/' . $s2->json('id'), ['sample_number' => '2b', 'state_of_matter' => 'solid'])->assertOk();
        $this->assertSame($type, Sample::find($s2->json('id'))->sample_type_id);
    }

    public function test_permissions(): void
    {
        $analyst = User::factory()->create(['role_id' => Role::where('name', 'analyst')->first()->id]);
        $this->actingAs($analyst)->postJson('/api/sample-types', ['name_uz' => 'X', 'name_ru' => 'X', 'name_en' => 'X'])->assertStatus(403);
        $this->getJson('/api/test-profiles/type-suggestions')->assertStatus(403);
        $this->postJson('/api/test-profiles/assign-types', ['items' => []])->assertStatus(403);
        $this->getJson('/api/sample-types?all=1')->assertOk();
    }
}
