<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * [Paket 49] Foydalanuvchi fotosi. Fayl ichki diskda (storage/app/user-photos) — public papkaga chiqmaydi,
 * faqat tizimga kirgan foydalanuvchiga shu manzil orqali beriladi (storage:link shart emas).
 */
class UserProfileController extends Controller
{
    use LogsActivity;

    public function photo(User $user)
    {
        $path = $user->avatar;
        abort_unless($path && str_starts_with($path, 'user-photos/') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function uploadPhoto(Request $request, User $user)
    {
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);
        $file = $request->file('photo');
        $path = $file->storeAs('user-photos', $user->id . '-' . substr(sha1((string) microtime(true)), 0, 8) . '.' . strtolower($file->getClientOriginalExtension() ?: 'jpg'), 'local');
        $old = $user->avatar;
        $user->forceFill(['avatar' => $path])->save();
        if ($old && $old !== $path && str_starts_with($old, 'user-photos/')) {
            Storage::disk('local')->delete($old);
        }
        $this->logActivity('updated', $user, null, "Foydalanuvchi fotosi yangilandi: {$user->username}");

        return response()->json(['photo_url' => $user->fresh()->photo_url]);
    }

    public function deletePhoto(User $user)
    {
        $old = $user->avatar;
        if ($old && str_starts_with($old, 'user-photos/')) {
            Storage::disk('local')->delete($old);
            $user->forceFill(['avatar' => null])->save();
            $this->logActivity('updated', $user, null, "Foydalanuvchi fotosi o'chirildi: {$user->username}");
        }

        return response()->json(['photo_url' => null]);
    }
}
