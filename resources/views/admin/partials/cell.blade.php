{{-- Renders one table cell according to App\Admin\Column::$format --}}
@switch($column->format)
  @case('ref')
    <span class="table-order-id">{{ $value }}</span>
    @break

  @case('title')
    <div class="cell-title">
      <div class="table-user-name text-truncate">{{ $value ?? '—' }}</div>
      @if ($sub)<div class="table-user-sub text-truncate">{{ $sub }}</div>@endif
    </div>
    @break

  @case('person')
    @if ($value)
      <div class="table-user-cell">
        <x-admin.avatar :name="$value" :size="34" />
        <div class="min-w-0">
          <div class="table-user-name text-truncate">{{ $value }}</div>
          @if ($sub)<div class="table-user-sub text-truncate">{{ $sub }}</div>@endif
        </div>
      </div>
    @else
      <span class="text-muted-green">Unassigned</span>
    @endif
    @break

  @case('badge')
    {{ badge($value, $column->enum) }}
    @break

  @case('enum')
    {{ enum_label($column->enum, $value) }}
    @break

  @case('date')
    {{ fmt_date($value) }}
    @break

  @case('datetime')
    @if ($value)
      {{ fmt_date($value) }}<div class="table-user-sub">{{ fmt_date($value, 'H:i') }}</div>
    @else — @endif
    @break

  @case('relative')
    @if ($value)
      <span title="{{ fmt_date($value, 'M d, Y H:i') }}">{{ \Illuminate\Support\Carbon::parse($value)->diffForHumans() }}</span>
    @else <span class="text-muted-green">Never</span> @endif
    @break

  @case('money')
    <span class="table-amount">{{ money($value, data_get($record, $column->currencyKey) ?? 'GBP') }}</span>
    @break

  @case('boolean')
    @if ($value)
      <i class="bi bi-check-circle-fill text-success" title="Yes"></i>
    @else
      <i class="bi bi-dash-circle text-muted-green opacity-50" title="No"></i>
    @endif
    @break

  @case('progress')
    <div class="cell-progress">
      <div class="progress"><div class="progress-bar {{ (int) $value >= 80 ? 'bg-lime-accent' : ((int) $value >= 50 ? 'bg-forest-medium' : 'bg-brand-orange') }}" style="width: {{ (int) $value }}%"></div></div>
      <span>{{ (int) $value }}%</span>
    </div>
    @break

  @case('number')
    {{ is_numeric($value) ? number_format($value) : ($value ?? '—') }}
    @break

  @default
    {{ is_array($value) ? implode(', ', $value) : ($value ?? '—') }}
@endswitch
