<?php

namespace App\Admin\Resources;

use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Control;
use App\Models\ControlTest;
use Illuminate\Database\Eloquent\Model;

class ControlTestResource extends Resource
{
    public static string $model = ControlTest::class;

    public static string $slug = 'control-tests';

    public static string $label = 'Control Tests';

    public static string $singular = 'Control Test';

    public static string $icon = 'bi-clipboard2-check';

    public static string $description = 'Automated and manual test results for every control.';

    public static array $search = ['tester', 'notes', 'control.name', 'control.ref'];

    public static array $with = ['control'];

    public static array $defaultSort = ['tested_at', 'desc'];

    public function title(Model $record): string
    {
        return 'Test of '.$record->control?->ref.' on '.fmt_date($record->tested_at);
    }

    public function subtitle(Model $record): ?string
    {
        return $record->control?->name;
    }

    public function columns(): array
    {
        return [
            Column::make('control.ref', 'Control')->ref(),
            Column::make('control.name', 'Control name')->title(),
            Column::make('result')->badge('test_result')->sortable(),
            Column::make('method')->enum('test_method')->sortable(),
            Column::make('tester', 'Tested by')->using(fn ($t) => $t->tester ?? 'Automated engine'),
            Column::make('tested_at', 'Tested')->datetime()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('result', 'Result', 'test_result'),
            Filter::enum('method', 'Method', 'test_method')->icon('bi-gear'),
        ];
    }

    public function form(): array
    {
        return [
            'Test' => [
                Field::belongsTo('control_id', Control::class)->label('Control')->required()->col(12),
                Field::enum('result', 'test_result')->required(),
                Field::enum('method', 'test_method')->required(),
                Field::datetime('tested_at')->label('Tested at')->default(now()->format('Y-m-d\TH:i'))->required(),
                Field::text('tester')->label('Tested by'),
                Field::textarea('notes'),
            ],
        ];
    }
}
