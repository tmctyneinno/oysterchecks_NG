@extends('admin.layouts.app')

@section('title', 'Search')

@section('content')
  <x-admin.page-header title="Search" :subtitle="$term ? 'Results for “'.$term.'” across every module.' : 'Type at least two characters in the search bar.'" :crumbs="['Search' => null]" />

  @if ($term && empty($groups))
    <div class="card border-light shadow-sm mb-4">
      <div class="empty-state">
        <i class="bi bi-search"></i>
        <h6>No matches for “{{ $term }}”</h6>
        <p>Try a reference (e.g. R-001, ALT-000058), a name or an email address.</p>
      </div>
    </div>
  @endif

  <div class="row g-4 mb-4">
    @foreach ($groups as $group)
      @php $resource = $group['resource']; @endphp
      <div class="col-12 col-xl-6">
        <div class="card border-light shadow-sm h-100 mb-0">
          <div class="card-header">
            <h2 class="card-title"><i class="bi {{ $resource::$icon }} me-2 text-muted-green"></i>{{ $resource::$label }}</h2>
            <a class="small" href="{{ $resource::route('index', ['search' => $term]) }}">See all</a>
          </div>
          <div class="transaction-list">
            @foreach ($group['records'] as $record)
              <a class="transaction-item text-decoration-none" href="{{ $resource::route('show', $record->getKey()) }}">
                <div class="transaction-icon bg-forest-light text-lime"><i class="bi {{ $resource::$icon }}"></i></div>
                <div class="transaction-info min-w-0">
                  <div class="transaction-name text-truncate">{{ $resource->title($record) }}</div>
                  <div class="transaction-date">{{ $resource->subtitle($record) ?? $resource::$singular }}</div>
                </div>
                <i class="bi bi-arrow-right text-muted-green"></i>
              </a>
            @endforeach
          </div>
        </div>
      </div>
    @endforeach
  </div>
@endsection
