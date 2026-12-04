<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AmlCase;
use App\Models\Customer;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class TransactionResource extends Resource
{
    public static string $model = Transaction::class;

    public static string $slug = 'transactions';

    public static string $label = 'Transactions';

    public static string $singular = 'Transaction';

    public static string $icon = 'bi-arrow-left-right';

    public static string $description = 'Monitored payments with counterparty screening.';

    public static array $search = ['ref', 'counterparty', 'customer.name'];

    public static array $with = ['customer'];

    public static array $defaultSort = ['occurred_at', 'desc'];

    public function title(Model $record): string
    {
        return $record->ref.' · '.money($record->amount, $record->currency);
    }

    public function subtitle(Model $record): ?string
    {
        return $record->customer?->name.' → '.$record->counterparty;
    }

    public function columns(): array
    {
        return [
            Column::make('ref', 'Transaction')->ref()->sortable(),
            Column::make('customer.name', 'Customer')->title('customer.ref'),
            Column::make('counterparty')->using(fn (Transaction $t) => new HtmlString(
                '<div class="table-user-name">'.e($t->counterparty).'</div><div class="table-user-sub">'
                .e(config('oyster.enums.country.'.$t->counterparty_country, $t->counterparty_country)).' · '.e(ucfirst($t->counterparty_risk)).' risk</div>'
            )),
            Column::make('direction')->badge('direction'),
            Column::make('amount')->money()->sortable(),
            Column::make('screening_status', 'Screening')->badge('screening_status')->sortable(),
            Column::make('occurred_at', 'Date')->datetime()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('screening_status', 'Screening', 'screening_status'),
            Filter::enum('direction', 'Direction', 'direction')->icon('bi-arrow-left-right'),
            Filter::enum('currency', 'Currency', 'currency')->icon('bi-currency-exchange'),
            Filter::options('high_risk', 'Counterparty', ['1' => 'High-risk jurisdictions'])->icon('bi-globe')
                ->query(fn (Builder $q) => $q->whereIn('counterparty_country', config('oyster.high_risk_countries'))),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Transactions (30d)', 'value' => Transaction::where('occurred_at', '>=', now()->subDays(30))->count(), 'icon' => 'bi-arrow-left-right', 'tone' => 'primary'],
            ['label' => 'Pending screening', 'value' => Transaction::where('screening_status', 'pending')->count(), 'icon' => 'bi-hourglass', 'tone' => 'warning'],
            ['label' => 'Flagged', 'value' => Transaction::where('screening_status', 'flagged')->count(), 'icon' => 'bi-flag', 'tone' => 'danger'],
            ['label' => 'Outbound value (30d)', 'value' => money(Transaction::where('direction', 'out')->where('occurred_at', '>=', now()->subDays(30))->sum('amount')), 'icon' => 'bi-cash-stack', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Payment' => [
                Field::belongsTo('customer_id', Customer::class)->label('Customer')->required()->col(12),
                Field::number('amount')->required()->rules('min:0.01')->attrs(['step' => '0.01']),
                Field::enum('currency', 'currency')->default('GBP')->required(),
                Field::enum('direction', 'direction')->required(),
                Field::datetime('occurred_at')->label('Date & time')->default(now()->format('Y-m-d\TH:i'))->required(),
            ],
            'Counterparty & screening' => [
                Field::text('counterparty')->required(),
                Field::enum('counterparty_country', 'country')->label('Counterparty country')->required(),
                Field::enum('screening_status', 'screening_status')->label('Screening status')->default('pending')->required(),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('screen', 'Record screening')->icon('bi-shield-check')->style('primary')
                ->visible(fn (Transaction $t) => $t->screening_status === 'pending')
                ->fields([Field::select('result', ['clear' => 'Clear', 'flagged' => 'Flagged'])->label('Screening result')->required()->col(12)])
                ->handle(fn (Transaction $t, array $d) => $t->update(['screening_status' => $d['result']]))
                ->success('Screening result recorded.'),

            Action::make('open-case', 'Open AML case')->icon('bi-folder-plus')->style('danger')
                ->visible(fn (Transaction $t) => ! AmlCase::where('transaction_id', $t->id)->exists())
                ->confirm('Open an AML investigation for this transaction?')
                ->handle(function (Transaction $t) {
                    $case = AmlCase::create([
                        'customer_id' => $t->customer_id, 'transaction_id' => $t->id, 'type' => 'transaction',
                        'score' => $t->counterparty_risk === 'high' ? 80 : 50, 'status' => 'new', 'opened_at' => now(),
                        'score_factors' => [['factor' => 'Opened manually from '.$t->ref, 'weight' => 0]],
                    ]);
                    $t->update(['screening_status' => 'flagged']);

                    return "Case {$case->ref} opened.";
                }),
        ];
    }
}
