{{-- Formats a Field's stored value for the read-only detail page. Vars: $field, $record --}}
@php
  $raw = $field->isRelation() ? null : $record->{$field->name};
  $statusLike = preg_match('/(status|state|severity|effectiveness|rating|tier|result|band|decision)$/', $field->name);
@endphp

@switch($field->type)
  @case('toggle')
    @if ($raw)
      <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill"></i> Yes</span>
    @else
      <span class="text-muted-green">No</span>
    @endif
    @break

  @case('select')
    @if ($field->model)
      @php $related = $raw ? $field->model::find($raw) : null; @endphp
      @php $relatedResource = \App\Admin\AdminPanel::forModel($field->model); @endphp
      @if ($related && $relatedResource)
        <a href="{{ $relatedResource::route('show', $related->getKey()) }}" class="detail-link">{{ $related->{$field->display} }}</a>
      @else
        {{ $related?->{$field->display} ?? '—' }}
      @endif
    @elseif ($statusLike)
      {{ badge($raw, $field->enum) }}
    @else
      {{ $raw === null || $raw === '' ? '—' : ($field->resolveOptions()[$raw] ?? $raw) }}
    @endif
    @break

  @case('multiselect')
    @php $items = $record->{$field->relation}; @endphp
    @php $relatedResource = \App\Admin\AdminPanel::forModel($field->model); @endphp
    @forelse ($items as $item)
      <a href="{{ $relatedResource ? $relatedResource::route('show', $item->getKey()) : '#' }}" class="perm-chip">{{ $item->{$field->display} }}</a>
    @empty
      <span class="text-muted-green">None</span>
    @endforelse
    @break

  @case('checkboxes')
  @case('tags')
    @forelse ((array) $raw as $item)
      <span class="perm-chip">{{ $field->type === 'checkboxes' ? enum_label($field->enum, $item) : $item }}</span>
    @empty
      <span class="text-muted-green">None</span>
    @endforelse
    @break

  @case('date')
    {{ fmt_date($raw) }}
    @break

  @case('datetime')
    {{ fmt_date($raw, 'M d, Y · H:i') }}
    @break

  @case('password')
    <span class="text-muted-green">••••••••</span>
    @break

  @case('textarea')
    @if (filled($raw))
      <div class="detail-text">{!! nl2br(e($raw)) !!}</div>
    @else — @endif
    @break

  @default
    @if (filled($raw))
      {{ $field->prefix }}{{ is_numeric($raw) && $field->type === 'number' ? rtrim(rtrim(number_format((float) $raw, 2), '0'), '.') : $raw }}{{ $field->suffix ? ' '.$field->suffix : '' }}
    @else — @endif
@endswitch
