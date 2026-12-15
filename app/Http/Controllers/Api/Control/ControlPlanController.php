<?php

namespace App\Http\Controllers\Api\Control;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\ControlPlan;
use App\Models\ControlPlanPoint;
use App\Models\ControlPlanRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** [Paket 51] Nazorat rejalari: sarlavha, nuqtalar va qoidalar bitta formada saqlanadi */
class ControlPlanController extends Controller
{
    use LogsActivity;

    public function index()
    {
        return response()->json(ControlPlan::withCount(['points', 'rules'])->with(['group:id,code,name_uz,name_ru,name_en', 'department:id,code,name'])
            ->orderBy('sort_order')->orderBy('id')->get());
    }

    public function show(ControlPlan $controlPlan)
    {
        return response()->json($this->payload($controlPlan));
    }

    /** Formadagi tanlovlar */
    public function options()
    {
        $names = fn ($t, $extra = []) => DB::table($t)->when(Schema::hasColumn($t, 'is_active'), fn ($q) => $q->where('is_active', true))
            ->when(Schema::hasColumn($t, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')->get(array_merge(['id', 'code', 'name_uz', 'name_ru', 'name_en'], $extra))->map(fn ($x) => ['id' => (int) $x->id] + (array) $x)->values();

        return response()->json([
            'laboratories' => $names('laboratories'),
            'groups' => $names('laboratory_groups', ['laboratory_id']),
            'departments' => DB::table('customer_departments')->whereNull('deleted_at')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($x) => ['id' => (int) $x->id, 'code' => $x->code, 'name' => $x->name])->values(),
            'points' => Schema::hasTable('receive_points') ? $names('receive_points') : [],
            'sample_types' => Schema::hasTable('sample_types') ? $names('sample_types') : [],
            'sample_states' => Schema::hasTable('sample_states') ? $names('sample_states', ['matter']) : [],
            'elements' => DB::table('elements')->where('is_active', true)->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'symbol', 'name_uz', 'name_ru', 'name_en', 'default_unit'])->map(fn ($x) => ['id' => (int) $x->id] + (array) $x)->values(),
            'templates' => DB::table('worksheet_templates')->whereNull('deleted_at')->where('is_active', true)->orderBy('code')
                ->get(['id', 'code', 'name_uz', 'name_ru'])->map(fn ($x) => ['id' => (int) $x->id] + (array) $x)->values(),
        ]);
    }

    public function store(Request $request)
    {
        $plan = $this->save(new ControlPlan(), $request);
        $this->logActivity('created', $plan, null, "Nazorat rejasi qo'shildi: {$plan->code}");

        return response()->json($this->payload($plan), 201);
    }

    public function update(Request $request, ControlPlan $controlPlan)
    {
        $plan = $this->save($controlPlan, $request);
        $this->logActivity('updated', $plan, null, "Nazorat rejasi yangilandi: {$plan->code}");

        return response()->json($this->payload($plan));
    }

    public function destroy(ControlPlan $controlPlan)
    {
        if (DB::table('control_samples')->where('control_plan_id', $controlPlan->id)->where('status', 'received')->exists()) {
            return response()->json(['message' => "Rejada qabul qilingan namunalar bor — o'chirib bo'lmaydi. Nofaol qiling."], 422);
        }
        $code = $controlPlan->code;
        DB::transaction(function () use ($controlPlan) {
            DB::table('control_samples')->where('control_plan_id', $controlPlan->id)->delete();
            ControlPlanRule::where('control_plan_id', $controlPlan->id)->delete();
            ControlPlanPoint::where('control_plan_id', $controlPlan->id)->delete();
            $controlPlan->delete();
        });
        $this->logActivity('deleted', $controlPlan, null, "Nazorat rejasi o'chirildi: {$code}");

        return response()->json(['message' => "O'chirildi"]);
    }

    private function save(ControlPlan $plan, Request $request): ControlPlan
    {
        $data = $request->validate([
            'code'                   => ['required', 'string', 'max:50', Rule::unique('control_plans', 'code')->ignore($plan->id)],
            'name_uz'                => ['required', 'string', 'max:191'],
            'name_ru'                => ['nullable', 'string', 'max:191'],
            'name_en'                => ['nullable', 'string', 'max:191'],
            'laboratory_id'          => ['nullable', 'integer', 'exists:laboratories,id'],
            'laboratory_group_id'    => ['nullable', 'integer', 'exists:laboratory_groups,id'],
            'customer_department_id' => ['nullable', 'integer', 'exists:customer_departments,id'],
            'receive_point_id'       => ['nullable', 'integer'],
            'sample_type_id'         => ['nullable', 'integer'],
            'sample_state_id'        => ['nullable', 'integer'],
            'state_of_matter'        => ['nullable', 'in:liquid,solid'],
            'worksheet_template_id'  => ['nullable', 'integer', 'exists:worksheet_templates,id'],
            'late_minutes'           => ['nullable', 'integer', 'min:0', 'max:720'],
            'notes'                  => ['nullable', 'string', 'max:2000'],
            'sort_order'             => ['nullable', 'integer'],
            'is_active'              => ['nullable', 'boolean'],
            'is_confidential'        => ['nullable', 'boolean'], // [P53]
            'points'                 => ['present', 'array', 'max:500'],
            'points.*.code'          => ['required', 'string', 'max:60', 'distinct'],
            'points.*.name'          => ['nullable', 'string', 'max:191'],
            'points.*.is_active'     => ['nullable', 'boolean'],
            'rules'                  => ['present', 'array', 'max:100'],
            'rules.*.title'          => ['required', 'string', 'max:191'],
            'rules.*.times'          => ['required', 'array', 'min:1', 'max:96'],
            'rules.*.times.*'        => ['string', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'rules.*.weekdays'       => ['nullable', 'array'],
            'rules.*.weekdays.*'     => ['integer', 'between:1,7'],
            'rules.*.point_codes'    => ['nullable', 'array'],
            'rules.*.point_codes.*'  => ['string'],
            'rules.*.element_ids'    => ['required', 'array', 'min:1'],
            'rules.*.element_ids.*'  => ['integer', 'exists:elements,id'],
            'rules.*.note'           => ['nullable', 'string', 'max:191'],
            'rules.*.is_active'      => ['nullable', 'boolean'],
        ]);
        $codes = array_map(fn ($p) => trim($p['code']), $data['points']);
        foreach ($data['rules'] as $i => $r) {
            if ($bad = array_diff((array) ($r['point_codes'] ?? []), $codes)) {
                throw ValidationException::withMessages(["rules.$i.point_codes" => ['Rejada yo\'q nuqta: ' . implode(', ', $bad)]]);
            }
        }

        return DB::transaction(function () use ($plan, $data, $codes) {
            $plan->fill([
                'code' => $data['code'], 'name_uz' => $data['name_uz'], 'name_ru' => ($data['name_ru'] ?? null) ?: $data['name_uz'], 'name_en' => ($data['name_en'] ?? null) ?: $data['name_uz'],
                'laboratory_id' => $data['laboratory_id'] ?? null, 'laboratory_group_id' => $data['laboratory_group_id'] ?? null,
                'customer_department_id' => $data['customer_department_id'] ?? null, 'receive_point_id' => $data['receive_point_id'] ?? null,
                'sample_type_id' => $data['sample_type_id'] ?? null, 'sample_state_id' => $data['sample_state_id'] ?? null,
                'state_of_matter' => $data['state_of_matter'] ?? 'liquid', 'worksheet_template_id' => $data['worksheet_template_id'] ?? null,
                'late_minutes' => $data['late_minutes'] ?? 30, 'notes' => $data['notes'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0, 'is_active' => $data['is_active'] ?? true,
            ] + (\Illuminate\Support\Facades\Schema::hasColumn('control_plans', 'is_confidential') ? ['is_confidential' => (bool) ($data['is_confidential'] ?? false)] : []))->save();

            $ids = [];
            foreach (array_values($data['points']) as $i => $p) {
                $pt = ControlPlanPoint::firstOrNew(['control_plan_id' => $plan->id, 'code' => trim($p['code'])]);
                $pt->fill(['name' => $p['name'] ?? null, 'sort_order' => $i + 1, 'is_active' => $p['is_active'] ?? true])->save();
                $ids[trim($p['code'])] = $pt->id;
            }
            // Ro'yxatdan chiqarilgan nuqta: tarixi bo'lsa — nofaol, bo'lmasa — o'chiriladi
            foreach (ControlPlanPoint::where('control_plan_id', $plan->id)->whereNotIn('code', $codes ?: [''])->get() as $old) {
                DB::table('control_samples')->where('point_id', $old->id)->where('status', '!=', 'expected')->exists()
                    ? $old->forceFill(['is_active' => false])->save()
                    : $old->delete();
            }
            ControlPlanRule::where('control_plan_id', $plan->id)->delete();
            foreach (array_values($data['rules']) as $i => $r) {
                $times = array_values(array_unique(array_map(function ($t) {
                    [$h, $m] = explode(':', $t);

                    return sprintf('%02d:%02d', (int) $h, (int) $m); // «8:00» → «08:00»
                }, $r['times'])));
                sort($times);
                ControlPlanRule::create([
                    'control_plan_id' => $plan->id, 'title' => $r['title'], 'times' => $times,
                    'weekdays' => ! empty($r['weekdays']) ? array_values(array_unique(array_map('intval', $r['weekdays']))) : null,
                    'point_ids' => ! empty($r['point_codes']) ? array_values(array_map(fn ($c) => $ids[$c], $r['point_codes'])) : null,
                    'element_ids' => array_values(array_unique(array_map('intval', $r['element_ids']))),
                    'note' => $r['note'] ?? null, 'sort_order' => $i + 1, 'is_active' => $r['is_active'] ?? true,
                ]);
            }

            return $plan->fresh();
        });
    }

    private function payload(ControlPlan $plan): array
    {
        $plan->load(['points', 'rules']);
        $codeOf = $plan->points->pluck('code', 'id');

        return $plan->toArray() + [
            'rules_view' => $plan->rules->map(fn ($r) => [
                'title' => $r->title, 'times' => $r->times, 'weekdays' => $r->weekdays,
                'point_codes' => $r->point_ids ? array_values(array_filter(array_map(fn ($id) => $codeOf[$id] ?? null, $r->point_ids))) : null,
                'element_ids' => $r->element_ids, 'note' => $r->note, 'is_active' => $r->is_active,
            ])->values(),
        ];
    }
}
