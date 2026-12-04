<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\ProgrammePhase;
use App\Models\ProgrammeTask;
use DomainException;

class ProgrammeTaskResource extends Resource
{
    use CommonFields;

    public static string $model = ProgrammeTask::class;

    public static string $slug = 'programme-tasks';

    public static string $label = 'Programme Tasks';

    public static string $singular = 'Programme Task';

    public static string $icon = 'bi-check2-square';

    public static string $description = 'Deliverables within each programme phase.';

    public static array $search = ['title'];

    public static array $with = ['phase', 'owner'];

    public static array $defaultSort = ['due_at', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('title', 'Task')->title(fn ($t) => 'Phase '.$t->phase?->sequence.' · '.$t->phase?->name)->sortable(),
            $this->ownerColumn(),
            Column::make('due_at', 'Due')->date()->sortable(),
            Column::make('done', 'Status')->using(fn ($t) => $t->done ? badge('done', null, 'Done') : badge('open', null, 'Open')),
            Column::make('done_at', 'Completed')->date(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::options('programme_phase_id', 'Phase', fn () => ProgrammePhase::orderBy('sequence')->get()->mapWithKeys(fn ($p) => [$p->id => "Phase {$p->sequence} · {$p->name}"])->all())->icon('bi-signpost-split'),
            Filter::options('done', 'Status', ['0' => 'Open', '1' => 'Done']),
        ];
    }

    public function form(): array
    {
        return [
            'Task' => [
                Field::belongsTo('programme_phase_id', ProgrammePhase::class)->label('Phase')->required(),
                Field::text('title')->required(),
                $this->ownerField(),
                Field::date('due_at')->label('Due date'),
                Field::toggle('done')->label('Completed')->col(12),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('toggle', 'Toggle done')->icon('bi-check2-square')->style('primary')
                ->handle(function (ProgrammeTask $t) {
                    if ($t->phase?->status === 'complete') {
                        throw new DomainException('Phase already signed off.');
                    }
                    $t->update(['done' => ! $t->done]);
                    if ($t->done && $t->phase?->status === 'not_started') {
                        $t->phase->update(['status' => 'in_progress']);
                    }

                    return $t->done ? 'Task completed.' : 'Task reopened.';
                }),
        ];
    }
}
