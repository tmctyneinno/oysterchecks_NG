@extends('admin.layouts.app')

@php
  $title = $resource->title($record);
  $summary = $resource->summary($record);
  $sections = collect($resource->form())->map(fn ($fields) => collect($fields)->filter(fn ($f) => $f->type !== 'password'))->filter->isNotEmpty();
  $history = \App\Models\AuditLog::query()
      ->where('entity_type', str(class_basename($record))->snake()->value())
      ->where('entity_id', (string) $record->getKey())
      ->latest('id')->limit(8)->get();
  $statusField = collect(['status', 'state', 'vetting_status', 'effectiveness', 'kyc_status', 'is_active', 'active'])
      ->first(fn ($k) => array_key_exists($k, $record->getAttributes()));
@endphp

@section('title', $title)

@section('content')
  <x-admin.page-header :title="$title" :subtitle="$resource->subtitle($record)"
      :crumbs="[$resource::$label => $resource::route('index'), $title => null]">
    <x-slot:actions>
      @foreach ($actions as $action)
        @if ($action->fields)
          <button type="button" class="btn-custom btn-custom-{{ $action->style }}" data-bs-toggle="modal" data-bs-target="#action-{{ $action->key }}">
            <i class="bi {{ $action->icon }}"></i> {{ $action->label }}
          </button>
        @else
          <form method="POST" action="{{ $resource::route('action', [$record->getKey(), $action->key]) }}" @if ($action->confirm) data-confirm="{{ $action->confirm }}" data-confirm-style="primary" @endif>
            @csrf
            <button type="submit" class="btn-custom btn-custom-{{ $action->style }}"><i class="bi {{ $action->icon }}"></i> {{ $action->label }}</button>
          </form>
        @endif
      @endforeach

      @if ($resource::$canEdit)
        <a href="{{ $resource::route('edit', $record->getKey()) }}" class="btn-custom btn-custom-light"><i class="bi bi-pencil"></i> Edit</a>
      @endif
      @if ($resource->deletable($record))
        <form method="POST" action="{{ $resource::route('destroy', $record->getKey()) }}" data-confirm="Delete “{{ $title }}”? This cannot be undone.">
          @csrf @method('DELETE')
          <button type="submit" class="btn-custom btn-custom-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
        </form>
      @endif
    </x-slot:actions>
  </x-admin.page-header>

  <div class="row g-4 mb-4">
    {{-- Left: record details by section --}}
    <div class="col-xl-8 d-flex flex-column gap-4">
      @if ($sections->isEmpty())
        <div class="card border-light shadow-sm p-4 mb-0">
          <h5 class="card-title mb-3">Details</h5>
          <dl class="detail-grid mb-0">
            @foreach ($summary as $label => $value)
              <div class="detail-item detail-item-wide"><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
          </dl>
        </div>
      @endif

      @foreach ($sections as $sectionTitle => $fields)
        <div class="card border-light shadow-sm p-4 mb-0">
          <h5 class="card-title mb-3">{{ $sectionTitle }}</h5>
          <dl class="detail-grid mb-0">
            @foreach ($fields as $field)
              <div class="detail-item {{ in_array($field->type, ['textarea', 'multiselect', 'checkboxes'], true) || $field->col === 12 ? 'detail-item-wide' : '' }}">
                <dt>{{ $field->label }}</dt>
                <dd>@include('admin.partials.detail-value', ['field' => $field, 'record' => $record])</dd>
              </div>
            @endforeach
          </dl>
        </div>
      @endforeach
    </div>

    {{-- Right: overview + activity --}}
    <div class="col-xl-4 d-flex flex-column gap-4">
      <div class="card alert-green-card detail-hero mb-0">
        <div class="position-relative z-index-2">
          <span class="alert-green-badge">{{ $resource::$singular }}</span>
          <div class="alert-green-date">{{ $resource->subtitle($record) ?? '#'.$record->getKey() }}</div>
          <div class="alert-green-text">{{ str($title)->limit(70) }}</div>
          @if ($statusField)
            <div class="mt-3">
              @php $statusValue = $record->getAttributes()[$statusField]; @endphp
              @if (in_array($statusField, ['is_active', 'active'], true))
                {{ badge($statusValue ? 'active' : 'suspended', null, $statusValue ? 'Active' : 'Disabled') }}
              @else
                {{ badge($statusValue) }}
              @endif
            </div>
          @endif
        </div>
        <svg class="alert-green-bg-shape" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
          <g transform="translate(50,50)">
            <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" />
            <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" transform="rotate(60)" />
            <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" transform="rotate(120)" />
          </g>
        </svg>
      </div>

      @if ($sections->isNotEmpty())
        <div class="card border-light shadow-sm p-4 mb-0">
          <h5 class="card-title mb-3">Overview</h5>
          <dl class="summary-list mb-0">
            @foreach ($summary as $label => $value)
              <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
            @if ($record->created_at)
              <div><dt>Created</dt><dd>{{ $record->created_at->format('M d, Y H:i') }}</dd></div>
            @endif
            @if ($record->updated_at && $record->updated_at != $record->created_at)
              <div><dt>Last updated</dt><dd>{{ $record->updated_at->diffForHumans() }}</dd></div>
            @endif
          </dl>
        </div>
      @endif

      @if ($resource::$slug !== 'audit-log')
        <div class="card border-light shadow-sm p-4 mb-0">
          <div class="card-header mb-2">
            <h2 class="card-title">Activity</h2>
            <a href="{{ route('admin.audit-log.index', ['search' => $record->getKey(), 'entity_type' => str(class_basename($record))->snake()->value()]) }}" class="small">Full log</a>
          </div>
          @forelse ($history as $entry)
            <div class="timeline-item">
              <span class="timeline-dot"></span>
              <div>
                <div class="timeline-title">{{ str($entry->action)->after('.')->replace('_', ' ')->ucfirst() }}</div>
                <div class="timeline-meta">{{ $entry->actor_name }} · {{ $entry->created_at->diffForHumans() }}</div>
              </div>
            </div>
          @empty
            <p class="text-muted-green small mb-0">No changes recorded for this {{ strtolower($resource::$singular) }} yet.</p>
          @endforelse
        </div>
      @endif
    </div>
  </div>

  {{-- Related records --}}
  @foreach ($related as $rel)
    @php
      $relResource = app($rel['resource']);
      $relRecords = $rel['query']->limit(10)->get();
      $relColumns = array_slice($relResource->columns(), 0, 6);
    @endphp
    <div class="table-card-custom">
      <div class="table-header-control">
        <h2 class="card-title mb-0"><i class="bi {{ $relResource::$icon }} me-2 text-muted-green"></i>{{ $rel['title'] }}
          <span class="count-pill">{{ $relRecords->count() }}{{ $relRecords->count() === 10 ? '+' : '' }}</span></h2>
        @if (! empty($rel['create']) && $relResource::$canCreate)
          <a href="{{ $relResource::route('create', $rel['create']) }}" class="btn-table-action"><i class="bi bi-plus-lg"></i> Add</a>
        @endif
      </div>
      @if ($relRecords->isEmpty())
        <div class="empty-state py-4"><p class="mb-0">Nothing linked yet.</p></div>
      @else
        <div class="table-responsive">
          <table class="table-custom">
            <thead><tr>
              @foreach ($relColumns as $column)<th class="text-{{ $column->align }}">{{ $column->label }}</th>@endforeach
              <th></th>
            </tr></thead>
            <tbody>
              @foreach ($relRecords as $relRecord)
                <tr class="row-link" data-href="{{ $relResource::route('show', $relRecord->getKey()) }}">
                  @foreach ($relColumns as $column)<td class="text-{{ $column->align }}">{{ $column->render($relRecord) }}</td>@endforeach
                  <td class="text-end"><a href="{{ $relResource::route('show', $relRecord->getKey()) }}" class="table-btn-action"><i class="bi bi-arrow-right"></i></a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  @endforeach

  {{-- Workflow action modals --}}
  @foreach ($actions->filter(fn ($a) => $a->fields) as $action)
    @php $bag = 'action_'.$action->key; @endphp
    <div class="modal fade" id="action-{{ $action->key }}" tabindex="-1" aria-labelledby="action-{{ $action->key }}-title" aria-hidden="true"
         @if ($errors->getBag($bag)->any()) data-open-on-load @endif>
      <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ $resource::route('action', [$record->getKey(), $action->key]) }}" class="modal-content modal-content-custom" novalidate>
          @csrf
          <div class="modal-header border-0 pb-0">
            <h5 class="modal-title" id="action-{{ $action->key }}-title"><i class="bi {{ $action->icon }} me-2"></i>{{ $action->label }}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            @if ($action->description)
              <p class="text-muted-green small">{{ $action->description }}</p>
            @endif
            <div class="row g-3">
              @foreach ($action->fields as $field)
                @include('admin.partials.field', ['field' => $field, 'record' => null, 'bag' => $bag, 'prefixId' => $action->key])
              @endforeach
            </div>
          </div>
          <div class="modal-footer border-0 pt-0">
            <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn-custom btn-custom-{{ in_array($action->style, ['light'], true) ? 'primary' : $action->style }}">
              <i class="bi {{ $action->icon }}"></i> {{ $action->label }}
            </button>
          </div>
        </form>
      </div>
    </div>
  @endforeach
@endsection
