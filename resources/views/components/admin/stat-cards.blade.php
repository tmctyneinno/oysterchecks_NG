{{-- Quick stat tiles: <x-admin.stat-cards :stats="[['label','value','icon','tone','hint'], ...]" /> --}}
@props(['stats' => []])
@if (count($stats))
  <div class="row g-3 mb-4">
    @foreach ($stats as $stat)
      <div class="col-6 col-xl-3">
        <div class="mini-stat tone-{{ $stat['tone'] ?? 'primary' }}">
          <div class="mini-stat-icon"><i class="bi {{ $stat['icon'] ?? 'bi-bar-chart' }}"></i></div>
          <div class="min-w-0">
            <div class="mini-stat-label">{{ $stat['label'] }}</div>
            <div class="mini-stat-value">{{ $stat['value'] }}</div>
            @if (! empty($stat['hint']))
              <div class="mini-stat-hint">{{ $stat['hint'] }}</div>
            @endif
          </div>
        </div>
      </div>
    @endforeach
  </div>
@endif
