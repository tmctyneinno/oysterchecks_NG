<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Control;
use App\Models\Obligation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ObligationResource extends Resource
{
    use CommonFields;

    public static string $model = Obligation::class;

    public static string $slug = 'obligations';

    public static string $label = 'Obligations';

    public static string $singular = 'Obligation';

    public static string $icon = 'bi-journal-check';

    public static string $description = 'Regulatory and legal obligations mapped to controls, with compliance status.';

    public static array $search = ['ref', 'title', 'framework', 'regulator'];

    public static array $with = ['owner'];

    public static array $defaultSort = ['ref', 'asc'];

    public function newQuery(): Builder
    {
        return parent::newQuery()->withCount('controls');
    }

    public function columns(): array
    {
        return [
            Column::make('ref', 'Obligation')->ref()->sortable(),
            Column::make('title')->title('framework')->sortable(),
            Column::make('regulator')->sortable(),
            $this->ownerColumn(),
            Column::make('controls_count', 'Controls')->number(),
            Column::make('status')->badge('obligation_status')->sortable(),
            Column::make('next_review_at', 'Next review')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('status', 'Status', 'obligation_status'),
            Filter::enum('source_type', 'Source', 'obligation_source')->icon('bi-book'),
            Filter::enum('regulator', 'Regulator', 'regulator')->icon('bi-bank'),
            Filter::options('framework', 'Framework', fn () => Obligation::query()->distinct()->orderBy('framework')->pluck('framework', 'framework')->all())->icon('bi-collection'),
        ];
    }

    public function stats(): array
    {
        $total = max(Obligation::count(), 1);
        $compliant = Obligation::where('status', 'compliant')->count();

        return [
            ['label' => 'Compliance rate', 'value' => round($compliant / $total * 100).'%', 'icon' => 'bi-check2-all', 'tone' => 'primary'],
            ['label' => 'Compliant', 'value' => $compliant, 'icon' => 'bi-check-circle', 'tone' => 'success'],
            ['label' => 'Partial / non-compliant', 'value' => Obligation::whereIn('status', ['partial', 'non_compliant'])->count(), 'icon' => 'bi-exclamation-circle', 'tone' => 'danger'],
            ['label' => 'Unmapped', 'value' => Obligation::doesntHave('controls')->count(), 'icon' => 'bi-link-45deg', 'tone' => 'warning', 'hint' => 'No control mapped'],
        ];
    }

    public function form(): array
    {
        return [
            'Obligation' => [
                Field::text('title')->required()->col(12),
                Field::enum('source_type', 'obligation_source')->label('Source type')->required(),
                Field::text('framework')->required()->placeholder('MLR 2017, UK GDPR, FCA SYSC...'),
                Field::enum('regulator', 'regulator'),
                Field::enum('jurisdiction', 'jurisdiction')->default('UK')->required(),
                $this->ownerField()->required(),
                $this->businessUnitField(),
                Field::textarea('description'),
            ],
            'Assessment' => [
                Field::enum('status', 'obligation_status')->default('not_assessed')->required()->col(4),
                Field::date('last_assessed_at')->label('Last assessed')->col(4),
                Field::date('next_review_at')->label('Next review')->col(4),
            ],
            'Mapped controls' => [
                Field::belongsToMany('controls', Control::class, 'ref', 'name')->label('Controls satisfying this obligation'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [['title' => 'Mapped controls', 'resource' => ControlResource::class, 'query' => $record->controls()]];
    }

    public function actions(): array
    {
        return [
            Action::make('assess', 'Record assessment')->icon('bi-clipboard-data')->style('primary')
                ->fields([Field::enum('status', 'obligation_status')->label('Compliance status')->required()->col(12)])
                ->handle(fn (Obligation $o, array $d) => $o->update([
                    'status' => $d['status'], 'last_assessed_at' => now(), 'next_review_at' => now()->addMonths(6),
                ]))->success('Assessment recorded. Next review in 6 months.'),
        ];
    }
}
