<?php

namespace App\Http\Controllers\Api\Ciphers;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\LabShift;
use App\Services\Ciphers\Ciphers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** [Paket 53] Shifr varaqlari, yorliqlar, shifr bo'yicha qidirish, yorliq sozlamalari */
class CipherController extends Controller
{
    use LogsActivity;

    public function __construct(private Ciphers $ciphers)
    {
    }

    public function context(Request $request)
    {
        abort_unless(Ciphers::ready(), 409, 'Avval: php artisan migrate');
        $u = $request->user();

        return response()->json([
            'settings' => $this->ciphers->settings(),
            'departments' => DB::table('customer_departments')->whereNull('deleted_at')->where('is_active', true)->orderBy('name')
                ->get(['id', 'code', 'name'])->map(fn ($d) => ['id' => (int) $d->id, 'code' => $d->code, 'name' => $d->name])->values(),
            'routes' => Schema::hasTable('department_routes') ? DB::table('department_routes')->where('is_active', true)->orderBy('sort_order')->orderBy('title')
                ->get(['id', 'customer_department_id', 'title'])->map(fn ($r) => ['id' => (int) $r->id, 'department_id' => (int) $r->customer_department_id, 'title' => $r->title])->values() : [],
            'shifts' => Schema::hasTable('lab_shifts') ? LabShift::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'start_time', 'end_time']) : [],
            'can' => ['manage' => $u->isAdmin() || $u->hasPermission('ciphers.manage')],
        ]);
    }

    public function batches(Request $request)
    {
        $rows = DB::table('cipher_batches as b')->leftJoin('customer_departments as d', 'd.id', '=', 'b.customer_department_id')
            ->leftJoin('department_routes as r', 'r.id', '=', 'b.department_route_id')
            ->leftJoin('users as u', 'u.id', '=', 'b.created_by')
            ->when($request->filled('date'), fn ($q) => $q->where('b.shift_date', $request->input('date')))
            ->orderByDesc('b.id')->limit(100)
            ->get(['b.id', 'b.shift_date', 'b.quantity', 'b.notes', 'b.print_count', 'b.created_at', 'b.lab_shift_id', 'd.name as department', 'r.title as route', 'u.name as created_by']);
        $counts = DB::table('cipher_codes')->whereIn('cipher_batch_id', $rows->pluck('id')->all() ?: [0])
            ->select('cipher_batch_id', 'status', DB::raw('COUNT(*) as n'))->groupBy('cipher_batch_id', 'status')->get()
            ->groupBy('cipher_batch_id');
        $shifts = Schema::hasTable('lab_shifts') ? LabShift::pluck('name', 'id') : collect();

        return response()->json($rows->map(fn ($b) => [
            'id' => (int) $b->id, 'shift_date' => $b->shift_date, 'shift' => $b->lab_shift_id ? ($shifts[$b->lab_shift_id] ?? null) : null,
            'quantity' => (int) $b->quantity, 'notes' => $b->notes, 'print_count' => (int) $b->print_count,
            'department' => $b->department, 'route' => $b->route, 'created_by' => $b->created_by, 'created_at' => $b->created_at,
            'used' => (int) optional(($counts[$b->id] ?? collect())->firstWhere('status', 'used'))->n,
            'void' => (int) optional(($counts[$b->id] ?? collect())->firstWhere('status', 'void'))->n,
        ])->values());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_department_id' => ['required', 'integer', 'exists:customer_departments,id'],
            'department_route_id'    => ['nullable', 'integer'],
            'shift_date'             => ['required', 'date'],
            'lab_shift_id'           => ['nullable', 'integer'],
            'quantity'               => ['required', 'integer', 'min:1'],
            'notes'                  => ['nullable', 'string', 'max:191'],
        ]);
        $id = $this->ciphers->createBatch($data, $request->user());
        $this->logActivity('created', null, ['batch' => $id, 'quantity' => $data['quantity']], "Shifr varag'i yaratildi: {$data['quantity']} ta kod");

        return response()->json($this->batchPayload($id), 201);
    }

    public function show(int $batch)
    {
        return response()->json($this->batchPayload($batch));
    }

    /** Chop etildi deb belgilash (qayta chop etish soni) */
    public function printed(int $batch)
    {
        DB::table('cipher_batches')->where('id', $batch)->increment('print_count');

        return response()->json(['ok' => true]);
    }

    public function void(Request $request)
    {
        $data = $request->validate(['codes' => ['required', 'array', 'min:1', 'max:500'], 'codes.*' => ['string', 'max:32']]);
        $n = DB::table('cipher_codes')->whereIn('code', $data['codes'])->where('status', 'free')->update(['status' => 'void', 'updated_at' => now()]);
        $this->logActivity('updated', null, ['codes' => $data['codes']], "Shifrlar bekor qilindi: {$n} ta");

        return response()->json(['voided' => $n]);
    }

    public function lookup(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $r = $this->ciphers->lookup($data['code']);

        return $r ? response()->json($r) : response()->json(['message' => 'Bunday shifr topilmadi'], 404);
    }

    /** Namuna yorliqlari: ?ids=1,2,3 */
    public function sampleLabels(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('ids')))));
        abort_if(! $ids || count($ids) > 500, 422, 'Namunalar tanlanmagan');

        return response()->json(['settings' => $this->ciphers->settings(), 'labels' => $this->ciphers->sampleLabels($ids)]);
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'page' => ['required', 'in:A4,label'], 'cols' => ['required', 'integer'], 'rows' => ['required', 'integer'],
            'label_w' => ['required', 'numeric'], 'label_h' => ['required', 'numeric'], 'margin' => ['required', 'numeric'],
            'gap' => ['required', 'numeric'], 'show_qr' => ['required', 'boolean'], 'prefix' => ['required', 'regex:/^[A-Za-z]{1,4}$/'],
            'max_batch' => ['nullable', 'integer'],
        ]);
        $s = $this->ciphers->saveSettings($data, $request->user());
        $this->logActivity('updated', null, $s, 'Yorliq sozlamalari yangilandi');

        return response()->json($s);
    }

    private function batchPayload(int $id): array
    {
        $b = DB::table('cipher_batches as b')->leftJoin('customer_departments as d', 'd.id', '=', 'b.customer_department_id')
            ->leftJoin('department_routes as r', 'r.id', '=', 'b.department_route_id')
            ->where('b.id', $id)->first(array_merge(['b.*', 'd.name as department', 'd.code as department_code', 'r.title as route'],
                Schema::hasColumn('customer_departments', 'is_confidential') ? ['d.is_confidential'] : []));
        abort_unless($b, 404);
        $shift = $b->lab_shift_id && Schema::hasTable('lab_shifts') ? LabShift::find($b->lab_shift_id) : null;

        return [
            'id' => (int) $b->id, 'shift_date' => $b->shift_date, 'shift' => $shift?->name, 'quantity' => (int) $b->quantity,
            // Maxfiy bo'lim: yorliqda bo'lim nomi chop etilmaydi (yorliq namuna bilan laboratoriyaga boradi)
            'confidential' => (bool) ($b->is_confidential ?? false),
            'department' => ($b->is_confidential ?? false) ? null : $b->department, 'department_code' => $b->department_code, 'route' => $b->route, 'notes' => $b->notes,
            'settings' => $this->ciphers->settings(),
            'codes' => DB::table('cipher_codes')->where('cipher_batch_id', $id)->orderBy('code')->get(['code', 'status', 'sample_id'])
                ->map(fn ($c) => ['code' => $c->code, 'status' => $c->status, 'sample_id' => $c->sample_id ? (int) $c->sample_id : null])->values(),
        ];
    }
}
