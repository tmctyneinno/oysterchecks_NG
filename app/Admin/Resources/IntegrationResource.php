<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Integration;
use DomainException;
use Illuminate\Database\Eloquent\Model;

class IntegrationResource extends Resource
{
    public static string $model = Integration::class;

    public static string $slug = 'integrations';

    public static string $label = 'Integrations';

    public static string $singular = 'Integration';

    public static string $icon = 'bi-plug';

    public static string $description = 'Connectors feeding CCM rules: CRM, core banking, HR, identity and case management.';

    public static array $search = ['name', 'vendor', 'key'];

    public static array $defaultSort = ['name', 'asc'];

    public function subtitle(Model $record): ?string
    {
        return $record->vendor.' · '.$record->category;
    }

    public function columns(): array
    {
        return [
            Column::make('name', 'Connector')->title(fn ($i) => $i->vendor ?: $i->key)->sortable(),
            Column::make('category')->sortable(),
            Column::make('status')->badge('integration_status')->sortable(),
            Column::make('records_synced', 'Records synced')->number()->sortable(),
            Column::make('sync_interval_minutes', 'Interval')->using(fn ($i) => 'Every '.$i->sync_interval_minutes.' min'),
            Column::make('last_sync_at', 'Last sync')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('status', 'Status', 'integration_status'),
            Filter::enum('category', 'Category', 'integration_category')->icon('bi-grid'),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Connected', 'value' => Integration::where('status', 'connected')->count(), 'icon' => 'bi-plug', 'tone' => 'success'],
            ['label' => 'Degraded', 'value' => Integration::where('status', 'degraded')->count(), 'icon' => 'bi-exclamation-triangle', 'tone' => 'warning'],
            ['label' => 'Disconnected', 'value' => Integration::where('status', 'disconnected')->count(), 'icon' => 'bi-x-octagon', 'tone' => 'danger'],
            ['label' => 'Records synced', 'value' => number_format(Integration::sum('records_synced')), 'icon' => 'bi-database', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Connector' => [
                Field::text('name')->required(),
                Field::text('key')->label('Connector key')->required()->placeholder('salesforce-crm')->rules('alpha_dash', 'max:48', 'unique:integrations,key,{id}'),
                Field::text('vendor'),
                Field::enum('category', 'integration_category')->required(),
                Field::textarea('description'),
            ],
            'Connection' => [
                Field::text('endpoint_url')->label('Endpoint URL')->rules('url')->placeholder('https://api.vendor.com/v1')->col(12),
                Field::password('api_key')->label('API key / secret')->help('Stored encrypted. Leave blank to keep the current key.'),
                Field::number('sync_interval_minutes')->label('Sync interval')->suffix('minutes')->default(15)->rules('integer', 'min:1'),
                Field::enum('status', 'integration_status')->default('disconnected')->required(),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        return [
            'Endpoint' => $record->endpoint_url ?? '—',
            'API key' => $record->masked_key ?? 'Not set',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('sync', 'Sync now')->icon('bi-arrow-repeat')->style('primary')
                ->handle(function (Integration $i) {
                    if ($i->status === 'disconnected') {
                        throw new DomainException("{$i->name} is disconnected. Check credentials in the connector configuration.");
                    }
                    $i->update(['last_sync_at' => now(), 'records_synced' => $i->records_synced + random_int(5, 250)]);
                })->success('Sync requested.'),
            Action::make('test', 'Test connection')->icon('bi-broadcast')
                ->handle(function (Integration $i) {
                    if (! $i->endpoint_url || ! $i->api_key) {
                        throw new DomainException('Set the endpoint URL and API key first.');
                    }

                    return 'Configuration looks complete. A live check will run once the API worker is enabled.';
                }),
            Action::make('disconnect', 'Disconnect')->icon('bi-plug')->style('outline-danger')
                ->visible(fn (Integration $i) => $i->status !== 'disconnected')
                ->confirm('Disconnect this integration? Dependent CCM rules will stop receiving data.')
                ->handle(fn (Integration $i) => $i->update(['status' => 'disconnected']))
                ->success('Integration disconnected.'),
            Action::make('connect', 'Connect')->icon('bi-plug-fill')->style('secondary')
                ->visible(fn (Integration $i) => $i->status === 'disconnected')
                ->handle(function (Integration $i) {
                    if (! $i->endpoint_url || ! $i->api_key) {
                        throw new DomainException('Set the endpoint URL and API key before connecting.');
                    }
                    $i->update(['status' => 'connected']);
                })->success('Integration connected.'),
        ];
    }
}
