<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\TestProfile;
use App\Services\SampleTypes\TypeSuggester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** [Paket 48] Mavjud sinov profillariga namuna turini belgilash: tizim nomdan taklif qiladi, admin tasdiqlaydi */
class TestProfileTypeController extends Controller
{
    use LogsActivity;

    public function suggestions(TypeSuggester $suggester)
    {
        return response()->json($suggester->suggest());
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'items'                   => ['required', 'array', 'max:500'],
            'items.*.id'              => ['required', 'integer', 'exists:test_profiles,id'],
            'items.*.sample_type_id'  => ['required', 'integer', 'exists:sample_types,id'],
            'items.*.sample_state_id' => ['nullable', 'integer', 'exists:sample_states,id'],
        ]);

        $count = DB::transaction(function () use ($data) {
            $n = 0;
            foreach ($data['items'] as $i => $item) {
                $state = TypeSuggester::resolveState((int) $item['sample_type_id'], $item['sample_state_id'] ?? null, "items.$i.sample_state_id");
                $n += TestProfile::whereKey($item['id'])->update([
                    'sample_type_id' => $item['sample_type_id'],
                    'sample_state_id' => $state,
                ]);
            }

            return $n;
        });
        $this->logActivity('updated', null, ['count' => $count], "Sinov profillariga namuna turi belgilandi: {$count} ta");

        return response()->json(['updated' => $count]);
    }
}
