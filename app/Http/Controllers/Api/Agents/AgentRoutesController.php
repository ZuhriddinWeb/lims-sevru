<?php

namespace App\Http\Controllers\Api\Agents;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\CustomerDepartment;
use App\Models\DepartmentRoute;
use App\Models\User;
use App\Services\Agents\AgentRoutes;
use App\Services\ReceivePoints\ReceivePoints;
use App\Services\SampleTypes\TypeSuggester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * [Paket 50] «Yo'nalishlar va agentlar»: bo'lim yo'nalishlari, agent cheklovlari (nusxalash bilan), o'rinbosarlar.
 * Laboratoriya (agent_routes.manage) — barcha bo'limlar; buyurtmachi mas'uli (portal.routes) — o'z bo'limlari.
 * Yo'llar portal/agent-routes/* — buyurtmachi mas'uli portal devori ichida ishlay olishi uchun.
 */
class AgentRoutesController extends Controller
{
    use LogsActivity;

    public function __construct(private AgentRoutes $agents)
    {
    }

    private function allowed(Request $request): void
    {
        $u = $request->user();
        abort_unless($u && ($u->isAdmin() || $u->hasPermission(AgentRoutes::MANAGE) || $u->hasPermission(AgentRoutes::PORTAL_MANAGE)), 403);
        abort_unless(AgentRoutes::ready(), 503, "Yo'nalishlar hali o'rnatilmagan (migratsiya)");
    }

    /** Bo'limlar va formalar uchun ro'yxatlar */
    public function context(Request $request)
    {
        $this->allowed($request);
        $u = $request->user();
        $ids = $this->agents->manageableDepartmentIds($u);
        $names = fn ($q, array $cols = ['id', 'code', 'name_uz', 'name_ru', 'name_en']) => $q->get($cols)->map(fn ($x) => ['id' => (int) $x->id] + (array) $x)->values();

        return response()->json([
            'departments' => CustomerDepartment::whereIn('id', $ids ?: [0])->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($d) => ['id' => (int) $d->id, 'code' => $d->code, 'name' => $d->name])->values(),
            'profiles' => DB::table('test_profiles')->where('is_active', true)->orderBy('sort_order')->orderBy('id')
                ->get(array_merge(['id', 'code', 'name_uz', 'name_ru', 'name_en'], \Illuminate\Support\Facades\Schema::hasColumn('test_profiles', 'sample_type_id') ? ['sample_type_id', 'sample_state_id'] : []))
                ->map(fn ($x) => (array) $x)->values(),
            'sample_types' => \App\Models\SampleType::with('states:id')->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($t) => ['id' => (int) $t->id, 'code' => $t->code, 'name_uz' => $t->name_uz, 'name_ru' => $t->name_ru, 'name_en' => $t->name_en,
                    'state_ids' => $t->states->pluck('id')->map(fn ($v) => (int) $v)->values()])->values(),
            'sample_states' => $names(DB::table('sample_states')->where('is_active', true)->orderBy('sort_order')),
            'groups' => $names(DB::table('laboratory_groups')->where('is_active', true)->orderBy('sort_order')),
            'points' => ReceivePoints::options(),
            'sees_svodka' => $this->agents->seesSvodka($u),
            'can_lab' => $u->isAdmin() || $u->hasPermission(AgentRoutes::MANAGE),
        ]);
    }

    /** Bo'lim: yo'nalishlar, agentlar (cheklov va o'rinbosarlar bilan) */
    public function show(Request $request, int $department)
    {
        $this->allowed($request);
        $u = $request->user();
        $this->agents->assertCanManage($u, $department);
        $withSvodka = $this->agents->seesSvodka($u);
        $routes = DepartmentRoute::where('customer_department_id', $department)->orderBy('sort_order')->orderBy('id')->get();
        $routeIds = $routes->pluck('id')->map(fn ($v) => (int) $v)->all();
        $agents = $this->agents->agentsOf([$department]);
        $agentIds = $agents->pluck('id')->all();
        $subs = DB::table('agent_substitutes as s')
            ->join('users as a', 'a.id', '=', 's.absent_user_id')->join('users as b', 'b.id', '=', 's.substitute_user_id')
            ->whereIn('s.absent_user_id', $agentIds ?: [0])->where('s.date_to', '>=', now()->toDateString())
            ->orderBy('s.date_from')->orderBy('s.id')
            ->get(['s.id', 's.absent_user_id', 's.substitute_user_id', 's.date_from', 's.date_to', 's.note', 'a.name as absent_name', 'b.name as substitute_name']);

        return response()->json([
            'department' => CustomerDepartment::select('id', 'code', 'name')->findOrFail($department),
            'routes' => $routes->map(fn ($r) => $this->agents->routePayload($r, $withSvodka))->values(),
            'svodka_points' => $withSvodka
                ? DB::table('svodka_points')->where('customer_department_id', $department)->orderBy('sort_order')->get(['id', 'name'])->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name])->values()
                : [],
            'agents' => $agents->map(fn (User $a) => [
                'id' => (int) $a->id, 'name' => $a->name, 'employee_number' => $a->employee_number,
                'has_pin' => $a->has_kiosk_pin, 'position' => $a->position,
                'limits' => array_values(array_intersect($this->agents->limitsOf((int) $a->id), $routeIds)),
            ])->values(),
            // o'rinbosar bo'la oladiganlar: boshqariladigan bo'limlarning barcha agentlari
            'candidates' => $this->agents->agentsOf($this->agents->manageableDepartmentIds($u))
                ->map(fn (User $a) => ['id' => (int) $a->id, 'name' => $a->name, 'employee_number' => $a->employee_number])->values(),
            'substitutes' => $subs->map(fn ($s) => [
                'id' => (int) $s->id, 'absent_user_id' => (int) $s->absent_user_id, 'substitute_user_id' => (int) $s->substitute_user_id,
                'absent_name' => $s->absent_name, 'substitute_name' => $s->substitute_name,
                'date_from' => substr((string) $s->date_from, 0, 10), 'date_to' => substr((string) $s->date_to, 0, 10), 'note' => $s->note,
            ])->values(),
        ]);
    }

    public function storeRoute(Request $request)
    {
        $this->allowed($request);
        $data = $this->validateRoute($request);
        $this->agents->assertCanManage($request->user(), (int) $data['customer_department_id']);
        $route = DepartmentRoute::create($data);
        $this->logActivity('created', $route, null, "Yo'nalish qo'shildi: {$route->title}");

        return response()->json($this->agents->routePayload($route, $this->agents->seesSvodka($request->user())), 201);
    }

    public function updateRoute(Request $request, DepartmentRoute $departmentRoute)
    {
        $this->allowed($request);
        $this->agents->assertCanManage($request->user(), (int) $departmentRoute->customer_department_id);
        $data = $this->validateRoute($request, $departmentRoute);
        unset($data['customer_department_id']); // bo'lim almashmaydi
        $departmentRoute->update($data);
        $this->logActivity('updated', $departmentRoute, null, "Yo'nalish yangilandi: {$departmentRoute->title}");

        return response()->json($this->agents->routePayload($departmentRoute->fresh(), $this->agents->seesSvodka($request->user())));
    }

    public function destroyRoute(Request $request, DepartmentRoute $departmentRoute)
    {
        $this->allowed($request);
        $this->agents->assertCanManage($request->user(), (int) $departmentRoute->customer_department_id);
        DB::transaction(function () use ($departmentRoute) {
            DB::table('agent_route_limits')->where('department_route_id', $departmentRoute->id)->delete();
            $departmentRoute->delete();
        });
        $this->logActivity('deleted', $departmentRoute, null, "Yo'nalish o'chirildi: {$departmentRoute->title}");

        return response()->json(['message' => "O'chirildi"]);
    }

    /** O'xshash bo'limga yo'nalishlarni nusxalash (spravochnik nuqtasi nusxalanmaydi — u bo'limniki) */
    public function copyRoutes(Request $request)
    {
        $this->allowed($request);
        $data = $request->validate([
            'from_department_id' => ['required', 'integer'],
            'to_department_id'   => ['required', 'integer', 'different:from_department_id'],
        ]);
        $u = $request->user();
        $this->agents->assertCanManage($u, (int) $data['from_department_id']);
        $this->agents->assertCanManage($u, (int) $data['to_department_id']);
        $n = 0;
        DB::transaction(function () use ($data, &$n) {
            $existing = DepartmentRoute::where('customer_department_id', $data['to_department_id'])->pluck('title')->map(fn ($t) => mb_strtolower($t))->all();
            foreach (DepartmentRoute::where('customer_department_id', $data['from_department_id'])->orderBy('sort_order')->orderBy('id')->get() as $r) {
                if (in_array(mb_strtolower($r->title), $existing, true)) {
                    continue; // shu nomli yo'nalish bor — takrorlanmaydi
                }
                $copy = $r->replicate(['svodka_point_id']);
                $copy->customer_department_id = (int) $data['to_department_id'];
                $copy->save();
                $n++;
            }
        });
        $this->logActivity('created', null, $data + ['count' => $n], "Yo'nalishlar nusxalandi: {$n} ta");

        return response()->json(['copied' => $n]);
    }

    /** Agent cheklovi: shu bo'limdagi qaysi yo'nalishlar (bo'sh — barchasi) */
    public function setLimits(Request $request, User $user)
    {
        $this->allowed($request);
        $data = $request->validate([
            'department_id' => ['required', 'integer'],
            'route_ids'     => ['present', 'array', 'max:500'],
            'route_ids.*'   => ['integer'],
        ]);
        $dept = (int) $data['department_id'];
        $this->agents->assertCanManage($request->user(), $dept);
        $this->assertAgentOf($user, $dept);
        $deptRoutes = DepartmentRoute::where('customer_department_id', $dept)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $ids = array_values(array_unique(array_map('intval', $data['route_ids'])));
        if (array_diff($ids, $deptRoutes)) {
            throw ValidationException::withMessages(['route_ids' => ["Yo'nalish shu bo'limga tegishli emas"]]);
        }
        DB::transaction(function () use ($user, $deptRoutes, $ids) {
            DB::table('agent_route_limits')->where('user_id', $user->id)->whereIn('department_route_id', $deptRoutes ?: [0])->delete();
            foreach ($ids as $id) {
                DB::table('agent_route_limits')->insert(['user_id' => $user->id, 'department_route_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->logActivity('updated', $user, ['department_id' => $dept, 'routes' => $ids], "Agent yo'nalishlari: {$user->name} — " . (count($ids) ?: 'barchasi'));

        return response()->json(['limits' => $ids]);
    }

    /** Boshqa agentdan cheklovlarni nusxalash (shu bo'lim bo'yicha) */
    public function copyLimits(Request $request, User $user)
    {
        $this->allowed($request);
        $data = $request->validate([
            'department_id' => ['required', 'integer'],
            'from_user_id'  => ['required', 'integer', 'exists:users,id'],
        ]);
        $dept = (int) $data['department_id'];
        $this->agents->assertCanManage($request->user(), $dept);
        $this->assertAgentOf($user, $dept);
        $deptRoutes = DepartmentRoute::where('customer_department_id', $dept)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $ids = array_values(array_intersect($this->agents->limitsOf((int) $data['from_user_id']), $deptRoutes));
        $request->merge(['route_ids' => $ids]);

        return $this->setLimits($request, $user);
    }

    public function storeSubstitute(Request $request)
    {
        $this->allowed($request);
        $data = $request->validate([
            'absent_user_id'     => ['required', 'integer', 'exists:users,id'],
            'substitute_user_id' => ['required', 'integer', 'exists:users,id', 'different:absent_user_id'],
            'date_from'          => ['required', 'date'],
            'date_to'            => ['required', 'date', 'after_or_equal:date_from'],
            'note'               => ['nullable', 'string', 'max:191'],
        ]);
        $u = $request->user();
        $manageable = $this->agents->manageableDepartmentIds($u);
        $absentDepts = array_intersect($this->agents->linkedDepartmentIds((int) $data['absent_user_id']), $manageable);
        abort_unless($absentDepts, 403, "Bu agentni boshqarish huquqi yo'q");
        $candidates = $this->agents->agentsOf($manageable)->pluck('id')->map(fn ($v) => (int) $v)->all();
        if (! in_array((int) $data['substitute_user_id'], $candidates, true)) {
            throw ValidationException::withMessages(['substitute_user_id' => ["O'rinbosar kiosk huquqiga ega agent bo'lishi kerak"]]);
        }
        $id = DB::table('agent_substitutes')->insertGetId($data + ['created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->logActivity('created', null, $data, "O'rinbosar tayinlandi (#$id)");

        return response()->json(['id' => (int) $id], 201);
    }

    public function destroySubstitute(Request $request, int $id)
    {
        $this->allowed($request);
        $s = DB::table('agent_substitutes')->where('id', $id)->first();
        abort_unless($s, 404);
        $manageable = $this->agents->manageableDepartmentIds($request->user());
        abort_unless(array_intersect($this->agents->linkedDepartmentIds((int) $s->absent_user_id), $manageable), 403);
        DB::table('agent_substitutes')->where('id', $id)->delete();
        $this->logActivity('deleted', null, ['id' => $id], "O'rinbosarlik bekor qilindi (#$id)");

        return response()->json(['message' => "O'chirildi"]);
    }

    private function assertAgentOf(User $user, int $dept): void
    {
        if (! in_array($dept, $this->agents->linkedDepartmentIds((int) $user->id), true) || ! $user->hasPermission(AgentRoutes::KIOSK)) {
            throw ValidationException::withMessages(['user' => ["Foydalanuvchi bu bo'lim agenti emas"]]);
        }
    }

    private function validateRoute(Request $request, ?DepartmentRoute $route = null): array
    {
        $data = $request->validate([
            'customer_department_id' => [$route ? 'nullable' : 'required', 'integer', Rule::exists('customer_departments', 'id')->whereNull('deleted_at')],
            'title'               => ['required', 'string', 'max:120'],
            'container_no'        => ['nullable', 'string', 'max:30'],
            'default_code'        => ['nullable', 'string', 'max:64'],
            'svodka_point_id'     => ['nullable', 'integer'],
            'sample_type_id'      => ['nullable', 'integer', 'exists:sample_types,id'],
            'sample_state_id'     => ['nullable', 'integer', 'exists:sample_states,id'],
            'test_profile_id'     => ['required', 'integer', Rule::exists('test_profiles', 'id')->where('is_active', true)],
            'laboratory_group_id' => ['nullable', 'integer', Rule::exists('laboratory_groups', 'id')->where('is_active', true)],
            'receive_point_id'    => ['nullable', 'integer', Rule::exists('receive_points', 'id')->where('is_active', true)],
            'sort_order'          => ['nullable', 'integer'],
            'is_active'           => ['nullable', 'boolean'],
        ]);
        $deptId = (int) ($route?->customer_department_id ?? $data['customer_department_id']);
        // Spravochnik nuqtasi — faqat buyurtmachi mas'uli yozadi va faqat o'z bo'limidan; laboratoriya tegmaydi
        if (! $this->agents->seesSvodka($request->user())) {
            unset($data['svodka_point_id']);
        } elseif (! empty($data['svodka_point_id'])
            && ! DB::table('svodka_points')->where('id', $data['svodka_point_id'])->where('customer_department_id', $deptId)->exists()) {
            throw ValidationException::withMessages(['svodka_point_id' => ['Nuqta shu bo\'lim spravochnigida topilmadi']]);
        }
        // Tur bo'sh — profildan; holat tur holatlaridan
        if (empty($data['sample_type_id']) && ! empty($data['test_profile_id']) && \Illuminate\Support\Facades\Schema::hasColumn('test_profiles', 'sample_type_id')) {
            $p = DB::table('test_profiles')->where('id', $data['test_profile_id'])->first(['sample_type_id', 'sample_state_id']);
            $data['sample_type_id'] = $p?->sample_type_id;
            $data['sample_state_id'] = $data['sample_state_id'] ?? $p?->sample_state_id;
        }
        // Guruh bo'sh va profilda mas'ul guruh yo'q — kioskdan yuborib bo'lmaydi; shu yerning o'zida aytiladi
        $requests = app(\App\Services\Samples\SampleRequests::class);
        if (empty($data['laboratory_group_id']) && $requests->hasItemGroups()
            && DB::table('laboratory_groups')->where('is_active', true)->exists()
            && ! $requests->profileGroupIds((int) $data['test_profile_id'])) {
            throw ValidationException::withMessages(['laboratory_group_id' => ["Bu sinov profilida mas'ul guruh belgilanmagan — guruhni tanlang (yoki profilga mas'ul guruh qo'shing)"]]);
        }
        $data['sample_state_id'] = TypeSuggester::resolveState(
            ! empty($data['sample_type_id']) ? (int) $data['sample_type_id'] : null,
            ! empty($data['sample_state_id']) ? (int) $data['sample_state_id'] : null
        );

        return $data;
    }
}
