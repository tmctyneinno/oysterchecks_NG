<?php

namespace App\Admin\Resources;

use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AdminResource extends Resource
{
    public static string $model = Admin::class;

    public static string $slug = 'admins';

    public static string $label = 'Super Admins';

    public static string $singular = 'Super Admin';

    public static string $icon = 'bi-person-gear';

    public static string $description = 'People with access to this back office.';

    public static array $search = ['name', 'email', 'phone'];

    public static array $defaultSort = ['name', 'asc'];

    public function subtitle(Model $record): ?string
    {
        return $record->email;
    }

    public function columns(): array
    {
        return [
            Column::make('name', 'Administrator')->person('email')->sortable(),
            Column::make('phone'),
            Column::make('is_active', 'Status')->using(fn ($a) => $a->is_active ? badge('active') : badge('suspended', null, 'Disabled')),
            Column::make('last_login_at', 'Last login')->relative()->sortable(),
            Column::make('last_login_ip', 'Last IP'),
            Column::make('created_at', 'Added')->date()->sortable(),
        ];
    }

    public function form(): array
    {
        return [
            'Administrator' => [
                Field::text('name')->label('Full name')->required(),
                Field::email('email')->required()->rules('unique:admins,email,{id}'),
                Field::text('phone')->rules('max:32'),
                Field::password('password')->rules('min:8', 'confirmed')->help('At least 8 characters. Leave blank to keep the current password.'),
                Field::password('password_confirmation')->label('Confirm password'),
                Field::toggle('is_active')->label('Can sign in')->default(true),
            ],
        ];
    }

    public function save(Model $record, array $input): Model
    {
        // password_confirmation is validation-only, never persisted.
        unset($input['password_confirmation']);

        return parent::save($record, $input);
    }

    protected function beforeSave(Model $record, array $input): void
    {
        unset($record->password_confirmation);

        if (! $record->exists && blank($input['password'] ?? null)) {
            throw ValidationException::withMessages(['password' => 'A password is required for new administrators.']);
        }
        if ($record->exists && $record->id === Auth::guard('admin')->id() && ! $record->is_active) {
            throw ValidationException::withMessages(['is_active' => 'You cannot disable your own account.']);
        }
    }

    public function deletable(Model $record): bool
    {
        return $record->id !== Auth::guard('admin')->id();
    }
}
