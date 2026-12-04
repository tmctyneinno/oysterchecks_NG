<?php

namespace App\Admin\Resources;

use App\Admin\Column;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class AuditLogResource extends Resource
{
    public static string $model = AuditLog::class;

    public static string $slug = 'audit-log';

    public static string $label = 'Audit Log';

    public static string $singular = 'Audit Entry';

    public static string $icon = 'bi-journal-text';

    public static string $description = 'Tamper-evident, hash-chained trail of every change made in the platform and this admin panel.';

    public static array $search = ['actor_name', 'action', 'entity_type', 'entity_id'];

    public static array $defaultSort = ['id', 'desc'];

    public static bool $canCreate = false;

    public static bool $canEdit = false;

    public static bool $canDelete = false;

    public function title(Model $record): string
    {
        return $record->action;
    }

    public function subtitle(Model $record): ?string
    {
        return '#'.$record->id.' · '.$record->created_at?->format('M d, Y H:i:s');
    }

    public function columns(): array
    {
        return [
            Column::make('id', '#')->ref()->sortable(),
            Column::make('created_at', 'When')->datetime()->sortable(),
            Column::make('actor_name', 'Actor')->person(fn ($l) => ucfirst($l->actor_type)),
            Column::make('action')->using(fn ($l) => new HtmlString('<code class="audit-action">'.e($l->action).'</code>'))->sortable(),
            Column::make('entity_type', 'Entity')->using(fn ($l) => $l->entity_type ? str($l->entity_type)->replace('_', ' ')->ucfirst().' #'.$l->entity_id : '—'),
            Column::make('detail')->using(fn ($l) => str(collect($l->detail ?? [])->map(fn ($v, $k) => "$k: ".(is_array($v) ? json_encode($v) : $v))->implode(', '))->limit(70) ?: '—'),
            Column::make('ip_address', 'IP'),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::options('actor_type', 'Actor', ['admin' => 'Super admin', 'user' => 'Platform user', 'system' => 'System'])->icon('bi-person'),
            Filter::options('entity_type', 'Entity', fn () => AuditLog::query()->whereNotNull('entity_type')->distinct()->orderBy('entity_type')->pluck('entity_type', 'entity_type')
                ->map(fn ($t) => str($t)->replace('_', ' ')->ucfirst()->value())->all())->icon('bi-box'),
        ];
    }

    public function stats(): array
    {
        $chain = AuditLog::verifyChain();

        return [
            ['label' => 'Entries', 'value' => number_format(AuditLog::count()), 'icon' => 'bi-journal-text', 'tone' => 'primary'],
            ['label' => 'Today', 'value' => AuditLog::where('created_at', '>=', today())->count(), 'icon' => 'bi-calendar-day', 'tone' => 'info'],
            ['label' => 'Admin actions (7d)', 'value' => AuditLog::where('actor_type', 'admin')->where('created_at', '>=', now()->subDays(7))->count(), 'icon' => 'bi-person-gear', 'tone' => 'warning'],
            $chain['valid']
                ? ['label' => 'Hash chain', 'value' => 'Intact', 'icon' => 'bi-shield-check', 'tone' => 'success', 'hint' => $chain['checked'].' entries verified']
                : ['label' => 'Hash chain', 'value' => 'Broken', 'icon' => 'bi-shield-x', 'tone' => 'danger', 'hint' => 'Tampering detected at entry #'.$chain['broken_at']],
        ];
    }

    public function form(): array
    {
        return [];
    }

    public function summary(Model $record): array
    {
        return [
            'Actor' => $record->actor_name.' ('.$record->actor_type.')',
            'Entity' => $record->entity_type ? $record->entity_type.' #'.$record->entity_id : '—',
            'Detail' => new HtmlString('<pre class="audit-detail">'.e(json_encode($record->detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'</pre>'),
            'IP address' => $record->ip_address ?? '—',
            'Hash' => new HtmlString('<code class="audit-action">'.e($record->hash).'</code>'),
        ];
    }
}
