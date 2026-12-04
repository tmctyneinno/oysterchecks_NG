<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class EmployeeResource extends Resource
{
    use CommonFields;

    public static string $model = Employee::class;

    public static string $slug = 'vetting';

    public static string $label = 'Workforce Vetting';

    public static string $singular = 'Employee';

    public static string $icon = 'bi-person-badge';

    public static string $description = 'Pre-employment screening and SM&CR fitness checks for new starters.';

    public static array $search = ['ref', 'name', 'email', 'job_title'];

    public static array $with = ['businessUnit'];

    public static array $defaultSort = ['start_date', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Employee')->ref()->sortable(),
            Column::make('name')->person('job_title')->sortable(),
            $this->businessUnitColumn(),
            Column::make('start_date', 'Start date')->using(fn (Employee $e) => new HtmlString(
                e(fmt_date($e->start_date)).($e->at_risk ? '<div><span class="badge-table failed">Starts in '.max(0, $e->days_to_start).'d · not cleared</span></div>' : '')
            ))->sortable(),
            Column::make('checks_progress', 'Checks')->progress(),
            Column::make('vetting_status', 'Vetting')->badge('vetting_status')->sortable(),
            Column::make('regulated_role', 'SM&CR')->boolean(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('vetting_status', 'Vetting', 'vetting_status'),
            Filter::options('at_risk', 'At risk', ['1' => 'Starting within 7 days, not cleared'])->icon('bi-alarm')
                ->query(fn (Builder $q) => $q->where('vetting_status', '!=', 'cleared')->whereNull('terminated_at')->whereDate('start_date', '<=', now()->addDays(7))),
            Filter::options('regulated_role', 'SM&CR', ['1' => 'Regulated roles only'])->icon('bi-bank'),
            $this->businessUnitFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'In vetting', 'value' => Employee::whereIn('vetting_status', ['pending', 'in_progress'])->count(), 'icon' => 'bi-hourglass-split', 'tone' => 'primary'],
            ['label' => 'At risk (≤ 7 days)', 'value' => Employee::where('vetting_status', '!=', 'cleared')->whereNull('terminated_at')->whereDate('start_date', '<=', now()->addDays(7))->count(), 'icon' => 'bi-alarm', 'tone' => 'danger'],
            ['label' => 'Cleared', 'value' => Employee::where('vetting_status', 'cleared')->count(), 'icon' => 'bi-person-check', 'tone' => 'success'],
            ['label' => 'Failed', 'value' => Employee::where('vetting_status', 'failed')->count(), 'icon' => 'bi-person-x', 'tone' => 'warning'],
        ];
    }

    public function form(): array
    {
        return [
            'Employee' => [
                Field::text('name')->required(),
                Field::email('email'),
                Field::text('job_title')->label('Job title')->required(),
                $this->businessUnitField(),
                Field::date('start_date')->label('Start date'),
                Field::toggle('regulated_role')->label('SM&CR regulated role'),
            ],
            'Vetting' => [
                Field::enum('vetting_status', 'vetting_status')->label('Vetting status')->default('pending')->required(),
                Field::date('terminated_at')->label('Offer withdrawn / terminated'),
                Field::enumMany('checks_completed', 'vetting_check')->label('Checks completed'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [['title' => 'System access', 'resource' => AccessAccountResource::class, 'query' => $record->accessAccounts(), 'create' => ['employee_id' => $record->id, 'holder_name' => $record->name]]];
    }

    public function actions(): array
    {
        return [
            Action::make('clear', 'Clear vetting')->icon('bi-person-check')->style('primary')
                ->visible(fn (Employee $e) => $e->vetting_status !== 'cleared')
                ->confirm('Confirm all pre-employment checks are satisfactory?')
                ->handle(fn (Employee $e) => $e->update(['vetting_status' => 'cleared', 'checks_completed' => array_keys(enum_options('vetting_check'))]))
                ->success('Vetting cleared.'),
            Action::make('fail', 'Fail vetting')->icon('bi-person-x')->style('outline-danger')
                ->visible(fn (Employee $e) => in_array($e->vetting_status, ['pending', 'in_progress'], true))
                ->fields([Field::textarea('reason')->label('Reason')->required()->rules('min:5')])
                ->handle(fn (Employee $e) => $e->update(['vetting_status' => 'failed']))
                ->success('Vetting failed. Ensure no system access is provisioned.'),
        ];
    }
}
