<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Policy;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;

class PolicyResource extends Resource
{
    use CommonFields;

    public static string $model = Policy::class;

    public static string $slug = 'policies';

    public static string $label = 'Policies';

    public static string $singular = 'Policy';

    public static string $icon = 'bi-file-earmark-text';

    public static string $description = 'Governance policies with version control, approval workflow and staff attestation.';

    public static array $search = ['ref', 'title', 'summary'];

    public static array $with = ['owner', 'approvedBy'];

    public static array $defaultSort = ['ref', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Policy')->ref()->sortable(),
            Column::make('title')->title(fn (Policy $p) => implode(', ', $p->frameworks ?? []))->sortable(),
            $this->ownerColumn(),
            Column::make('version')->using(fn (Policy $p) => 'v'.$p->version)->sortable(),
            Column::make('status')->badge('policy_status')->sortable(),
            Column::make('ack_rate', 'Attestation')->progress(),
            Column::make('review_date', 'Review due')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('status', 'Status', 'policy_status'),
            $this->ownerFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Approved', 'value' => Policy::where('status', 'approved')->count(), 'icon' => 'bi-patch-check', 'tone' => 'success'],
            ['label' => 'Awaiting approval', 'value' => Policy::where('status', 'in_review')->count(), 'icon' => 'bi-hourglass-split', 'tone' => 'warning'],
            ['label' => 'Drafts', 'value' => Policy::where('status', 'draft')->count(), 'icon' => 'bi-pencil-square', 'tone' => 'info'],
            ['label' => 'Review overdue', 'value' => Policy::where('status', 'approved')->where('review_date', '<', now())->count(), 'icon' => 'bi-alarm', 'tone' => 'danger'],
        ];
    }

    public function form(): array
    {
        return [
            'Policy' => [
                Field::text('title')->required()->col(12),
                $this->ownerField()->required(),
                Field::enum('jurisdiction', 'jurisdiction')->default('UK')->required(),
                Field::tags('frameworks')->help('Comma separated, e.g. MLR 2017, POCA 2002'),
                Field::textarea('summary'),
            ],
            'Lifecycle' => [
                Field::enum('status', 'policy_status')->default('draft')->required()->col(4),
                Field::number('version')->default(1)->required()->rules('integer', 'min:1')->col(4),
                Field::date('review_date')->label('Next review')->col(4),
                Field::belongsTo('approved_by_id', User::class)->label('Approved by'),
                Field::date('approved_at')->label('Approved on'),
            ],
            'Attestation' => [
                Field::number('ack_count')->label('Staff attested')->default(0)->rules('integer', 'min:0'),
                Field::number('ack_target')->label('Staff required to attest')->default(0)->rules('integer', 'min:0'),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        return [
            'Attestation' => "{$record->ack_count} of {$record->ack_target} ({$record->ack_rate}%)",
            'Approved' => $record->approvedBy ? $record->approvedBy->name.' on '.fmt_date($record->approved_at) : '—',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('submit', 'Submit for approval')->icon('bi-send')->style('primary')
                ->visible(fn (Policy $p) => $p->status === 'draft')
                ->handle(fn (Policy $p) => $p->update(['status' => 'in_review']))
                ->success('Policy submitted for approval.'),

            Action::make('approve', 'Approve')->icon('bi-patch-check')->style('secondary')
                ->visible(fn (Policy $p) => $p->status === 'in_review')
                ->fields([Field::belongsTo('approved_by_id', User::class)->label('Approver')->required()->col(12)
                    ->help('Policy owners cannot approve their own policy.')])
                ->handle(function (Policy $p, array $d) {
                    if ((int) $d['approved_by_id'] === (int) $p->owner_id) {
                        throw new DomainException('Policy owners cannot approve their own policy.');
                    }
                    $p->update([
                        'status' => 'approved', 'approved_by_id' => $d['approved_by_id'], 'approved_at' => now(),
                        'review_date' => $p->review_date ?? now()->addYear(), 'ack_count' => 0,
                    ]);
                })->success('Policy approved. Attestation campaign restarted.'),

            Action::make('reject', 'Return to draft')->icon('bi-arrow-return-left')->style('outline-danger')
                ->visible(fn (Policy $p) => $p->status === 'in_review')
                ->fields([Field::textarea('note')->label('Reason')->required()->rules('min:3')])
                ->handle(fn (Policy $p) => $p->update(['status' => 'draft']))
                ->success('Policy returned to the owner.'),

            Action::make('new-version', 'New version')->icon('bi-files')
                ->visible(fn (Policy $p) => $p->status === 'approved')
                ->fields([Field::textarea('note')->label('What is changing?')->required()->rules('min:3')])
                ->handle(function (Policy $p) {
                    $p->update(['status' => 'draft', 'version' => $p->version + 1, 'approved_by_id' => null, 'approved_at' => null]);

                    return "Version {$p->version} drafted.";
                }),

            Action::make('retire', 'Retire')->icon('bi-archive')->style('outline-danger')
                ->visible(fn (Policy $p) => $p->status === 'approved')
                ->fields([Field::textarea('note')->label('Reason for retirement')->required()->rules('min:3')])
                ->handle(fn (Policy $p) => $p->update(['status' => 'retired']))
                ->success('Policy retired.'),
        ];
    }
}
