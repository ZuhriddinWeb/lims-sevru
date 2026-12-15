<?php

namespace Tests\Feature;

use App\Models\CustomerDepartment;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use App\Services\Ciphers\Ciphers;
use App\Services\Ciphers\Confidential;
use App\Services\Samples\SampleIntake;
use Database\Seeders\CipherModuleSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SampleIntakeModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** [Paket 53] Shifr varaqlari, shifrni ishlatish, yorliqlar, maxfiy namunalar */
class P53CiphersTest extends TestCase
{
    use RefreshDatabase;

    private User $head;
    private User $operator;
    private User $analyst;
    private int $lab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, MenuSeeder::class, SampleIntakeModuleSeeder::class, CipherModuleSeeder::class]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->lab = DB::table('laboratories')->insertGetId(['code' => 'ZML', 'name_ru' => 'ЦЗЛ', 'name_uz' => 'ZML', 'name_en' => 'CL'] + $now);
        $role = fn ($n) => Role::where('name', $n)->first()->id;
        $this->head = User::factory()->create(['role_id' => $role('lab_head'), 'laboratory_id' => $this->lab]);
        $this->operator = User::factory()->create(['role_id' => $role('operator'), 'laboratory_id' => $this->lab]);
        $this->analyst = User::factory()->create(['role_id' => $role('analyst'), 'laboratory_id' => $this->lab]);
        Ciphers::$warnings = [];
    }

    private function sample(string $code, array $extra = []): Sample
    {
        return Sample::create($extra + ['code' => $code, 'sample_number' => '505-1', 'source_document' => 'Reja', 'source_division' => 'Sianlash sexi',
            'registering_lab_id' => $this->lab, 'state_of_matter' => 'liquid', 'status' => 'registered', 'period_month' => now()->format('Y-m')]);
    }

    public function test_seeder_and_cipher_batch_codes_and_consumption(): void
    {
        $this->assertTrue(MenuItem::where('key', 'ciphers')->exists());
        $this->seed(CipherModuleSeeder::class);
        $this->assertSame(1, MenuItem::where('key', 'ciphers')->count());
        $this->assertTrue($this->operator->fresh()->hasPermission('ciphers.print'));
        $this->assertFalse($this->analyst->fresh()->hasPermission('ciphers.print'));

        $dep = CustomerDepartment::create(['code' => 'S3', 'name' => 'Sianlash sexi', 'is_active' => true]);
        $this->actingAs($this->analyst)->postJson('/api/ciphers/batches', ['customer_department_id' => $dep->id, 'shift_date' => '2026-12-14', 'quantity' => 3])->assertStatus(403);
        $b1 = $this->actingAs($this->operator)->postJson('/api/ciphers/batches', ['customer_department_id' => $dep->id, 'shift_date' => '2026-12-14', 'quantity' => 3])
            ->assertCreated()->json();
        $this->assertSame(['S261214-001', 'S261214-002', 'S261214-003'], collect($b1['codes'])->pluck('code')->all());
        $b2 = $this->postJson('/api/ciphers/batches', ['customer_department_id' => $dep->id, 'shift_date' => '2026-12-14', 'quantity' => 2])->assertCreated()->json();
        $this->assertSame(['S261214-004', 'S261214-005'], collect($b2['codes'])->pluck('code')->all());
        $this->postJson('/api/ciphers/batches', ['customer_department_id' => $dep->id, 'shift_date' => '2026-12-14', 'quantity' => 5000])->assertStatus(422);
        $this->getJson('/api/ciphers/batches')->assertOk()->assertJsonCount(2);

        // Qabulda bo'lim shifri sifatida kiritilsa — ishlatilgan
        $s1 = $this->sample('PR-1');
        SampleIntake::apply($s1, ['customer_department_id' => $dep->id, 'customer_code' => 'S261214-002']);
        $this->assertSame('used', DB::table('cipher_codes')->where('code', 'S261214-002')->value('status'));
        $this->assertSame($s1->id, (int) DB::table('cipher_codes')->where('code', 'S261214-002')->value('sample_id'));
        // Ikkinchi marta — ogohlantirish, birinchisiga bog'langanicha qoladi
        $s2 = $this->sample('PR-2');
        SampleIntake::apply($s2, ['customer_code' => 'S261214-002']);
        $this->assertNotEmpty(Ciphers::$warnings);
        $this->assertSame($s1->id, (int) DB::table('cipher_codes')->where('code', 'S261214-002')->value('sample_id'));

        // Qidirish va bekor qilish
        $this->getJson('/api/ciphers/lookup?code=S261214-002')->assertOk()->assertJsonPath('cipher.status', 'used')->assertJsonPath('sample.id', $s1->id);
        $this->postJson('/api/ciphers/void', ['codes' => ['S261214-003']])->assertOk()->assertJsonPath('voided', 1);
        $this->getJson('/api/ciphers/lookup?code=S261214-003')->assertOk()->assertJsonPath('cipher.status', 'void');
        $this->getJson('/api/ciphers/lookup?code=XYZ')->assertStatus(404);
        $this->getJson('/api/samples?search=S261214-001')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/samples?search=S261214-002')->assertOk()->assertJsonPath('total', 2); // ikkalasida ham bo'lim shifri sifatida yozilgan
    }

    public function test_confidential_department_hides_source_from_analyst(): void
    {
        $dep = CustomerDepartment::create(['code' => 'TNB', 'name' => 'TNB', 'is_active' => true]);
        $this->actingAs($this->head)->putJson("/api/customer-departments/{$dep->id}", ['code' => 'TNB', 'name' => 'TNB', 'is_confidential' => true])->assertOk();
        $this->assertTrue((bool) $dep->fresh()->is_confidential);

        $s = $this->sample('PR-10');
        SampleIntake::apply($s, ['customer_department_id' => $dep->id, 'customer_code' => 'K-7']);
        $this->assertTrue((bool) $s->fresh()->is_confidential);

        Confidential::reset();
        $a = $this->actingAs($this->analyst)->getJson("/api/samples/{$s->id}")->assertOk()->json();
        $this->assertNull($a['sample_number']);
        $this->assertNull($a['customer_code']);
        $this->assertNull($a['source_division']);
        $this->assertTrue($a['confidential_masked']);
        $this->assertSame('PR-10', $a['code']);
        $lbl = $this->getJson("/api/ciphers/labels/samples?ids={$s->id}")->assertOk()->json('labels.0');
        $this->assertNull($lbl['number']);

        Confidential::reset();
        $o = $this->actingAs($this->operator)->getJson("/api/samples/{$s->id}")->assertOk()->json();
        $this->assertSame('505-1', $o['sample_number']);
        $this->assertSame('K-7', $o['customer_code']);
        $this->assertArrayNotHasKey('confidential_masked', $o);

        // Oddiy bo'lim namunasi — tahlilchiga ham ochiq
        $open = $this->sample('PR-11');
        Confidential::reset();
        $this->actingAs($this->analyst)->getJson("/api/samples/{$open->id}")->assertOk()->assertJsonPath('sample_number', '505-1');
    }

    public function test_label_settings(): void
    {
        $this->actingAs($this->operator)->putJson('/api/ciphers/settings', ['page' => 'label', 'cols' => 1, 'rows' => 1, 'label_w' => 58, 'label_h' => 40, 'margin' => 0, 'gap' => 0, 'show_qr' => true, 'prefix' => 'T'])
            ->assertStatus(403);
        $this->actingAs($this->head)->putJson('/api/ciphers/settings', ['page' => 'label', 'cols' => 99, 'rows' => 1, 'label_w' => 58, 'label_h' => 40, 'margin' => 0, 'gap' => 0, 'show_qr' => false, 'prefix' => 'tn'])
            ->assertOk()->assertJsonPath('cols', 8)->assertJsonPath('prefix', 'TN')->assertJsonPath('show_qr', false);
        $dep = CustomerDepartment::create(['code' => 'X', 'name' => 'X', 'is_active' => true]);
        $codes = $this->postJson('/api/ciphers/batches', ['customer_department_id' => $dep->id, 'shift_date' => '2026-12-15', 'quantity' => 1])->assertCreated()->json('codes');
        $this->assertSame('TN261215-001', $codes[0]['code']);
        $this->getJson('/api/ciphers/context')->assertOk()->assertJsonPath('settings.label_w', 58);
    }
}
