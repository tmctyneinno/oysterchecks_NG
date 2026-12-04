@extends('admin.layouts.app')

@section('title', 'Dashboard')

@php
  $moduleIcons = [
    'AML / KYC' => 'bi-person-vcard', 'AML / SAR' => 'bi-file-earmark-lock', 'Transaction Monitoring' => 'bi-arrow-left-right',
    'Workforce Vetting' => 'bi-person-badge', 'IAM / Security' => 'bi-key', 'Regulatory Reporting' => 'bi-send',
    'Combined Assurance' => 'bi-diagram-3', 'Internal Audit' => 'bi-search', 'Controls Library' => 'bi-ui-checks-grid',
    'Enterprise Risk' => 'bi-shield-exclamation',
  ];
  $trendBadge = function (?int $change) {
      if ($change === null) return ['trend-up', 'bi-dash', 'No prior period'];
      // For alerts / incidents, fewer is better.
      return $change <= 0
          ? ['trend-up', 'bi-arrow-down-right', abs($change).'% fewer than prior period']
          : ['trend-down', 'bi-arrow-up-right', '+'.$change.'% vs prior period'];
  };
  [$aClass, $aIcon, $aText] = $trendBadge($alertsCard['change']);
  [$iClass, $iIcon, $iText] = $trendBadge($incidentsCard['change']);
@endphp

@section('content')
  {{-- Header --}}
  <div class="page-header">
    <div>
      <h1 class="page-title">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ str(auth('admin')->user()->name)->before(' ') }}</h1>
      <p class="page-subtitle">Governance, risk and compliance across {{ config('oyster.brand.name') }} at a glance.</p>
    </div>
    <button class="btn-date-picker" type="button" id="date-picker-trigger"
            data-from="{{ $from->toDateString() }}" data-to="{{ $to->toDateString() }}">
      <i class="bi bi-calendar4-event"></i>
      <span id="selected-date-range">{{ $from->format('F j, Y') }} - {{ $to->format('F j, Y') }}</span>
      <i class="bi bi-chevron-down ms-1"></i>
    </button>
  </div>

  <div class="row g-4">
    {{-- TOP: headline + two stat cards --}}
    <div class="col-12">
      <div class="row g-4">
        <div class="col-md-4">
          <div class="card alert-green-card">
            <div class="position-relative z-index-2">
              <span class="alert-green-badge">{{ $headline['badge'] }}</span>
              <div class="alert-green-date">{{ now()->format('M jS Y') }}</div>
              <div class="alert-green-text">{{ $headline['text'] }}</div>
            </div>
            <a href="{{ $headline['link'] }}" class="alert-green-link z-index-2">
              <span>{{ $headline['cta'] }}</span>
              <i class="bi bi-arrow-right"></i>
            </a>
            <svg class="alert-green-bg-shape" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <g transform="translate(50,50)">
                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" />
                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" transform="rotate(60)" />
                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" transform="rotate(120)" />
              </g>
            </svg>
          </div>
        </div>

        <div class="col-md-4">
          <div class="card card-stat d-flex flex-column justify-content-between">
            <div>
              <div class="card-header">
                <span class="stat-label">Open Alerts</span>
                <div class="dropdown">
                  <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More options"><i class="bi bi-three-dots"></i></button>
                  <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                    <li><a class="dropdown-item" href="{{ route('admin.alerts.index', ['view' => 'open']) }}"><i class="bi bi-list-ul"></i> View open alerts</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.alerts.index', ['view' => 'overdue']) }}"><i class="bi bi-alarm"></i> Overdue only</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.alerts.index', ['export' => 'csv']) }}"><i class="bi bi-file-earmark-arrow-down"></i> Export CSV</a></li>
                  </ul>
                </div>
              </div>
              <div class="stat-value">{{ number_format($alertsCard['open']) }}</div>
              <div class="trend-badge {{ $aClass }}">
                <i class="bi {{ $aIcon }}"></i>
                <span>{{ $alertsCard['raised'] }} raised · {{ $aText }}</span>
              </div>
            </div>
            <div class="sparkline-container sparkline-card-footer"><div id="alerts-sparkline"></div></div>
          </div>
        </div>

        <div class="col-md-4">
          <div class="card card-stat d-flex flex-column justify-content-between">
            <div>
              <div class="card-header">
                <span class="stat-label">Open Incidents</span>
                <div class="dropdown">
                  <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More options"><i class="bi bi-three-dots"></i></button>
                  <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                    <li><a class="dropdown-item" href="{{ route('admin.incidents.index') }}"><i class="bi bi-list-ul"></i> View incidents</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.incidents.create') }}"><i class="bi bi-plus-lg"></i> Log incident</a></li>
                  </ul>
                </div>
              </div>
              <div class="stat-value">{{ number_format($incidentsCard['open']) }}</div>
              <div class="trend-badge {{ $iClass }}">
                <i class="bi {{ $iIcon }}"></i>
                <span>{{ $incidentsCard['raised'] }} reported · {{ $iText }}</span>
              </div>
            </div>
            <div class="sparkline-container sparkline-card-footer"><div id="incidents-sparkline"></div></div>
          </div>
        </div>
      </div>
    </div>

    {{-- LEFT AREA --}}
    <div class="col-xl-9 col-lg-8">
      <div class="row g-4">
        <div class="col-12">
          <div class="card mb-0">
            <div class="card-header mb-2">
              <h2 class="card-title">Alert Throughput</h2>
              <div class="d-flex gap-3 align-items-center">
                <div class="chart-legend-item"><span class="legend-dot bg-forest-medium"></span><span class="chart-legend-label">Raised</span></div>
                <div class="chart-legend-item"><span class="legend-dot bg-lime-accent"></span><span class="chart-legend-label">Closed</span></div>
              </div>
            </div>
            <div class="d-flex align-items-baseline gap-2 mb-3">
              <span class="stat-value-amount">{{ array_sum($trend['raised']) }}</span>
              <span class="trend-badge trend-up fs-xs">{{ array_sum($trend['closed']) }} closed in the last 8 months</span>
            </div>
            <div id="alerts-chart"></div>
          </div>
        </div>

        {{-- Latest alerts (template "Transaction" list) --}}
        <div class="col-md-7 d-flex flex-column">
          <div class="card h-100 flex-grow-1 mb-0">
            <div class="card-header">
              <h2 class="card-title">Latest Alerts</h2>
              <div class="dropdown">
                <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More options"><i class="bi bi-three-dots"></i></button>
                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                  <li><a class="dropdown-item" href="{{ route('admin.alerts.index', ['view' => 'open']) }}"><i class="bi bi-funnel"></i> Open only</a></li>
                  <li><a class="dropdown-item" href="{{ route('admin.alerts.index', ['export' => 'csv']) }}"><i class="bi bi-file-earmark-arrow-down"></i> Export CSV</a></li>
                </ul>
              </div>
            </div>
            <div class="transaction-list">
              @forelse ($latestAlerts as $alert)
                <a href="{{ route('admin.alerts.show', $alert) }}" class="transaction-item text-decoration-none">
                  <div class="transaction-icon bg-forest-light text-lime"><i class="bi {{ $moduleIcons[$alert->module] ?? 'bi-bell' }}"></i></div>
                  <div class="transaction-info min-w-0">
                    <div class="transaction-name text-truncate">{{ $alert->title }}</div>
                    <div class="transaction-date">{{ $alert->ref }} · {{ $alert->detected_at->format('M d, Y • h:i A') }}</div>
                  </div>
                  <div class="text-end">{{ badge($alert->severity, 'severity') }}</div>
                </a>
              @empty
                <div class="empty-state py-4"><i class="bi bi-bell"></i><p class="mb-0">No alerts yet.</p></div>
              @endforelse
            </div>
          </div>
        </div>

        {{-- Compliance posture (template "Product Overview") --}}
        <div class="col-md-5 d-flex flex-column">
          <div class="card h-100 flex-grow-1 mb-0">
            <div class="card-header">
              <h2 class="card-title">Compliance Posture</h2>
              <div class="dropdown">
                <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More options"><i class="bi bi-three-dots"></i></button>
                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                  <li><a class="dropdown-item" href="{{ route('admin.obligations.index') }}"><i class="bi bi-journal-check"></i> Obligations</a></li>
                  <li><a class="dropdown-item" href="{{ route('admin.controls.index') }}"><i class="bi bi-ui-checks-grid"></i> Controls</a></li>
                </ul>
              </div>
            </div>
            @foreach ($posture as $item)
              <a href="{{ $item['link'] }}" class="progress-container d-block text-decoration-none">
                <div class="progress-label-row">
                  <span class="progress-label">{{ $item['label'] }}</span>
                  <span class="progress-value">{{ $item['value'] }}%</span>
                </div>
                <div class="progress" role="progressbar" aria-label="{{ $item['label'] }}" aria-valuenow="{{ $item['value'] }}" aria-valuemin="0" aria-valuemax="100">
                  <div class="progress-bar {{ $item['value'] >= 75 ? 'bg-lime-accent' : ($item['value'] >= 50 ? 'bg-lime-accent opacity-50' : 'bg-brand-orange') }}" style="width: {{ $item['value'] }}%"></div>
                </div>
              </a>
            @endforeach
          </div>
        </div>
      </div>
    </div>

    {{-- RIGHT AREA --}}
    <div class="col-xl-3 col-lg-4">
      <div class="right-panel-wrapper d-flex flex-column gap-4 h-100">
        <div class="card flex-grow-1 d-flex flex-column justify-content-between mb-0">
          <div class="card-header mb-1"><h2 class="card-title">Residual Risk Profile</h2></div>
          <div id="risk-donut"></div>
          <div class="chart-legends-container flex-wrap">
            @foreach (['Critical' => 'legend-critical', 'High' => 'bg-brand-orange', 'Moderate' => 'bg-lime-accent', 'Low' => 'bg-forest-medium'] as $band => $class)
              <div class="chart-legend-item"><span class="legend-dot {{ $class }}"></span><span class="text-muted-green">{{ $band }} ({{ $residualBands[$band] }})</span></div>
            @endforeach
          </div>
        </div>

        <div class="promo-banner-card">
          <svg class="promo-banner-bg-shape" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <g transform="translate(50,50)">
              <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" />
              <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" transform="rotate(60)" />
              <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#4FD1BF" transform="rotate(120)" />
            </g>
          </svg>
          @if ($boardRisks)
            <h3 class="promo-title">{{ $boardRisks }} {{ str('risk')->plural($boardRisks) }} escalated to the board.</h3>
            <p class="promo-desc">Review the board pack before the next risk committee.</p>
          @else
            <h3 class="promo-title">Get the board pack ready for the next committee.</h3>
            <p class="promo-desc">No risks are escalated yet. Flag critical risks from the register.</p>
          @endif
          <a href="{{ route('admin.risks.index', ['sort' => 'ref']) }}" class="btn-promo d-inline-block text-decoration-none text-center">Open the risk register</a>
        </div>
      </div>
    </div>

    {{-- SECOND ROW: heatmap, deadlines, KRIs & AML --}}
    <div class="col-xl-5 col-lg-6">
      <div class="card h-100 mb-0">
        <div class="card-header">
          <h2 class="card-title">Inherent Risk Heatmap</h2>
          <a href="{{ route('admin.risks.index') }}" class="small">{{ $counts['risks'] }} risks</a>
        </div>
        <div class="heatmap">
          <div class="heatmap-ylabel">Likelihood</div>
          <div class="heatmap-grid">
            @for ($l = 5; $l >= 1; $l--)
              <div class="heatmap-axis">{{ $l }}</div>
              @for ($i = 1; $i <= 5; $i++)
                @php $n = $heatmap[$l][$i] ?? 0; @endphp
                <div class="heatmap-cell band-{{ \App\Models\Risk::band($l * $i) }} {{ $n ? 'has-risks' : '' }}" title="Impact {{ $i }} × Likelihood {{ $l }} = {{ $l * $i }}">
                  {{ $n ?: '' }}
                </div>
              @endfor
            @endfor
            <div></div>
            @for ($i = 1; $i <= 5; $i++)<div class="heatmap-axis">{{ $i }}</div>@endfor
          </div>
          <div class="heatmap-xlabel">Impact</div>
        </div>
      </div>
    </div>

    <div class="col-xl-4 col-lg-6">
      <div class="card h-100 mb-0">
        <div class="card-header"><h2 class="card-title">Upcoming Deadlines</h2></div>
        <div class="deadline-list">
          @forelse ($deadlines as $d)
            <a href="{{ $d['url'] }}" class="deadline-item">
              <div class="transaction-icon bg-forest-light text-lime"><i class="bi {{ $d['icon'] }}"></i></div>
              <div class="min-w-0 flex-grow-1">
                <div class="transaction-name text-truncate">{{ $d['title'] }}</div>
                <div class="transaction-date">{{ $d['meta'] }}</div>
              </div>
              <span class="deadline-due {{ $d['due']->isPast() ? 'is-overdue' : ($d['due']->diffInDays(now(), true) <= 7 ? 'is-soon' : '') }}">
                {{ $d['due']->isPast() ? 'Overdue' : $d['due']->format('M d') }}
              </span>
            </a>
          @empty
            <div class="empty-state py-4"><i class="bi bi-calendar-check"></i><p class="mb-0">Nothing due in the next 45 days.</p></div>
          @endforelse
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-lg-12">
      <div class="row g-4 h-100">
        <div class="col-xl-12 col-md-6">
          <div class="card h-100 mb-0">
            <div class="card-header"><h2 class="card-title">KRI Watchlist</h2><a href="{{ route('admin.kris.index') }}" class="small">All</a></div>
            @foreach ($kris as $kri)
              <a href="{{ route('admin.kris.show', $kri) }}" class="progress-container d-block text-decoration-none">
                <div class="progress-label-row">
                  <span class="progress-label text-truncate me-2">{{ $kri->name }}</span>
                  <span class="progress-value">{{ badge($kri->status, 'kri_status') }}</span>
                </div>
                <div class="progress"><div class="progress-bar {{ ['red' => 'bg-danger', 'amber' => 'bg-brand-orange', 'green' => 'bg-lime-accent'][$kri->status] }}" style="width: {{ $kri->utilisation }}%"></div></div>
              </a>
            @endforeach
          </div>
        </div>
        <div class="col-xl-12 col-md-6">
          <div class="card h-100 mb-0">
            <div class="card-header"><h2 class="card-title">AML Pipeline</h2><a href="{{ route('admin.aml-cases.index') }}" class="small">Cases</a></div>
            <div class="pipeline">
              @foreach ($aml as $stage)
                <div class="pipeline-row">
                  <span class="badge-table {{ $stage['tone'] }}">{{ $stage['label'] }}</span>
                  <strong>{{ $stage['count'] }}</strong>
                </div>
              @endforeach
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  window.OysterDashboard = {
    alertsSpark: @json($alertsCard['spark']),
    incidentsSpark: @json($incidentsCard['spark']),
    trend: @json($trend),
    residual: @json($residualBands),
    totalRisks: {{ $counts['risks'] }},
  };
</script>
<script src="{{ asset('admin-assets/js/dashboard.js') }}"></script>
@endpush
