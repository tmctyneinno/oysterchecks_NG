<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Risk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RiskResource extends Resource
{
    use CommonFields;

    public static string $model = Risk::class;

    public static string $slug = 'risks';

    public static string $label = 'Risk Register';

    public static string $singular = 'Risk';

    public static string $icon = 'bi-shield-exclamation';

    public static string $description = 'Enterprise risks scored on a 5×5 impact / likelihood matrix, with treatment plans.';

    public static array $search = ['ref', 'title', 'category', 'description'];

    public static array $with = ['owner', 'businessUnit'];

    public static array $defaultSort = ['ref', 'asc'];

    public function newQuery(): Builder
    {
        return parent::newQuery()->withCount(['controls', 'kris']);
    }

    public function columns(): array
    {
        return [
            Column::make('ref', 'Risk')->ref()->sortable(),
            Column::make('title')->title('category')->sortable(),
            $this->ownerColumn(),
            $this->businessUnitColumn(),
            Column::make('inherent_score', 'Inherent')->using(fn (Risk $r) => score_badge($r->inherent_score)),
            Column::make('residual_score', 'Residual')->using(fn (Risk $r) => score_badge($r->residual_score)),
            Column::make('controls_count', 'Controls')->number(),
            Column::make('treatment')->enum('risk_treatment'),
            Column::make('last_reviewed_at', 'Reviewed')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('category', 'Category', 'risk_category')->icon('bi-tags'),
            Filter::options('band', 'Inherent band', enum_options('risk_band'))->icon('bi-speedometer2')
                ->query(fn (Builder $q, $band) => match ($band) {
                    'critical' => $q->whereRaw('impact * likelihood >= 15'),
                    'high' => $q->whereRaw('impact * likelihood between 10 and 14'),
                    'moderate' => $q->whereRaw('impact * likelihood between 5 and 9'),
                    default => $q->whereRaw('impact * likelihood < 5'),
                }),
            Filter::enum('treatment', 'Treatment', 'risk_treatment')->icon('bi-bandaid'),
            Filter::enum('status', 'Status', 'risk_status'),
            $this->businessUnitFilter(),
        ];
    }

    public function stats(): array
    {
        $risks = Risk::withCount('controls')->get();

        return [
            ['label' => 'Risks on register', 'value' => $risks->count(), 'icon' => 'bi-shield-exclamation', 'tone' => 'primary'],
            ['label' => 'Critical inherent', 'value' => $risks->filter(fn ($r) => $r->inherent_band === 'critical')->count(), 'icon' => 'bi-fire', 'tone' => 'danger'],
            ['label' => 'Control gaps', 'value' => $risks->where('controls_count', 0)->count(), 'icon' => 'bi-shield-slash', 'tone' => 'warning', 'hint' => 'Risks with no mapped control'],
            ['label' => 'Escalated to board', 'value' => $risks->where('escalated_to_board', true)->count(), 'icon' => 'bi-people', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Risk details' => [
                Field::text('title')->required()->col(12),
                Field::enum('category', 'risk_category')->required(),
                Field::enum('status', 'risk_status')->default('open')->required(),
                $this->ownerField()->required(),
                $this->businessUnitField(),
                Field::textarea('description')->placeholder('Cause, event and consequence...'),
            ],
            'Assessment (5×5 matrix)' => [
                Field::enum('impact', 'scale')->required(),
                Field::enum('likelihood', 'scale')->label('Inherent likelihood')->required()
                    ->help('Residual risk is calculated automatically from the effectiveness of mapped controls.'),
            ],
            'Treatment' => [
                Field::enum('treatment', 'risk_treatment')->default('mitigate')->required(),
                Field::date('treatment_due_at')->label('Treatment due'),
                Field::textarea('treatment_plan')->label('Treatment plan'),
                Field::date('last_reviewed_at')->label('Last reviewed'),
                Field::toggle('escalated_to_board')->label('Escalated to board'),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        return [
            'Inherent' => score_badge($record->inherent_score),
            'Residual' => score_badge($record->residual_score),
            'Control gap' => $record->controls()->exists() ? 'No' : 'Yes. No controls mapped',
        ];
    }

    public function related(Model $record): array
    {
        return [
            ['title' => 'Key risk indicators', 'resource' => KriResource::class, 'query' => $record->kris(), 'create' => ['risk_id' => $record->id]],
            ['title' => 'Mapped controls', 'resource' => ControlResource::class, 'query' => $record->controls()],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('review', 'Mark reviewed')->icon('bi-calendar-check')->style('primary')
                ->handle(fn (Risk $r) => $r->update(['last_reviewed_at' => now()]))
                ->success('Risk review recorded.'),
            Action::make('escalate-board', 'Escalate to board')->icon('bi-arrow-up-circle')->style('warning')
                ->visible(fn (Risk $r) => ! $r->escalated_to_board)
                ->confirm('Escalate this risk to the board risk committee?')
                ->handle(fn (Risk $r) => $r->update(['escalated_to_board' => true]))
                ->success('Risk escalated to the board.'),
            Action::make('de-escalate', 'Remove from board pack')->icon('bi-arrow-down-circle')
                ->visible(fn (Risk $r) => $r->escalated_to_board)
                ->handle(fn (Risk $r) => $r->update(['escalated_to_board' => false]))
                ->success('Risk removed from the board pack.'),
        ];
    }
}
