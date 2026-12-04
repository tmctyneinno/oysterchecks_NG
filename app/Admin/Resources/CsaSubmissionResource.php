<?php

namespace App\Admin\Resources;

use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Control;
use App\Models\CsaSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class CsaSubmissionResource extends Resource
{
    use CommonFields;

    public static string $model = CsaSubmission::class;

    public static string $slug = 'csa';

    public static string $label = 'Control Self-Assessment';

    public static string $singular = 'CSA Submission';

    public static string $icon = 'bi-person-check';

    public static string $description = 'First-line attestations on control operation, compared against tested effectiveness.';

    public static array $search = ['period', 'comment', 'control.name', 'control.ref'];

    public static array $with = ['control', 'businessUnit', 'submittedBy'];

    public static array $defaultSort = ['due_at', 'desc'];

    public function title(Model $record): string
    {
        return ($record->control?->ref ?? 'CSA').' · '.$record->period;
    }

    public function subtitle(Model $record): ?string
    {
        return $record->control?->name;
    }

    public function columns(): array
    {
        return [
            Column::make('control.ref', 'Control')->ref(),
            Column::make('control.name', 'Control name')->title('period'),
            $this->businessUnitColumn(),
            Column::make('due_at', 'Due')->date()->sortable(),
            Column::make('submitted_at', 'Submitted')->using(fn (CsaSubmission $s) => $s->submitted_at
                ? fmt_date($s->submitted_at)
                : ($s->is_overdue ? badge('overdue') : badge('pending'))),
            $this->ownerColumn('submittedBy', 'Submitted by'),
            Column::make('result', 'Self-assessed')->badge('csa_result'),
            Column::make('divergent', 'Divergence')->using(fn (CsaSubmission $s) => $s->divergent
                ? new HtmlString('<span class="badge-table pending" title="Differs from tested effectiveness">Divergent</span>')
                : '—'),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::options('period', 'Period', fn () => CsaSubmission::query()->distinct()->orderByDesc('period')->pluck('period', 'period')->all())->icon('bi-calendar3'),
            Filter::enum('result', 'Result', 'csa_result'),
            Filter::options('state', 'Submission', ['submitted' => 'Submitted', 'outstanding' => 'Outstanding', 'overdue' => 'Overdue'])->icon('bi-inbox')
                ->query(fn (Builder $q, $v) => match ($v) {
                    'submitted' => $q->whereNotNull('submitted_at'),
                    'outstanding' => $q->whereNull('submitted_at'),
                    default => $q->whereNull('submitted_at')->where('due_at', '<', now()),
                }),
            $this->businessUnitFilter(),
        ];
    }

    public function form(): array
    {
        return [
            'Assessment' => [
                Field::belongsTo('control_id', Control::class)->label('Control')->required()->col(12),
                $this->businessUnitField(),
                Field::text('period')->required()->placeholder('YYYY-MM')->rules('regex:/^\d{4}-\d{2}$/')->default(now()->format('Y-m')),
                Field::date('due_at')->label('Due date'),
            ],
            'Submission' => [
                Field::datetime('submitted_at')->label('Submitted at'),
                Field::belongsTo('submitted_by_id', User::class)->label('Submitted by'),
                Field::enum('result', 'csa_result')->label('Self-assessed result')->placeholder('Not yet submitted'),
                Field::textarea('comment'),
            ],
        ];
    }
}
