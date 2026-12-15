<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\SampleState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** [Paket 48] Namuna holatlari ma'lumotnomasi: suyuq, quyuq (pulpa), qattiq, kukun … */
class SampleStateController extends Controller
{
    use LogsActivity;

    public function index(Request $request)
    {
        $query = SampleState::query();
        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('code', 'like', "%$search%")
                ->orWhere('name_uz', 'like', "%$search%")->orWhere('name_ru', 'like', "%$search%"));
        }
        if ($request->boolean('all')) {
            return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        }

        return $query->orderBy('sort_order')->orderBy('id')->paginate($request->input('per_page', 15));
    }

    public function store(Request $request)
    {
        $state = SampleState::create($this->validateData($request));
        $this->logActivity('created', $state, null, "Namuna holati qo'shildi: {$state->code}");

        return response()->json($state, 201);
    }

    public function update(Request $request, SampleState $sampleState)
    {
        $sampleState->update($this->validateData($request, $sampleState->id));
        $this->logActivity('updated', $sampleState, null, "Namuna holati yangilandi: {$sampleState->code}");

        return response()->json($sampleState);
    }

    public function destroy(SampleState $sampleState)
    {
        $used = DB::table('sample_type_states')->where('sample_state_id', $sampleState->id)->exists()
            || DB::table('test_profiles')->where('sample_state_id', $sampleState->id)->exists()
            || DB::table('samples')->where('sample_state_id', $sampleState->id)->exists();
        if ($used) {
            return response()->json(['message' => "Holat namuna turlari, profillar yoki namunalarda ishlatilgan — o'chirib bo'lmaydi. Nofaol qiling."], 422);
        }
        $code = $sampleState->code;
        $sampleState->delete();
        $this->logActivity('deleted', $sampleState, null, "Namuna holati o'chirildi: {$code}");

        return response()->json(['message' => "O'chirildi"]);
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code'       => ['required', 'string', 'max:30', Rule::unique('sample_states', 'code')->ignore($id)],
            'name_ru'    => ['required', 'string', 'max:191'],
            'name_uz'    => ['required', 'string', 'max:191'],
            'name_en'    => ['required', 'string', 'max:191'],
            'matter'     => ['required', 'in:liquid,solid'],
            'sort_order' => ['nullable', 'integer'],
            'is_active'  => ['nullable', 'boolean'],
        ]);
    }
}
