<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\SampleType;
use App\Services\SampleTypes\TypeSuggester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** [Paket 48] Namuna turlari ma'lumotnomasi va ular qabul qilinadigan holatlar (galochka) */
class SampleTypeController extends Controller
{
    use LogsActivity;

    public function index(Request $request)
    {
        $query = SampleType::query()->with(['states', 'laboratory']);
        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('code', 'like', "%$search%")
                ->orWhere('name_uz', 'like', "%$search%")->orWhere('name_ru', 'like', "%$search%"));
        }
        if ($request->filled('laboratory_id')) {
            $query->where(fn ($q) => $q->where('laboratory_id', $request->input('laboratory_id'))->orWhereNull('laboratory_id'));
        }
        if ($request->boolean('all')) {
            return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name_uz')->get();
        }

        return $query->orderBy('sort_order')->orderBy('name_uz')->paginate($request->input('per_page', 15));
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['code'] = $data['code'] ?? TypeSuggester::uniqueCode($data['name_uz']);
        $type = DB::transaction(function () use ($data) {
            $type = SampleType::create($data);
            $type->states()->sync($data['state_ids'] ?? []);

            return $type;
        });
        $this->logActivity('created', $type, null, "Namuna turi qo'shildi: {$type->code}");

        return response()->json($type->load('states'), 201);
    }

    public function update(Request $request, SampleType $sampleType)
    {
        $data = $this->validateData($request, $sampleType->id);
        $data['code'] = $data['code'] ?? $sampleType->code;
        DB::transaction(function () use ($sampleType, $data) {
            $sampleType->update($data);
            if (array_key_exists('state_ids', $data)) {
                $sampleType->states()->sync($data['state_ids'] ?? []);
                // Profil holati endi turda yo'q bo'lsa — bo'shatiladi (noto'g'ri holat qolmasin)
                $allowed = $sampleType->states()->pluck('sample_states.id')->all();
                DB::table('test_profiles')->where('sample_type_id', $sampleType->id)
                    ->whereNotNull('sample_state_id')
                    ->when($allowed, fn ($q) => $q->whereNotIn('sample_state_id', $allowed))
                    ->update(['sample_state_id' => null]);
            }
        });
        $this->logActivity('updated', $sampleType, null, "Namuna turi yangilandi: {$sampleType->code}");

        return response()->json($sampleType->load('states'));
    }

    public function destroy(SampleType $sampleType)
    {
        $used = DB::table('test_profiles')->where('sample_type_id', $sampleType->id)->exists()
            || DB::table('samples')->where('sample_type_id', $sampleType->id)->exists();
        if ($used) {
            return response()->json(['message' => "Bu tur profillar yoki namunalarda ishlatilgan — o'chirib bo'lmaydi. Nofaol qiling."], 422);
        }
        $code = $sampleType->code;
        DB::transaction(function () use ($sampleType) {
            $sampleType->states()->detach();
            $sampleType->delete();
        });
        $this->logActivity('deleted', $sampleType, null, "Namuna turi o'chirildi: {$code}");

        return response()->json(['message' => "O'chirildi"]);
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code'           => ['nullable', 'string', 'max:50', Rule::unique('sample_types', 'code')->ignore($id)],
            'name_ru'        => ['required', 'string', 'max:191'],
            'name_uz'        => ['required', 'string', 'max:191'],
            'name_en'        => ['required', 'string', 'max:191'],
            'laboratory_id'  => ['nullable', 'exists:laboratories,id'],
            'default_amount' => ['nullable', 'string', 'max:50'],
            'hazard'         => ['nullable', 'string', 'max:191'],
            'notes'          => ['nullable', 'string', 'max:2000'],
            'sort_order'     => ['nullable', 'integer'],
            'is_active'      => ['nullable', 'boolean'],
            'state_ids'      => ['nullable', 'array', 'max:20'],
            'state_ids.*'    => ['integer', 'exists:sample_states,id'],
        ]);
    }
}
