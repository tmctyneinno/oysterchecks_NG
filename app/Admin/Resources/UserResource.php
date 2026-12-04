<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserResource extends Resource
{
    use CommonFields;

    public static string $model = User::class;

    public static string $slug = 'users';

    public static string $label = 'Platform Users';

    public static string $singular = 'User';

    public static string $icon = 'bi-people';

    public static string $description = 'People who sign in to the OysterChecks app, their role, scope and account security.';

    public static array $search = ['name', 'email', 'job_title'];

    public static array $with = ['businessUnit'];

    public static array $defaultSort = ['name', 'asc'];

    public function subtitle(Model $record): ?string
    {
        return $record->email;
    }

    public function columns(): array
    {
        return [
            Column::make('name', 'User')->person('email')->sortable(),
            Column::make('role')->using(fn (User $u) => new HtmlString(
                '<div class="table-user-name">'.e($u->role_label).'</div><div class="table-user-sub">'.e($u->role).'</div>'
            ))->sortable(),
            $this->businessUnitColumn(),
            Column::make('mfa_enabled', 'MFA')->boolean(),
            Column::make('active', 'Status')->using(fn (User $u) => match (true) {
                ! $u->active => badge('suspended', null, 'Disabled'),
                $u->is_locked => badge('failed', null, 'Locked'),
                default => badge('active', null, 'Active'),
            }),
            Column::make('last_login_at', 'Last login')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::options('role', 'Role', fn () => collect(config('oyster.roles'))->map->label->all())->icon('bi-person-badge'),
            Filter::options('active', 'Status', ['1' => 'Active', '0' => 'Disabled']),
            $this->businessUnitFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Users', 'value' => User::count(), 'icon' => 'bi-people', 'tone' => 'primary'],
            ['label' => 'Active (30 days)', 'value' => User::where('last_login_at', '>=', now()->subDays(30))->count(), 'icon' => 'bi-activity', 'tone' => 'success'],
            ['label' => 'Without MFA', 'value' => User::where('mfa_enabled', false)->where('active', true)->count(), 'icon' => 'bi-shield-exclamation', 'tone' => 'warning'],
            ['label' => 'Locked / disabled', 'value' => User::where(fn ($q) => $q->where('active', false)->orWhere('locked_until', '>', now()))->count(), 'icon' => 'bi-lock', 'tone' => 'danger'],
        ];
    }

    public function form(): array
    {
        return [
            'Profile' => [
                Field::text('name')->label('Full name')->required()->rules('min:2'),
                Field::email('email')->label('Email address')->required()->rules('unique:users,email,{id}'),
                Field::text('job_title')->label('Job title'),
                Field::text('phone')->rules('max:32'),
            ],
            'Role & access' => [
                Field::select('role', fn () => collect(config('oyster.roles'))->map->label->all())->required()
                    ->help('Determines landing page and permissions in the web app.'),
                $this->businessUnitField()->help('Required for BU-scoped roles (1st Line BU Manager).'),
                Field::password('password')->label('Password')->rules('min:12')->help('At least 12 characters. Leave blank to keep the current password.'),
                Field::toggle('active')->label('Account active')->default(true),
                Field::toggle('mfa_enabled')->label('MFA enrolled'),
            ],
        ];
    }

    protected function beforeSave(Model $record, array $input): void
    {
        if (config("oyster.roles.{$record->role}.scope") === 'bu' && ! $record->business_unit_id) {
            throw ValidationException::withMessages(['business_unit_id' => 'BU-scoped roles need a business unit.']);
        }
        if (! $record->exists && blank($input['password'] ?? null)) {
            throw ValidationException::withMessages(['password' => 'A password is required for new users.']);
        }
    }

    public function summary(Model $record): array
    {
        $perms = collect($record->permissions)
            ->map(fn ($p) => '<span class="perm-chip" title="'.e($p).'">'.e(config("oyster.permissions.$p", $p)).'</span>')
            ->implode(' ');

        return [
            'Landing page' => config("oyster.roles.{$record->role}.landing", '—'),
            'Data scope' => config("oyster.roles.{$record->role}.scope") === 'bu' ? 'Own business unit only' : 'All business units',
            'Restricted from' => config("oyster.roles.{$record->role}.restricted", '—'),
            'Permissions' => new HtmlString($perms ?: '—'),
            'Failed logins' => $record->failed_logins.($record->is_locked ? ' · locked until '.$record->locked_until->format('M d H:i') : ''),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('unlock', 'Unlock')->icon('bi-unlock')->style('primary')
                ->visible(fn (User $u) => $u->is_locked)
                ->handle(fn (User $u) => $u->update(['locked_until' => null, 'failed_logins' => 0]))
                ->success('Account unlocked.'),
            Action::make('reset-password', 'Reset password')->icon('bi-key')
                ->confirm('Generate a new temporary password for this user?')
                ->handle(function (User $u) {
                    $password = Str::password(16, symbols: false);
                    $u->update(['password' => $password, 'failed_logins' => 0, 'locked_until' => null]);

                    return "Temporary password: {$password} (share it securely; it is not shown again).";
                }),
            Action::make('reset-mfa', 'Reset MFA')->icon('bi-shield-x')->style('warning')
                ->visible(fn (User $u) => $u->mfa_enabled)
                ->confirm('Reset MFA? The user must re-enrol at next sign-in.')
                ->handle(fn (User $u) => $u->update(['mfa_enabled' => false]))
                ->success('MFA reset.'),
            Action::make('deactivate', 'Disable account')->icon('bi-person-slash')->style('outline-danger')
                ->visible(fn (User $u) => $u->active)
                ->confirm('Disable this account? The user will be signed out of the app.')
                ->handle(fn (User $u) => $u->update(['active' => false]))
                ->success('Account disabled.'),
            Action::make('activate', 'Enable account')->icon('bi-person-check')->style('secondary')
                ->visible(fn (User $u) => ! $u->active)
                ->handle(fn (User $u) => $u->update(['active' => true]))
                ->success('Account enabled.'),
        ];
    }
}
