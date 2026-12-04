<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Customer;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class CustomerResource extends Resource
{
    use CommonFields;

    public static string $model = Customer::class;

    public static string $slug = 'customers';

    public static string $label = 'Customers (KYC)';

    public static string $singular = 'Customer';

    public static string $icon = 'bi-person-vcard';

    public static string $description = 'Customer due diligence: KYC verification, sanctions / PEP screening and EDD.';

    public static array $search = ['ref', 'name', 'business_type'];

    public static array $with = ['businessUnit'];

    public static array $defaultSort = ['created_at', 'desc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Customer')->ref()->sortable(),
            Column::make('name')->title(fn ($c) => enum_label('customer_type', $c->type).($c->business_type ? ' · '.$c->business_type : ''))->sortable(),
            Column::make('country')->using(fn (Customer $c) => new HtmlString(
                e(config('oyster.enums.country.'.$c->country, $c->country))
                .'<div class="table-user-sub">'.e(ucfirst($c->country_risk)).' risk jurisdiction</div>'
            ))->sortable(),
            Column::make('risk_rating', 'Risk')->badge('customer_risk')->sortable(),
            Column::make('kyc_status', 'KYC')->using(fn (Customer $c) => $c->kyc_expired ? badge('expired', 'kyc_status') : badge($c->kyc_status, 'kyc_status')),
            Column::make('sanctions_status', 'Sanctions')->badge('sanctions_status'),
            Column::make('pep', 'PEP')->boolean(),
            Column::make('edd_status', 'EDD')->badge('edd_status'),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('risk_rating', 'Risk rating', 'customer_risk')->icon('bi-speedometer'),
            Filter::enum('kyc_status', 'KYC', 'kyc_status'),
            Filter::enum('sanctions_status', 'Sanctions', 'sanctions_status')->icon('bi-shield'),
            Filter::enum('type', 'Type', 'customer_type')->icon('bi-person'),
            Filter::options('pep', 'PEP', ['1' => 'PEPs only'])->icon('bi-star'),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Customers', 'value' => Customer::count(), 'icon' => 'bi-people', 'tone' => 'primary'],
            ['label' => 'KYC pending', 'value' => Customer::where('kyc_status', 'pending')->count(), 'icon' => 'bi-hourglass', 'tone' => 'warning'],
            ['label' => 'High risk / PEP', 'value' => Customer::where(fn ($q) => $q->where('risk_rating', 'high')->orWhere('pep', true))->count(), 'icon' => 'bi-exclamation-diamond', 'tone' => 'danger'],
            ['label' => 'Sanctions hits', 'value' => Customer::whereIn('sanctions_status', ['potential_match', 'confirmed_match'])->count(), 'icon' => 'bi-shield-x', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Identity' => [
                Field::text('name')->label('Full / legal name')->required()->col(12),
                Field::enum('type', 'customer_type')->required(),
                Field::date('dob')->label('Date of birth / incorporation'),
                Field::enum('country', 'country')->required(),
                Field::enum('business_type', 'business_type')->label('Business type'),
                $this->businessUnitField(),
            ],
            'Risk & due diligence' => [
                Field::enum('risk_rating', 'customer_risk')->label('Risk rating')->default('standard')->required(),
                Field::enum('kyc_status', 'kyc_status')->label('KYC status')->default('pending')->required(),
                Field::date('kyc_verified_at')->label('KYC verified'),
                Field::date('kyc_expires_at')->label('KYC expires'),
                Field::enum('sanctions_status', 'sanctions_status')->label('Sanctions screening')->default('pending')->required(),
                Field::enum('edd_status', 'edd_status')->label('Enhanced due diligence')->default('not_required')->required(),
                Field::date('edd_completed_at')->label('EDD completed'),
                Field::toggle('pep')->label('Politically exposed person'),
                Field::toggle('adverse_media')->label('Adverse media'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [
            ['title' => 'Transactions', 'resource' => TransactionResource::class, 'query' => $record->transactions()->latest('occurred_at'), 'create' => ['customer_id' => $record->id]],
            ['title' => 'AML cases', 'resource' => AmlCaseResource::class, 'query' => $record->cases()->latest('opened_at'), 'create' => ['customer_id' => $record->id]],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('verify-kyc', 'Verify KYC')->icon('bi-person-check')->style('primary')
                ->visible(fn (Customer $c) => $c->kyc_status !== 'verified' || $c->kyc_expired)
                ->handle(function (Customer $c) {
                    if ($c->sanctions_status === 'confirmed_match') {
                        throw new DomainException('Confirmed sanctions match. KYC cannot be verified; escalate to the MLRO.');
                    }
                    $c->update(['kyc_status' => 'verified', 'kyc_verified_at' => now(), 'kyc_expires_at' => now()->addYear()]);
                })->success('KYC verified for 12 months.'),

            Action::make('screen', 'Record screening')->icon('bi-shield-check')
                ->fields([Field::enum('sanctions_status', 'sanctions_status')->label('Screening result')->required()->col(12)])
                ->handle(fn (Customer $c, array $d) => $c->update(['sanctions_status' => $d['sanctions_status']]))
                ->success('Screening result recorded.'),

            Action::make('complete-edd', 'Complete EDD')->icon('bi-clipboard-check')->style('secondary')
                ->visible(fn (Customer $c) => in_array($c->edd_status, ['required', 'in_progress'], true))
                ->handle(fn (Customer $c) => $c->update(['edd_status' => 'complete', 'edd_completed_at' => now()]))
                ->success('Enhanced due diligence completed.'),
        ];
    }
}
