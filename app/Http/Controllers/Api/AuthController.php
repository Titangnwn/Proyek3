<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\GoogleAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AuthController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLogService,
        private readonly GoogleAuthService $googleAuthService
    ) {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'auth_provider' => 'local',
            'is_google_verified' => false,
            'phone' => $validated['phone'] ?? null,
            'password' => $validated['password'],
            'role' => 'user',
        ]);

        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->activityLogService->record($user, 'auth.register', 'user', $user->id, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat.',
            'data' => [
                'user' => new UserResource($user),
            ],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        $existingUser = User::query()->where('email', $credentials['email'])->first();
        if ($existingUser && ! $existingUser->hasPassword() && $existingUser->is_google_verified) {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini terdaftar menggunakan Google. Silakan login dengan tombol Google.',
            ], 422);
        }

        if (! Auth::guard('web')->attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ])) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->activityLogService->record($user, 'auth.login', 'user', $user->id, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => new UserResource($user),
            ],
        ]);
    }

    public function googleConfig(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $this->googleAuthService->isEnabled()
                ? 'Konfigurasi Login Google aktif.'
                : 'Login Google belum dikonfigurasi.',
            'data' => [
                'enabled' => $this->googleAuthService->isEnabled(),
                'client_id' => $this->googleAuthService->getClientId() ?: null,
            ],
        ]);
    }

    public function googleLogin(GoogleLoginRequest $request): JsonResponse
    {
        try {
            $googleProfile = $this->googleAuthService->verifyIdToken($request->validated('credential'));
        } catch (RuntimeException $exception) {
            $status = in_array($exception->getCode(), [401, 403, 503], true)
                ? $exception->getCode()
                : 401;

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $status);
        }

        $user = User::withTrashed()
            ->where('google_id', $googleProfile['google_id'])
            ->first();

        if (! $user) {
            $user = User::withTrashed()
                ->where('email', $googleProfile['email'])
                ->first();
        }

        if ($user && $user->trashed()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini telah dinonaktifkan.',
            ], 403);
        }

        $isNewUser = false;

        if (! $user) {
            $user = User::query()->create([
                'name' => $googleProfile['name'],
                'email' => $googleProfile['email'],
                'google_id' => $googleProfile['google_id'],
                'auth_provider' => 'google',
                'is_google_verified' => true,
                'avatar_url' => $googleProfile['avatar_url'],
                'email_verified_at' => now(),
                'password' => null,
                'role' => 'user',
            ]);
            $isNewUser = true;
        } else {
            if ($user->google_id && $user->google_id !== $googleProfile['google_id']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email ini sudah terhubung ke akun Google yang berbeda.',
                ], 409);
            }

            $user->update([
                'google_id' => $googleProfile['google_id'],
                'auth_provider' => $user->auth_provider === 'local' && $user->hasPassword()
                    ? 'google'
                    : ($user->auth_provider ?: 'google'),
                'is_google_verified' => true,
                'avatar_url' => $googleProfile['avatar_url'] ?? $user->avatar_url,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]);
        }

        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->activityLogService->record(
            $user,
            $isNewUser ? 'auth.google_register' : 'auth.google_login',
            'user',
            $user->id,
            ['is_new_user' => $isNewUser],
            $request
        );

        return response()->json([
            'success' => true,
            'message' => $isNewUser
                ? 'Akun Google berhasil dibuat dan login berhasil.'
                : 'Login dengan akun Google berhasil.',
            'data' => [
                'is_new_user' => $isNewUser,
                'user' => new UserResource($user->fresh()),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($user) {
            $this->activityLogService->record($user, 'auth.logout', 'user', $user->id, [], $request);
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil diambil.',
            'data' => [
                'user' => new UserResource($request->user()),
            ],
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if (isset($validated['email']) && $validated['email'] !== $user->email && $user->is_google_verified) {
            $validated['google_id'] = null;
            $validated['auth_provider'] = 'local';
            $validated['is_google_verified'] = false;
        }

        $user->update($validated);

        $this->activityLogService->record($user, 'auth.profile_updated', 'user', $user->id, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'data' => [
                'user' => new UserResource($user->fresh()),
            ],
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update([
            'password' => Hash::make($request->validated('password')),
        ]);

        $this->activityLogService->record($user, 'auth.password_updated', 'user', $user->id, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diperbarui.',
        ]);
    }
}
