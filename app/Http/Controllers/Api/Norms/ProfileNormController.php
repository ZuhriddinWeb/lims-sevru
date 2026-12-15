<?php

namespace App\Http\Controllers\Api\Norms;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\TestProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** [Paket 52] Sinov profili elementlarining me'yorlari (min / max / izoh) */
class ProfileNormController extends Controller
{
    use LogsActivity;

    public function show(TestProfile $testProfile)
    {
        $this->ensureReady();

        return response()->json([
            'profile' => ['id' => $testProfile->id, 'code' => $testProfile->code, 'name_uz' => $testProfile->name_uz, 'name_ru' => $testProfile->name_ru, 'name_en' => $testProfile->name_en],
            'items' => $testProfile->elements()->orderBy('elements.sort_order')->orderBy('elements.id')->get()
                ->map(fn ($e) => [
                    'element_id' => (int) $e->id, 'symbol' => $e->symbol, 'name_uz' => $e->name_uz, 'name_ru' => $e->name_ru, 'name_en' => $e->name_en,
                    'unit' => $e->default_unit,
                    'norm_min' => $e->pivot->norm_min !== null ? (float) $e->pivot->norm_min : null,
                    'norm_max' => $e->pivot->norm_max !== null ? (float) $e->pivot->norm_max : null,
                    'norm_note' => $e->pivot->norm_note,
                ])->values(),
        ]);
    }

    public function update(Request $request, TestProfile $testProfile)
    {
        $this->ensureReady();
        $data = $request->validate([
            'items'              => ['present', 'array', 'max:200'],
            'items.*.element_id' => ['required', 'integer'],
            'items.*.norm_min'   => ['nullable', 'numeric'],
            'items.*.norm_max'   => ['nullable', 'numeric'],
            'items.*.norm_note'  => ['nullable', 'string', 'max:100'],
        ]);
        $own = $testProfile->elements()->pluck('elements.id')->map(fn ($v) => (int) $v)->all();
        foreach ($data['items'] as $i => $it) {
            if (! in_array((int) $it['element_id'], $own, true)) {
                throw ValidationException::withMessages(["items.$i.element_id" => ['Element bu profilda yo\'q']]);
            }
            if (isset($it['norm_min'], $it['norm_max']) && (float) $it['norm_min'] > (float) $it['norm_max']) {
                throw ValidationException::withMessages(["items.$i.norm_max" => ['Maksimum minimumdan kichik']]);
            }
        }
        DB::transaction(function () use ($data, $testProfile) {
            foreach ($data['items'] as $it) {
                DB::table('test_profile_element')->where('test_profile_id', $testProfile->id)->where('element_id', (int) $it['element_id'])
                    ->update([
                        'norm_min' => $it['norm_min'] ?? null, 'norm_max' => $it['norm_max'] ?? null,
                        'norm_note' => trim((string) ($it['norm_note'] ?? '')) ?: null,
                    ]);
            }
        });
        $this->logActivity('updated', $testProfile, ['norms' => $data['items']], "Profil me'yorlari yangilandi: {$testProfile->code}");

        return $this->show($testProfile);
    }

    private function ensureReady(): void
    {
        abort_unless(TestProfile::hasNorms(), 409, 'Avval: php artisan migrate');
    }
}
