<?php

namespace App\Http\Controllers\Api;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Sign-in for platform users. Issues a Sanctum bearer token; the web app
 * sends it as "Authorization: Bearer <token>" on every other request.
 */
class AuthController extends ApiController
{
    /** POST /api/auth/login */
    public function login(Request $request): JsonResponse
    {
        $body = $this->body($request);
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $user = User::where('email', $email)->first();

        if ($user?->is_locked) {
            $this->fail(403, 'Account locked after too many failed attempts. Try again after '.$user->locked_until->format('H:i').'.');
        }

        if (! $user || ! Hash::check((string) ($body['password'] ?? ''), $user->password)) {
            if ($user) {
                $failed = $user->failed_logins + 1;
                $user->forceFill([
                    'failed_logins' => $failed,
                    'locked_until' => $failed >= User::MAX_FAILED_LOGINS ? now()->addMinutes(User::LOCK_MINUTES) : null,
                ])->save();
            }
            $this->fail(401, 'Invalid email or password');
        }

        if (! $user->active) {
            $this->fail(403, 'Account disabled');
        }

        $user->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();
        $token = $user->createToken($body['device'] ?? 'web')->plainTextToken;
        AuditLog::byUser($user, 'auth.login', 'user', $user->id, ['role' => $user->role]);

        return response()->json([
            'next' => config("oyster.roles.{$user->role}.landing", '/dashboard'),
            'token' => $token,
            'tokenType' => 'Bearer',
            'user' => $this->profile($user),
        ]);
    }

    /** POST /api/auth/logout — revokes the token used for this request. */
    public function logout(Request $request): JsonResponse
    {
        AuditLog::byUser($this->user(), 'auth.logout', 'user', $this->user()->id);
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    /** GET /api/auth/me — the signed-in user, role and permissions. */
    public function me(): JsonResponse
    {
        return response()->json($this->profile($this->user()));
    }

    private function profile(User $user): array
    {
        $user->loadMissing('businessUnit');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'roleLabel' => $user->role_label,
            'businessUnit' => $user->businessUnit?->name,
            'scope' => config("oyster.roles.{$user->role}.scope"),
            'landing' => config("oyster.roles.{$user->role}.landing"),
            'permissions' => $user->permissions,
            'mfaEnabled' => $user->mfa_enabled,
        ];
    }
}
