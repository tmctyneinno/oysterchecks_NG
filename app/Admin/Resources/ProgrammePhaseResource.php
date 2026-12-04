<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\ProgrammePhase;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ProgrammePhaseResource extends Resource
{
    public static string $model = ProgrammePhase::class;

    public static string $slug = 'programme';

    public static string $label = 'Programme Phases';

    public static string $singular = 'Programme Phase';

    public static string $icon = 'bi-signpost-split';

    public static string $description = 'GRC implementation programme: phases, gates and sign-off.';

    public static array $search = ['name', 'gate', 'description'];

    public static array $defaultSort = ['sequence', 'asc'];

    public function newQuery(): Builder
    {
        return parent::newQuery()->with('tasks');
    }

    public function columns(): array
    {
        return [
            Column::make('sequence', '#')->using(fn ($p) => 'Phase '.$p->sequence)->sortable(),
            Column::make('name')->title('gate')->sortable(),
            Column::make('progress')->progress(),
            Column::make('tasks', 'Tasks')->using(fn ($p) => $p->tasks->where('done', true)->count().' / '.$p->tasks->count()),
            Column::make('status')->badge('phase_status')->sortable(),
            Column::make('signed_off_at', 'Signed off')->using(fn ($p) => $p->signed_off_at ? fmt_date($p->signed_off_at).' · '.$p->signed_off_by : '—'),
        ];
    }

    public function filters(): array
    {
        return [Filter::enum('status', 'Status', 'phase_status')];
    }

    public function form(): array
    {
        return [
            'Phase' => [
                Field::number('sequence')->label('Order')->required()->rules('integer', 'min:1')->col(3),
                Field::text('name')->required()->col(9),
                Field::text('gate')->label('Exit gate')->placeholder('e.g. Risk taxonomy approved by ExCo')->col(12),
                Field::enum('status', 'phase_status')->default('not_started')->required(),
                Field::textarea('description'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [['title' => 'Tasks', 'resource' => ProgrammeTaskResource::class, 'query' => $record->tasks(), 'create' => ['programme_phase_id' => $record->id]]];
    }

    public function actions(): array
    {
        return [
            Action::make('sign-off', 'Sign off phase')->icon('bi-patch-check')->style('primary')
                ->visible(fn (ProgrammePhase $p) => $p->status !== 'complete')
                ->confirm('Sign off this phase gate? This cannot be undone.')
                ->handle(function (ProgrammePhase $p) {
                    $previous = ProgrammePhase::where('sequence', '<', $p->sequence)->orderByDesc('sequence')->first();
                    if ($previous && $previous->status !== 'complete') {
                        throw new DomainException("Phase {$previous->sequence} ({$previous->name}) must be signed off first.");
                    }
                    $outstanding = $p->tasks()->where('done', false)->count();
                    if ($outstanding) {
                        throw new DomainException($outstanding.' '.str('task')->plural($outstanding).' outstanding.');
                    }
                    $p->update(['status' => 'complete', 'signed_off_at' => now(), 'signed_off_by' => Auth::guard('admin')->user()?->name]);
                })->success('Phase signed off.'),
        ];
    }
}
