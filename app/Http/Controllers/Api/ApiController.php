<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BusinessUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Base for every OysterChecks API controller.
 *
 * Errors are thrown as HttpExceptions and rendered as
 * {"statusCode": 400, "statusMessage": "...", "message": "..."} (see bootstrap/app.php),
 * using the same status codes and wording as the web app's own API contract.
 */
abstract class ApiController extends Controller
{
    protected function user(): User
    {
        /** @var User $user */
        $user = request()->user();

        return $user;
    }

    /** Require one or more permissions (403 "Your role does not permit: x"). */
    protected function authorizeTo(string ...$permissions): User
    {
        $user = $this->user();
        $missing = array_values(array_filter($permissions, fn ($p) => ! $user->hasPermission($p)));

        if ($missing) {
            $this->fail(403, 'Your role does not permit: '.implode(', ', $missing));
        }

        return $user;
    }

    protected function fail(int $status, string $message): never
    {
        throw new HttpException($status, $message);
    }

    /** Trimmed string of at least $min characters, or 400 with $message. */
    protected function text(mixed $value, int $min, string $message): string
    {
        if (! is_string($value) || mb_strlen(trim($value)) < $min) {
            $this->fail(400, $message);
        }

        return trim($value);
    }

    /** 400 "Field Name is required" for the first missing key. */
    protected function requireFields(array $body, string ...$keys): void
    {
        foreach ($keys as $key) {
            $v = $body[$key] ?? null;
            if ($v === null || (is_string($v) && trim($v) === '')) {
                $this->fail(400, str($key)->snake(' ')->ucfirst().' is required');
            }
        }
    }

    /** Value must be one of the domain enum keys. */
    protected function oneOf(mixed $value, string $enum, string $label): string
    {
        if (! array_key_exists((string) $value, enum_options($enum))) {
            $this->fail(400, "Unknown $label: ".(is_scalar($value) ? $value : 'value'));
        }

        return (string) $value;
    }

    protected function userExists(mixed $id, string $message = 'Unknown user'): int
    {
        if (! $id || ! User::whereKey($id)->exists()) {
            $this->fail(400, $message);
        }

        return (int) $id;
    }

    /** Business unit name (as the web app sends it) → id. */
    protected function businessUnitId(?string $name): ?int
    {
        if ($name === null || $name === '') {
            return null;
        }

        return BusinessUnit::where('name', $name)->value('id') ?? $this->fail(400, "Unknown business unit: $name");
    }

    /** Limit a query to the user's business unit for BU-scoped roles. */
    protected function scoped(Builder $query, string $column = 'business_unit_id'): Builder
    {
        $user = $this->user();

        return $user->isBuScoped() ? $query->where($column, $user->business_unit_id) : $query;
    }

    /** 404 when a BU-scoped user reaches outside their business unit. */
    protected function assertInScope(Model $record, string $label): void
    {
        $user = $this->user();
        if ($user->isBuScoped() && $record->business_unit_id !== null && $record->business_unit_id !== $user->business_unit_id) {
            $this->fail(404, "$label not found");
        }
    }

    /** Find a record or 404 "<Label> not found". */
    protected function findOr404(string $model, mixed $id, string $label): Model
    {
        return $model::find($id) ?? $this->fail(404, "$label not found");
    }

    protected function logAudit(string $action, ?string $entityType = null, mixed $entityId = null, array $detail = []): void
    {
        AuditLog::byUser($this->user(), $action, $entityType, $entityId, $detail);
    }

    protected function body(Request $request): array
    {
        return $request->json()->all() ?: $request->all();
    }
}
