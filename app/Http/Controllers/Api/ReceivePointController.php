<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\LaboratoryGroup;
use App\Models\ReceivePoint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** [Paket 49] Qabul nuqtalari ma'lumotnomasi: xona/bino va u xizmat qiladigan guruhlar (ko'p-ko'p) */
class ReceivePointController extends Controller
{
    use LogsActivity;

    public function index(Request $request)
    {
        $query = ReceivePoint::query()->with(['groups', 'laboratory']);
        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('code', 'like', "%$search%")
                ->orWhere('name_uz', 'like', "%$search%")->orWhere('name_ru', 'like', "%$search%")
                ->orWhere('building', 'like', "%$search%")->orWhere('room', 'like', "%$search%"));
        }
        if ($request->filled('laboratory_id')) {
            $query->where('laboratory_id', $request->input('laboratory_id'));
        }
        if ($request->filled('laboratory_group_id')) {
            $query->whereIn('id', fn ($s) => $s->select('receive_point_id')->from('receive_point_groups')
                ->where('laboratory_group_id', $request->input('laboratory_group_id')));
        }
        if ($request->boolean('all')) {
            return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        }

        return $query->orderBy('sort_order')->orderBy('id')->paginate($request->input('per_page', 15));
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['code'] = $data['code'] ?? $this->uniqueCode($data['name_uz']);
        $point = DB::transaction(function () use ($data) {
            $point = ReceivePoint::create($data);
            $this->syncGroups($point, $data);

            return $point;
        });
        $this->logActivity('created', $point, null, "Qabul nuqtasi qo'shildi: {$point->code}");

        return response()->json($point->load('groups'), 201);
    }

    public function update(Request $request, ReceivePoint $receivePoint)
    {
        $data = $this->validateData($request, $receivePoint->id);
        $data['code'] = $data['code'] ?? $receivePoint->code;
        DB::transaction(function () use ($receivePoint, $data) {
            $receivePoint->update($data);
            $this->syncGroups($receivePoint, $data);
        });
        $this->logActivity('updated', $receivePoint, null, "Qabul nuqtasi yangilandi: {$receivePoint->code}");

        return response()->json($receivePoint->load('groups'));
    }

    public function destroy(ReceivePoint $receivePoint)
    {
        $used = DB::table('sample_requests')->where('receive_point_id', $receivePoint->id)->exists()
            || DB::table('users')->where('receive_point_id', $receivePoint->id)->exists();
        if ($used) {
            return response()->json(['message' => "Nuqta buyurtmalarda yoki xodim ish joyida ishlatilgan — o'chirib bo'lmaydi. Nofaol qiling."], 422);
        }
        $code = $receivePoint->code;
        DB::transaction(function () use ($receivePoint) {
            $receivePoint->groups()->detach();
            $receivePoint->delete();
        });
        $this->logActivity('deleted', $receivePoint, null, "Qabul nuqtasi o'chirildi: {$code}");

        return response()->json(['message' => "O'chirildi"]);
    }

    /** Guruhlar — kelgan tartibda; laboratoriya tanlangan bo'lsa — faqat shu laboratoriya guruhlari */
    private function syncGroups(ReceivePoint $point, array $data): void
    {
        if (! array_key_exists('group_ids', $data)) {
            return;
        }
        $ids = array_values(array_unique(array_map('intval', (array) ($data['group_ids'] ?? []))));
        if ($ids && $point->laboratory_id) {
            $foreign = LaboratoryGroup::whereIn('id', $ids)->where('laboratory_id', '!=', $point->laboratory_id)->exists();
            if ($foreign) {
                throw ValidationException::withMessages(['group_ids' => ["Guruh nuqta laboratoriyasiga tegishli bo'lishi kerak"]]);
            }
        }
        $sync = [];
        foreach ($ids as $i => $id) {
            $sync[$id] = ['sort_order' => $i + 1];
        }
        $point->groups()->sync($sync);
    }

    private function uniqueCode(string $name): string
    {
        $base = strtoupper(\Illuminate\Support\Str::of(\Illuminate\Support\Str::ascii(str_replace(["'", 'ʻ', 'ʼ', '‘', '’'], '', $name)))->slug('_')->limit(40, '')->toString()) ?: 'NUQTA';
        $code = $base;
        for ($i = 2; ReceivePoint::where('code', $code)->exists(); $i++) {
            $code = $base . '_' . $i;
        }

        return $code;
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code'          => ['nullable', 'string', 'max:50', Rule::unique('receive_points', 'code')->ignore($id)],
            'name_ru'       => ['required', 'string', 'max:191'],
            'name_uz'       => ['required', 'string', 'max:191'],
            'name_en'       => ['required', 'string', 'max:191'],
            'laboratory_id' => ['nullable', 'exists:laboratories,id'],
            'building'      => ['nullable', 'string', 'max:191'],
            'room'          => ['nullable', 'string', 'max:100'],
            'work_hours'    => ['nullable', 'string', 'max:191'],
            'notes'         => ['nullable', 'string', 'max:2000'],
            'sort_order'    => ['nullable', 'integer'],
            'is_active'     => ['nullable', 'boolean'],
            'group_ids'     => ['nullable', 'array', 'max:30'],
            'group_ids.*'   => ['integer', 'exists:laboratory_groups,id'],
        ]);
    }
}
