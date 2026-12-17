<?php

namespace App\Services\Agents;

use App\Models\CustomerDepartment;
use App\Models\DepartmentRoute;
use App\Models\SampleRequest;
use App\Models\SampleState;
use App\Models\User;
use App\Services\ReceivePoints\ReceivePoints;
use App\Services\Samples\SampleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * [Paket 50] Yo'nalishlar va agentlar.
 *
 * Sozlama BUYURTMACHIDA (yo'nalish — bo'limga tegishli), agentda — faqat cheklash:
 *   - agent biriktirilgan bo'limlarning barcha faol yo'nalishlari bilan ishlaydi;
 *   - bo'limda unga cheklov yozilgan bo'lsa — faqat o'sha yo'nalishlar;
 *   - o'rinbosar sana oralig'ida yo'q agentning bo'limlari va cheklovlari bilan ishlaydi.
 * Kiosk buyurtmasi qabul nuqtasi bo'yicha alohida buyurtmalarga bo'linadi (guruh bo'yicha bo'linish — P42 o'zi).
 */
class AgentRoutes
{
    public const KIOSK = 'kiosk.use';
    public const MANAGE = 'agent_routes.manage';
    public const PORTAL_MANAGE = 'portal.routes';

    public function __construct(private SampleRequests $requests)
    {
    }

    public static function ready(): bool
    {
        return Schema::hasTable('department_routes');
    }

    /** Foydalanuvchi biriktirilgan faol bo'limlar */
    public function linkedDepartmentIds(int $userId): array
    {
        return DB::table('customer_department_user')
            ->join('customer_departments', 'customer_departments.id', '=', 'customer_department_user.customer_department_id')
            ->where('customer_department_user.user_id', $userId)
            ->where('customer_departments.is_active', true)
            ->whereNull('customer_departments.deleted_at')
            ->pluck('customer_departments.id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    /** Boshqara oladigan bo'limlar: laboratoriya (agent_routes.manage) — hammasi; buyurtmachi mas'uli (portal.routes) — o'zi biriktirilganlar */
    public function manageableDepartmentIds(User $u): array
    {
        if ($u->isAdmin() || $u->hasPermission(self::MANAGE)) {
            return CustomerDepartment::where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        }
        if ($u->hasPermission(self::PORTAL_MANAGE)) {
            return $this->linkedDepartmentIds((int) $u->id);
        }

        return [];
    }

    public function assertCanManage(User $u, int $deptId): void
    {
        abort_unless(in_array($deptId, $this->manageableDepartmentIds($u), true), 403, "Bu bo'lim yo'nalishlarini boshqarish huquqi yo'q");
    }

    /** Laboratoriya xodimi buyurtmachi nuqtalari nomini ko'rmaydi — spravochnik nuqtasi faqat buyurtmachi mas'uliga */
    public function seesSvodka(User $u): bool
    {
        return ! $u->isAdmin() && ! $u->hasPermission(self::MANAGE) && $u->hasPermission(self::PORTAL_MANAGE);
    }

    /** Bo'lim agentlari: kiosk.use huquqi bor, bo'limga biriktirilgan */
    public function agentsOf(array $deptIds)
    {
        $ids = DB::table('customer_department_user')->whereIn('customer_department_id', $deptIds ?: [0])->pluck('user_id')->unique()->all();

        return User::with('role.permissions')->whereIn('id', $ids ?: [0])->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->hasPermission(self::KIOSK))->values();
    }

    public function limitsOf(int $userId): array
    {
        return DB::table('agent_route_limits')->where('user_id', $userId)->pluck('department_route_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Bugun (yoki berilgan kuni) amaldagi o'rinbosarliklar: kim nomidan */
    public function activeSubstitutions(int $substituteId, ?Carbon $at = null)
    {
        $d = ($at ?? now())->toDateString();

        return DB::table('agent_substitutes as s')->join('users as u', 'u.id', '=', 's.absent_user_id')
            ->where('s.substitute_user_id', $substituteId)->where('s.date_from', '<=', $d)->where('s.date_to', '>=', $d)
            ->whereNull('u.deleted_at')
            ->get(['s.id', 's.absent_user_id', 's.date_to', 'u.name']);
    }

    /**
     * Agentga ochiq yo'nalishlar, bo'limlar bo'yicha.
     * @return array<int, array{id:int, code:?string, name:string, via:?string, routes: DepartmentRoute[]}>
     */
    public function available(User $u, ?Carbon $at = null): array
    {
        $sources = [[(int) $u->id, null]];
        foreach ($this->activeSubstitutions((int) $u->id, $at) as $s) {
            $sources[] = [(int) $s->absent_user_id, $s->name];
        }
        $out = [];
        foreach ($sources as [$uid, $via]) {
            $limits = $this->limitsOf($uid);
            foreach ($this->linkedDepartmentIds($uid) as $deptId) {
                $routes = DepartmentRoute::where('customer_department_id', $deptId)->where('is_active', true)
                    ->orderBy('sort_order')->orderBy('id')->get();
                $own = $routes->whereIn('id', $limits);
                if ($own->isNotEmpty()) {
                    $routes = $own->values();
                }
                if (! isset($out[$deptId])) {
                    $dept = CustomerDepartment::find($deptId);
                    $out[$deptId] = ['id' => $deptId, 'code' => $dept?->code, 'name' => $dept?->name, 'via' => $via, 'routes' => collect()];
                } elseif ($via === null) {
                    $out[$deptId]['via'] = null; // o'z bo'limi — «nomidan» belgisi kerak emas
                }
                $out[$deptId]['routes'] = $out[$deptId]['routes']->merge($routes)->unique('id')->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();
            }
        }

        return array_values(array_filter($out, fn ($d) => $d['routes']->isNotEmpty()));
    }

    /** Yo'nalishning amaldagi guruhi (yo'nalishda yoki profilning 1-mas'ul guruhi) */
    public function effectiveGroup(DepartmentRoute $r): ?int
    {
        return $this->requests->effectiveGroupId($r->laboratory_group_id ?: null, $r->test_profile_id ?: null, null);
    }

    /** Amaldagi qabul nuqtasi: yo'nalishda yoki guruhning sukut nuqtasi */
    public function effectivePoint(DepartmentRoute $r): ?int
    {
        return $r->receive_point_id ?: ReceivePoints::defaultForGroup($this->effectiveGroup($r));
    }

    public function routePayload(DepartmentRoute $r, bool $withSvodka = false): array
    {
        $r->loadMissing(['profile:id,code,name_uz,name_ru,name_en', 'sampleType:id,code,name_uz,name_ru,name_en,hazard', 'sampleState:id,code,name_uz,name_ru,name_en,matter']);
        $name = fn ($m) => $m ? ['id' => (int) $m->id, 'code' => $m->code, 'name_uz' => $m->name_uz, 'name_ru' => $m->name_ru, 'name_en' => $m->name_en] : null;
        $out = [
            'id' => (int) $r->id,
            'customer_department_id' => (int) $r->customer_department_id,
            'title' => $r->title,
            'container_no' => $r->container_no,
            'default_code' => $r->default_code,
            'sample_type_id' => $r->sample_type_id, 'sample_type' => $name($r->sampleType),
            'hazard' => $r->sampleType?->hazard,
            'sample_state_id' => $r->sample_state_id, 'sample_state' => $name($r->sampleState),
            'test_profile_id' => $r->test_profile_id, 'profile' => $name($r->profile),
            'laboratory_group_id' => $r->laboratory_group_id,
            'receive_point_id' => $r->receive_point_id,
            'effective_point' => ReceivePoints::brief($this->effectivePoint($r)),
            'sort_order' => (int) $r->sort_order,
            'is_active' => (bool) $r->is_active,
        ];
        if ($withSvodka) {
            $out['svodka_point_id'] = $r->svodka_point_id;
        }

        return $out;
    }

    /**
     * Kioskdan yuborish: har tanlangan yo'nalish — bitta namuna. Qabul nuqtasi bo'yicha alohida buyurtmalar
     * (agent har biriga «… nuqtasiga olib boring» yozuvini ko'radi).
     *
     * @param  array<int, array{route_id:int, customer_code?:?string}>  $items
     * @return SampleRequest[]
     */
    public function submit(User $u, int $deptId, array $items): array
    {
        $dept = collect($this->available($u))->firstWhere('id', $deptId);
        if (! $dept) {
            throw ValidationException::withMessages(['department_id' => ["Bu bo'lim uchun yo'nalish yo'q"]]);
        }
        $routes = $dept['routes']->keyBy('id');
        $buckets = [];
        foreach (array_values($items) as $i => $it) {
            $route = $routes->get((int) ($it['route_id'] ?? 0));
            if (! $route) {
                throw ValidationException::withMessages(["items.$i.route_id" => ["Yo'nalish topilmadi yoki sizga ochiq emas"]]);
            }
            $matter = $route->sample_state_id ? SampleState::whereKey($route->sample_state_id)->value('matter') : null;
            $code = trim((string) ($it['customer_code'] ?? '')) ?: $route->default_code;
            if (class_exists(\App\Services\Ciphers\CipherModes::class)) { // [P54] avtomatik shifr: agent kodni qo'lda yozmaydi
                $code = app(\App\Services\Ciphers\CipherModes::class)->forKiosk($deptId, trim($route->title . ($code ? " · {$code}" : ''))) ?? $code;
            }
            $buckets[$this->effectivePoint($route) ?? 0][] = [
                'customer_code' => $code,
                'test_profile_id' => $route->test_profile_id,
                'element_ids' => [],
                'state_of_matter' => in_array($matter, SampleRequests::STATES, true) ? $matter : 'solid',
                'laboratory_group_id' => $route->laboratory_group_id,
                'svodka_point_id' => $route->svodka_point_id,
                'notes' => $route->container_no ? "Konteyner: {$route->container_no}" : null,
            ];
        }

        $department = CustomerDepartment::findOrFail($deptId);
        $out = [];
        foreach ($buckets as $pointId => $bucketItems) {
            $data = [
                'contact_name' => $u->name, 'contact_phone' => $u->phone,
                'delivery_date' => now()->toDateString(), 'items' => $bucketItems,
            ];
            $r = $this->requests->create($department, $data, $u, 'kiosk');
            if ($pointId && ReceivePoints::ready()) {
                $r->forceFill(['receive_point_id' => $pointId])->save();
            }
            $this->requests->submit($r, $u);
            foreach ($this->requests->lastSubmitted as $sub) {
                $out[] = $sub->fresh('items');
            }
        }

        return $out;
    }
}
