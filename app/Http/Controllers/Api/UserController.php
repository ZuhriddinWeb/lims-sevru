<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use LogsActivity;

    public function index(Request $request)
    {
        $query = User::query()->with($this->relations());
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                  ->orWhere('username', 'like', "%$search%")
                  ->orWhere('email', 'like', "%$search%")
                  ->orWhere('phone', 'like', "%$search%");
                if ($this->hasProfileColumns()) {
                    $q->orWhere('employee_number', 'like', "%$search%"); // [P49]
                }
            });
        }
        foreach (array_merge(['role_id', 'laboratory_id'], $this->hasProfileColumns() ? ['receive_point_id'] : []) as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->input($f));
            }
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        return $query->orderByDesc('created_at')->paginate($request->input('per_page', 15));
    }

    public function show(User $user)
    {
        return $user->load($this->relations());
    }

    /** [P49] Migratsiya bajarilganmi: tabel raqami, ish joyi, kiosk PIN */
    private function hasProfileColumns(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('users', 'employee_number');
    }

    private function relations(): array
    {
        return array_merge(['role', 'laboratory', 'laboratoryGroup'], $this->hasProfileColumns() ? ['receivePoint'] : []);
    }

    /** [P49] Profil maydonlari qoidalari */
    private function profileRules(?int $id = null): array
    {
        if (! $this->hasProfileColumns()) {
            return [];
        }

        return [
            'employee_number'  => ['nullable', 'string', 'max:30', \Illuminate\Validation\Rule::unique('users', 'employee_number')->ignore($id)],
            'receive_point_id' => ['nullable', 'integer', 'exists:receive_points,id'],
            'kiosk_pin'        => ['nullable', 'string', 'regex:/^\d{4,6}$/'],
            'kiosk_pin_clear'  => ['nullable', 'boolean'],
        ];
    }

    /** [P49] PIN — faqat xesh; bo'sh yuborilsa o'zgarmaydi; kiosk_pin_clear — o'chiradi */
    private function applyPin(User $user, array $data): void
    {
        if (! $this->hasProfileColumns()) {
            return;
        }
        if (! empty($data['kiosk_pin_clear'])) {
            $user->forceFill(['kiosk_pin' => null, 'kiosk_pin_set_at' => null])->save();
        } elseif (! empty($data['kiosk_pin'])) {
            $user->forceFill(['kiosk_pin' => \Illuminate\Support\Facades\Hash::make($data['kiosk_pin']), 'kiosk_pin_set_at' => now()])->save();
        }
    }

    public function store(Request $request)
    {
        // O'chirilgan foydalanuvchida login/email band emasligini tekshirish
        foreach (['username', 'email'] as $field) {
            if ($request->filled($field)) {
                $trashed = User::onlyTrashed()->where($field, $request->input($field))->first();
                if ($trashed) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $field => ["Bu qiymat o'chirilgan foydalanuvchida ishlatilgan ({$trashed->name}). "
                            . "Administrator orqali eski hisobni tiklang yoki boshqa qiymat kiriting."],
                    ]);
                }
            }
        }

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:191'],
            'username'            => ['required', 'string', 'max:191', 'unique:users,username'],
            'email'               => ['nullable', 'email', 'unique:users,email'],
            'phone'               => ['nullable', 'string', 'max:50'],
            'position'            => ['nullable', 'string', 'max:191'],
            'password'            => ['required', 'string', 'min:6'],
            'role_id'             => ['nullable', 'exists:roles,id'],
            'laboratory_id'       => ['nullable', 'exists:laboratories,id'],
            'laboratory_group_id' => ['nullable', 'exists:laboratory_groups,id'],
            'is_active'           => ['nullable', 'boolean'],
        ] + $this->profileRules());
        if (isset($data['employee_number'])) {
            $data['employee_number'] = trim($data['employee_number']) ?: null;
        }
        $user = User::create(\Illuminate\Support\Arr::except($data, ['kiosk_pin', 'kiosk_pin_clear']));
        $this->applyPin($user, $data);
        $this->logActivity('created', $user, \Illuminate\Support\Arr::except($data, ['password', 'kiosk_pin']), "Foydalanuvchi qo'shildi: {$user->username}");
        return response()->json($this->show($user), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name'                => ['required', 'string', 'max:191'],
            'username'            => ['required', 'string', 'max:191', 'unique:users,username,' . $user->id],
            'email'               => ['nullable', 'email', 'unique:users,email,' . $user->id],
            'phone'               => ['nullable', 'string', 'max:50'],
            'position'            => ['nullable', 'string', 'max:191'],
            'password'            => ['nullable', 'string', 'min:6'],
            'role_id'             => ['nullable', 'exists:roles,id'],
            'laboratory_id'       => ['nullable', 'exists:laboratories,id'],
            'laboratory_group_id' => ['nullable', 'exists:laboratory_groups,id'],
            'is_active'           => ['nullable', 'boolean'],
        ] + $this->profileRules($user->id));
        if (array_key_exists('employee_number', $data)) {
            $data['employee_number'] = trim((string) $data['employee_number']) ?: null;
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update(\Illuminate\Support\Arr::except($data, ['kiosk_pin', 'kiosk_pin_clear']));
        $this->applyPin($user, $data);
        $this->logActivity('updated', $user, \Illuminate\Support\Arr::except($data, ['password', 'kiosk_pin']), "Foydalanuvchi yangilandi: {$user->username}");
        return response()->json($this->show($user));
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return response()->json(['message' => 'O\'zingizni o\'chira olmaysiz'], 422);
        }
        $u = $user->username;
        $user->delete();
        $this->logActivity('deleted', $user, description: "Foydalanuvchi o'chirildi: {$u}");
        return response()->json(['message' => 'O\'chirildi']);
    }
}
