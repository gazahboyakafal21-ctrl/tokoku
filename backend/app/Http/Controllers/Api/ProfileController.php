<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');

        return response()->json([
            'message' => 'Profil berhasil diambil.',
            'user' => $user,
            'profile' => $user->profile,
            'avatar_url' => $user->profile?->avatar_path
                ? Storage::disk('public')->url($user->profile->avatar_path)
                : null,
        ]);
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $profile = $request->user()->profile()->firstOrNew();
        $oldPath = $profile->avatar_path;
        $path = $validated['avatar']->store('avatars', 'public');

        if (! $path) {
            abort(500, 'Foto profil gagal disimpan.');
        }

        $profile->avatar_path = $path;
        $profile->save();

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'message' => 'Foto profil berhasil diperbarui.',
            'profile' => $profile,
            'avatar_url' => Storage::disk('public')->url($path),
        ]);
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;

        if ($profile?->avatar_path) {
            $path = $profile->avatar_path;
            $profile->avatar_path = null;
            $profile->save();
            Storage::disk('public')->delete($path);
        }

        return response()->json([
            'message' => 'Foto profil berhasil dihapus.',
            'avatar_url' => null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('user_profiles', 'username')
                    ->ignore($profile?->id),
            ],
            'bio' => ['nullable', 'string', 'max:1000'],
        ]);

        $user->update([
            'name' => $validated['name'],
        ]);

        $profile = $user->profile()->firstOrNew();
        $profile->fill([
            'username' => $validated['username'] ?? null,
            'bio' => $validated['bio'] ?? null,
        ]);
        $profile->save();

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'user' => $user->fresh(),
            'profile' => $profile,
        ]);
    }

    public function updatePhone(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $phone = preg_replace('/[\s().-]+/', '', trim($validated['phone']));

        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62'.$phone;
        } elseif (str_starts_with($phone, '+62')) {
            $phone = substr($phone, 1);
        }

        if (! preg_match('/^62[0-9]{8,13}$/', $phone)) {
            throw ValidationException::withMessages([
                'phone' => ['Format nomor HP tidak valid. Gunakan nomor Indonesia, misalnya 0812xxxxxxxx.'],
            ]);
        }

        $normalized = '+'.$phone;
        $user = $request->user();

        $used = DB::table('user_profiles')
            ->where('phone', $normalized)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($used) {
            throw ValidationException::withMessages([
                'phone' => ['Nomor HP tersebut sudah digunakan akun lain.'],
            ]);
        }

        $profile = $user->profile()->firstOrNew();
        $profile->fill([
            'phone' => $normalized,
            'phone_verified_at' => now(),
        ]);
        $profile->save();

        return response()->json([
            'message' => 'Nomor HP kontak berhasil diperbarui.',
            'profile' => $profile,
            'phone' => $normalized,
        ]);
    }
}
