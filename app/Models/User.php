<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'username', 'email', 'phone', 'position', 'password',
        'role_id', 'laboratory_id', 'laboratory_group_id',
        'locale', 'theme', 'avatar', 'is_active',
        'employee_number', 'receive_point_id', // [P49] tabel raqami, ish joyi (qabul nuqtasi)
    ];

    protected $hidden = ['password', 'remember_token', 'kiosk_pin']; // [P49] PIN xeshi hech qachon chiqmaydi

    /** [P49] Ro'yxat va formada: PIN o'rnatilganmi, foto manzili */
    protected $appends = ['has_kiosk_pin', 'photo_url'];

    public function getHasKioskPinAttribute(): bool
    {
        return ! empty($this->attributes['kiosk_pin'] ?? null);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        $path = $this->attributes['avatar'] ?? null;
        if (! $path || ! str_starts_with($path, 'user-photos/')) {
            return null;
        }

        return '/api/users/' . $this->id . '/photo?v=' . substr(md5($path), 0, 8);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    // --- Munosabatlar ---

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    public function laboratoryGroup(): BelongsTo
    {
        return $this->belongsTo(LaboratoryGroup::class);
    }

    /** [P49] Ish joyi — qabul nuqtasi */
    public function receivePoint(): BelongsTo
    {
        return $this->belongsTo(ReceivePoint::class);
    }

    // --- Ruxsat yordamchilari ---

    public function isAdmin(): bool
    {
        return optional($this->role)->name === 'admin';
    }

    /**
     * Ushbu foydalanuvchida berilgan ruxsat bormi?
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true; // admin hamma narsaga ruxsatli
        }

        if (! $this->role) {
            return false;
        }

        return $this->role->permissions
            ->pluck('name')
            ->contains($permission);
    }

    /**
     * Foydalanuvchining barcha ruxsatlari ro'yxati (name bo'yicha).
     */
    public function permissionNames(): array
    {
        if ($this->isAdmin()) {
            return Permission::pluck('name')->all();
        }

        return $this->role
            ? $this->role->permissions->pluck('name')->all()
            : [];
    }
}
