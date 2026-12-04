<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AuditLogResource;
use App\Http\Resources\Api\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Platform user administration, user directory and the audit log.
 */
class AdminController extends ApiController
{
    /** GET /api/admin/users */
    public function users(): AnonymousResourceCollection
    {
        $this->authorizeTo('users:manage');

        return UserResource::collection(User::with('businessUnit')->orderBy('name')->get());
    }

    /** POST /api/admin/users → {id} */
    public function storeUser(Request $request): JsonResponse
    {
        $this->authorizeTo('users:manage');
        $b = $this->body($request);
        $email = strtolower(trim((string) ($b['email'] ?? '')));

        filter_var($email, FILTER_VALIDATE_EMAIL) || $this->fail(400, 'Enter a valid email address');
        $name = $this->text($b['name'] ?? null, 2, 'Name is required');
        mb_strlen((string) ($b['password'] ?? '')) < 12 && $this->fail(400, 'Use at least 12 characters');
        config('oyster.roles.'.($b['role'] ?? '')) || $this->fail(400, 'Unknown role');
        config("oyster.roles.{$b['role']}.scope") === 'bu' && empty($b['businessUnit']) && $this->fail(400, 'BU-scoped roles need a business unit');
        User::where('email', $email)->exists() && $this->fail(409, 'A user with that email already exists');

        $user = User::create([
            'email' => $email, 'name' => $name, 'role' => $b['role'],
            'business_unit_id' => $this->businessUnitId($b['businessUnit'] ?? null),
            'password' => $b['password'], 'mfa_enabled' => false, 'active' => true,
        ]);
        $this->logAudit('user.created', 'user', $user->id, ['email' => $email, 'role' => $user->role]);

        return response()->json(['id' => $user->id], 201);
    }

    /** PATCH /api/admin/users/{id} {name?, role?, businessUnit?, active?, unlock?, resetMfa?} → {ok} */
    public function updateUser(Request $request, int $id): JsonResponse
    {
        $actor = $this->authorizeTo('users:manage');
        $b = $this->body($request);

        if ($id === $actor->id && ((($b['active'] ?? null) === false) || (isset($b['role']) && $b['role'] !== $actor->role))) {
            $this->fail(409, 'You cannot deactivate or change the role of your own account');
        }

        /** @var User $user */
        $user = $this->findOr404(User::class, $id, 'User');
        $previousRole = $user->role;

        if (isset($b['role'])) {
            config("oyster.roles.{$b['role']}") || $this->fail(400, 'Unknown role');
            $user->role = $b['role'];
        }
        foreach (['name' => 'name', 'active' => 'active', 'mfaEnabled' => 'mfa_enabled'] as $in => $column) {
            if (array_key_exists($in, $b)) {
                $user->{$column} = $b[$in];
            }
        }
        if (array_key_exists('businessUnit', $b)) {
            $user->business_unit_id = $this->businessUnitId($b['businessUnit']);
        }
        if (! empty($b['unlock'])) {
            $user->locked_until = null;
            $user->failed_logins = 0;
        }
        if (! empty($b['resetMfa'])) {
            $user->mfa_enabled = false;
        }
        $user->save();

        if ($user->wasChanged('active') && ! $user->active) {
            $user->tokens()->delete(); // sign the user out everywhere
        }
        $this->logAudit('user.updated', 'user', $user->id, collect($b)->except('password')->all() + [
            'email' => $user->email, 'previousRole' => $previousRole,
        ]);

        return response()->json(['ok' => true]);
    }

    /** GET /api/users/lookup — people pickers (any signed-in user). */
    public function lookup(): JsonResponse
    {
        return response()->json(User::with('businessUnit')->where('active', true)->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'role' => $u->role, 'businessUnit' => $u->businessUnit?->name, 'roleLabel' => $u->role_label,
        ]));
    }

    /** GET /api/admin/audit-log?q=&before= → {rows, nextBefore} (50 per page, newest first). */
    public function auditLog(Request $request): JsonResponse
    {
        $this->authorizeTo('auditlog:read');
        $query = AuditLog::query()->orderByDesc('id');

        if ($before = (int) $request->query('before')) {
            $query->where('id', '<', $before);
        }
        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn ($w) => $w->where('action', 'like', "%$q%")->orWhere('actor_name', 'like', "%$q%")
                ->orWhere('entity_type', 'like', "%$q%")->orWhere('entity_id', 'like', "%$q%")->orWhere('detail', 'like', "%$q%"));
        }

        $rows = $query->limit(51)->get();
        $page = $rows->take(50);

        return response()->json([
            'rows' => AuditLogResource::collection($page)->resolve(),
            'nextBefore' => $rows->count() > 50 ? $page->last()->id : null,
        ]);
    }

    /** GET /api/admin/audit-log/verify → {valid, brokenAt, checked} */
    public function verifyAuditLog(): JsonResponse
    {
        $this->authorizeTo('auditlog:read');
        $result = AuditLog::verifyChain();
        $payload = ['valid' => $result['valid'], 'brokenAt' => $result['broken_at'], 'checked' => $result['checked']];
        $this->logAudit('auditlog.verified', 'audit_log', null, $payload);

        return response()->json($payload);
    }
}
