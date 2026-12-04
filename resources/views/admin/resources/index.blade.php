@extends('admin.layouts.app')

@section('title', $resource::$label)

@php
  $columns = $resource->columns();
  $filters = $resource->filters();
  $activeFilters = collect($filters)->filter(fn ($f) => filled(request($f->key)));
  $sort = request('sort');
  $direction = request('direction', 'desc');
@endphp

@section('content')
  <x-admin.page-header :title="$resource::$label" :subtitle="$resource::$description" :crumbs="[$resource::$label => null]">
    @if ($resource::$canCreate)
      <x-slot:actions>
        <a href="{{ $resource::route('create') }}" class="btn-custom btn-custom-primary">
          <i class="bi bi-plus-lg"></i> New {{ strtolower($resource::$singular) }}
        </a>
      </x-slot:actions>
    @endif
  </x-admin.page-header>

  <x-admin.stat-cards :stats="$resource->stats()" />

  <div class="table-card-custom">
    <div class="table-header-control">
      <form method="GET" action="{{ $resource::route('index') }}" class="table-search-box">
        <i class="bi bi-search table-search-icon"></i>
        <input type="text" name="search" value="{{ request('search') }}" class="table-search-input" placeholder="Search {{ strtolower($resource::$label) }}...">
        @foreach (request()->except(['search', 'page']) as $key => $val)
          @if (is_string($val))<input type="hidden" name="{{ $key }}" value="{{ $val }}">@endif
        @endforeach
      </form>

      <div class="table-filter-group">
        @foreach ($filters as $filter)
          @php $current = request($filter->key); @endphp
          @php $opts = $filter->resolveOptions(); @endphp
          <div class="dropdown">
            <button class="btn-table-action dropdown-toggle {{ filled($current) ? 'is-active' : '' }}" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi {{ $filter->icon }}"></i>
              {{ filled($current) ? ($opts[$current] ?? $current) : $filter->label }}
            </button>
            <ul class="dropdown-menu dropdown-menu-custom filter-menu">
              <li><a class="dropdown-item {{ blank($current) ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery([$filter->key => null, 'page' => null]) }}">All {{ strtolower($filter->label) }}</a></li>
              <li><hr class="dropdown-divider"></li>
              @foreach ($opts as $optValue => $optLabel)
                <li><a class="dropdown-item {{ (string) $current === (string) $optValue ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery([$filter->key => $optValue, 'page' => null]) }}">{{ $optLabel }}</a></li>
              @endforeach
            </ul>
          </div>
        @endforeach

        <a class="btn-table-action" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}">
          <i class="bi bi-file-earmark-arrow-down"></i> Export
        </a>
      </div>
    </div>

    @if ($activeFilters->isNotEmpty() || filled(request('search')))
      <div class="filter-chips">
        <span class="text-muted-green small me-1">Filtered by:</span>
        @if (filled(request('search')))
          <a class="filter-chip" href="{{ request()->fullUrlWithQuery(['search' => null, 'page' => null]) }}">“{{ request('search') }}” <i class="bi bi-x"></i></a>
        @endif
        @foreach ($activeFilters as $filter)
          <a class="filter-chip" href="{{ request()->fullUrlWithQuery([$filter->key => null, 'page' => null]) }}">
            {{ $filter->label }}: {{ $filter->resolveOptions()[request($filter->key)] ?? request($filter->key) }} <i class="bi bi-x"></i>
          </a>
        @endforeach
        <a class="small ms-1" href="{{ $resource::route('index') }}">Clear all</a>
      </div>
    @endif

    <div class="table-responsive">
      <table class="table-custom">
        <thead>
          <tr>
            @foreach ($columns as $column)
              <th class="text-{{ $column->align }}">
                @if ($column->sortable)
                  @php $isSorted = $sort === $column->sortable; @endphp
                  <a class="th-sort {{ $isSorted ? 'is-sorted' : '' }}"
                     href="{{ request()->fullUrlWithQuery(['sort' => $column->sortable, 'direction' => $isSorted && $direction === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">
                    {{ $column->label }}
                    <i class="bi {{ $isSorted ? ($direction === 'asc' ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up' }}"></i>
                  </a>
                @else
                  {{ $column->label }}
                @endif
              </th>
            @endforeach
            <th class="text-center">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($records as $record)
            <tr class="row-link" data-href="{{ $resource::route('show', $record->getKey()) }}">
              @foreach ($columns as $column)
                <td class="text-{{ $column->align }}">{{ $column->render($record) }}</td>
              @endforeach
              <td>
                <div class="d-flex justify-content-center gap-1">
                  <a href="{{ $resource::route('show', $record->getKey()) }}" class="table-btn-action" title="View details"><i class="bi bi-eye"></i></a>
                  @if ($resource::$canEdit)
                    <a href="{{ $resource::route('edit', $record->getKey()) }}" class="table-btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                  @endif
                  @if ($resource->deletable($record))
                    <form method="POST" action="{{ $resource::route('destroy', $record->getKey()) }}" data-confirm="Delete {{ strtolower($resource::$singular) }} “{{ $resource->title($record) }}”? This cannot be undone.">
                      @csrf @method('DELETE')
                      <button type="submit" class="table-btn-action delete" title="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="{{ count($columns) + 1 }}">
                <div class="empty-state">
                  <i class="bi {{ $resource::$icon }}"></i>
                  <h6>No {{ strtolower($resource::$label) }} found</h6>
                  <p>{{ filled(request('search')) || $activeFilters->isNotEmpty() ? 'Try adjusting your search or filters.' : 'Records will appear here once created.' }}</p>
                  @if ($resource::$canCreate)
                    <a href="{{ $resource::route('create') }}" class="btn-custom btn-custom-primary btn-custom-sm"><i class="bi bi-plus-lg"></i> New {{ strtolower($resource::$singular) }}</a>
                  @endif
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <div class="table-footer-control">
      <div class="d-flex align-items-center gap-3 flex-wrap">
        <span class="table-pagination-info">
          @if ($records->total())
            Showing {{ $records->firstItem() }} to {{ $records->lastItem() }} of {{ number_format($records->total()) }} entries
          @else
            No entries
          @endif
        </span>
        <form method="GET" class="per-page-form">
          @foreach (request()->except(['per_page', 'page']) as $key => $val)
            @if (is_string($val))<input type="hidden" name="{{ $key }}" value="{{ $val }}">@endif
          @endforeach
          <select name="per_page" class="form-select-custom form-select-sm-custom" onchange="this.form.submit()" aria-label="Rows per page">
            @foreach ($perPageOptions as $n)
              <option value="{{ $n }}" @selected($records->perPage() === $n)>{{ $n }} / page</option>
            @endforeach
          </select>
        </form>
      </div>
      {{ $records->links('admin.partials.pagination') }}
    </div>
  </div>
@endsection
