<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AccessAccount;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AccessAccountResource extends Resource
{
    public static string $model = AccessAccount::class;

    public static string $slug = 'access-reviews';

    public static string $label = 'Access Reviews';

    public static string $singular = 'Access Account';

    public static string $icon = 'bi-key';

    public static string $description = 'User access recertification. Privileged accounts are reviewed every 90 days.';

    public static array $search = ['account', 'holder_name', 'system'];

    public static array $with = ['reviewedBy'];

    public static array $defaultSort = ['last_reviewed_at', 'asc'];

    public function title(Model $record): string
    {
        return $record->account.' @ '.$record->system;
    }

    public function subtitle(Model $record): ?string
    {
        return $record->holder_name;
    }

    public function columns(): array
    {
        return [
            Column::make('account')->title('system')->sortable(),
            Column::make('holder_name', 'Holder')->person()->sortable(),
            Column::make('groups')->using(fn (AccessAccount $a) => implode(', ', $a->groups ?? []) ?: '—'),
            Column::make('privileged')->boolean(),
            Column::make('last_reviewed_at', 'Last review')->relative()->sortable(),
            Column::make('overdue', 'Review status')->using(fn (AccessAccount $a) => $a->overdue ? badge('overdue') : badge('done', null, 'In date')),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('system', 'System', 'system')->icon('bi-hdd-network'),
            Filter::options('privileged', 'Privileged', ['1' => 'Privileged only'])->icon('bi-shield-lock'),
            Filter::options('overdue', 'Review', ['1' => 'Overdue (> 90 days)'])->icon('bi-alarm')
                ->query(fn (Builder $q) => $q->where('privileged', true)->where(fn ($w) => $w->whereNull('last_reviewed_at')->orWhere('last_reviewed_at', '<', now()->subDays(90)))),
        ];
    }

    public function stats(): array
    {
        $overdue = AccessAccount::where('privileged', true)->where(fn ($w) => $w->whereNull('last_reviewed_at')->orWhere('last_reviewed_at', '<', now()->subDays(90)))->count();

        return [
            ['label' => 'Accounts', 'value' => AccessAccount::count(), 'icon' => 'bi-person-lines-fill', 'tone' => 'primary'],
            ['label' => 'Privileged', 'value' => AccessAccount::where('privileged', true)->count(), 'icon' => 'bi-shield-lock', 'tone' => 'warning'],
            ['label' => 'Reviews overdue', 'value' => $overdue, 'icon' => 'bi-alarm', 'tone' => 'danger'],
            ['label' => 'Reviewed (30 days)', 'value' => AccessAccount::where('last_reviewed_at', '>=', now()->subDays(30))->count(), 'icon' => 'bi-check2-circle', 'tone' => 'success'],
        ];
    }

    public function form(): array
    {
        return [
            'Account' => [
                Field::text('account')->label('Account name')->required(),
                Field::enum('system', 'system')->required(),
                Field::text('holder_name')->label('Account holder')->required(),
                Field::belongsTo('employee_id', Employee::class)->label('Linked employee'),
                Field::tags('groups')->label('Groups / entitlements')->help('Comma separated'),
                Field::toggle('privileged')->label('Privileged account')->col(12),
            ],
            'Last review' => [
                Field::date('last_reviewed_at')->label('Reviewed on'),
                Field::belongsTo('reviewed_by_id', User::class)->label('Reviewed by'),
                Field::textarea('review_note')->label('Review note'),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('review', 'Review access')->icon('bi-person-check')->style('primary')
                ->fields([
                    Field::enum('decision', 'access_decision')->required()->col(6),
                    Field::belongsTo('reviewed_by_id', User::class)->label('Reviewer')->required()->col(6),
                    Field::textarea('note')->label('Review note')->required()->rules('min:5'),
                ])
                ->handle(function (AccessAccount $a, array $d) {
                    $a->update([
                        'last_reviewed_at' => now(), 'reviewed_by_id' => $d['reviewed_by_id'], 'review_note' => $d['note'],
                        ...($d['decision'] === 'revoke' ? ['privileged' => false, 'groups' => []] : []),
                    ]);

                    return $d['decision'] === 'revoke' ? 'Access revoked.' : 'Access recertified.';
                }),
        ];
    }
}
