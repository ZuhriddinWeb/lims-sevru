<?php

namespace App\Http\Controllers\Api\Control;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\ControlPlan;
use App\Models\LabShift;
use App\Services\Control\ControlPlans;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/** [Paket 51] «Smena navbati»: rejadagi namunalar, seriya bilan qabul, o'tkazish */
class ControlBoardController extends Controller
{
    use LogsActivity;

    public function __construct(private ControlPlans $plans)
    {
    }

    /** Faol rejalar (guruhga biriktirilgan xodim — faqat o'z guruhi rejalari) va smenalar */
    public function context(Request $request)
    {
        $u = $request->user();
        $seesAll = $u->isAdmin() || $u->hasPermission('control_plans.manage') || $u->hasPermission('samples.view_all');
        [$date, $shift] = ControlPlans::shiftAt(now());

        return response()->json([
            'plans' => ControlPlan::where('is_active', true)
                ->when(! $seesAll && $u->laboratory_group_id, fn ($q) => $q->where(fn ($w) => $w->where('laboratory_group_id', $u->laboratory_group_id)->orWhereNull('laboratory_group_id')))
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_uz', 'name_ru', 'name_en', 'laboratory_group_id', 'worksheet_template_id']),
            'shifts' => Schema::hasTable('lab_shifts') ? LabShift::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'start_time', 'end_time']) : [],
            'current' => ['date' => $date->toDateString(), 'shift_id' => $shift?->id],
            'can_receive' => $u->hasPermission('control_board.receive'),
        ]);
    }

    public function board(Request $request, ControlPlan $controlPlan)
    {
        [$date, $shift] = $this->target($request);

        return response()->json($this->plans->board($controlPlan, $date, $shift));
    }

    public function receive(Request $request, ControlPlan $controlPlan)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        $samples = $this->plans->receive($controlPlan, $data['ids'], $request->user());
        $this->logActivity('created', $controlPlan, ['count' => count($samples)], "Rejali namunalar qabul qilindi: {$controlPlan->code}, " . count($samples) . ' ta');
        [$date, $shift] = $this->target($request);

        return response()->json([
            'received' => count($samples), 'board' => $this->plans->board($controlPlan, $date, $shift),
            'sample_ids' => array_map(fn ($x) => (int) $x->id, $samples), // [P53] yorliq chop etish uchun
        ]);
    }

    public function skip(Request $request, ControlPlan $controlPlan)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'], 'reason' => ['required', 'string', 'max:191']]);
        $n = $this->plans->skip($controlPlan, $data['ids'], $data['reason'], $request->user());
        $this->logActivity('updated', $controlPlan, ['count' => $n, 'reason' => $data['reason']], "Rejali namuna o'tkazildi: {$controlPlan->code}, {$n} ta");
        [$date, $shift] = $this->target($request);

        return response()->json(['skipped' => $n, 'board' => $this->plans->board($controlPlan, $date, $shift)]);
    }

    public function restore(Request $request, ControlPlan $controlPlan)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);
        $n = $this->plans->restore($controlPlan, $data['ids']);
        [$date, $shift] = $this->target($request);

        return response()->json(['restored' => $n, 'board' => $this->plans->board($controlPlan, $date, $shift)]);
    }

    /** ?date=YYYY-MM-DD&shift_id= — bo'lmasa joriy smena */
    private function target(Request $request): array
    {
        if (! $request->filled('date')) {
            return ControlPlans::shiftAt(now());
        }
        $date = Carbon::parse($request->input('date'))->startOfDay();
        $shift = $request->filled('shift_id') && Schema::hasTable('lab_shifts') ? LabShift::find((int) $request->input('shift_id')) : null;

        return [$date, $shift];
    }
}
