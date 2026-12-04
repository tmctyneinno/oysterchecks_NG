@php $admin = auth('admin')->user(); @endphp
<header class="navbar-custom">
  <div class="navbar-left">
    <button class="btn-desktop-toggle d-none d-xl-flex align-items-center justify-content-center me-3" id="desktop-sidebar-toggle" aria-label="Minimize sidebar">
      <i class="bi bi-chevron-bar-left"></i>
    </button>
    <button class="sidebar-toggle-btn me-2" id="sidebar-toggle" aria-label="Toggle navigation">
      <i class="bi bi-list"></i>
    </button>

    <div class="dropdown ms-2">
      <button class="btn-quick-action dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="quick-actions-dropdown">
        <i class="bi bi-plus-lg"></i>
        <span>Create</span>
      </button>
      <ul class="dropdown-menu dropdown-menu-quick-action" aria-labelledby="quick-actions-dropdown">
        <li class="dropdown-header">Quick Actions</li>
        <li><a class="dropdown-item" href="{{ route('admin.alerts.create') }}"><i class="bi bi-bell"></i> New alert</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.risks.create') }}"><i class="bi bi-shield-exclamation"></i> New risk</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.incidents.create') }}"><i class="bi bi-exclamation-octagon"></i> Log incident</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.aml-cases.create') }}"><i class="bi bi-incognito"></i> Open AML case</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.users.create') }}"><i class="bi bi-person-plus"></i> New platform user</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="{{ route('admin.settings') }}"><i class="bi bi-gear"></i> Platform settings</a></li>
      </ul>
    </div>
  </div>

  <form class="navbar-search-wrapper" action="{{ route('admin.search') }}" method="GET" role="search">
    <input type="text" name="q" value="{{ request()->routeIs('admin.search') ? request('q') : '' }}" class="navbar-search-input" placeholder="Search risks, alerts, customers, users..." id="main-search" autocomplete="off">
    <button class="navbar-search-btn" type="submit" aria-label="Search">
      <i class="bi bi-search"></i>
    </button>
  </form>

  <div class="navbar-actions">
    <a href="{{ config('oyster.brand.frontend_url') }}" target="_blank" rel="noopener" class="navbar-action-btn me-1" title="Open the OysterChecks web app">
      <i class="bi bi-box-arrow-up-right"></i>
    </a>
    <button class="navbar-action-btn me-1" aria-label="Toggle fullscreen" id="btn-fullscreen">
      <i class="bi bi-arrows-fullscreen"></i>
    </button>

    <div class="dropdown">
      <button class="navbar-action-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="btn-notifications" data-bs-auto-close="outside">
        <i class="bi bi-bell"></i>
        @if ($notifications->isNotEmpty())
          <span class="navbar-action-badge"></span>
        @endif
      </button>
      <div class="dropdown-menu dropdown-menu-end dropdown-menu-notification p-0" aria-labelledby="btn-notifications">
        <div class="notification-header">
          <h6 class="notification-title">Needs attention</h6>
          <a class="btn-clear-all" href="{{ route('admin.alerts.index', ['view' => 'open']) }}">All alerts</a>
        </div>
        <div class="notification-list">
          @forelse ($notifications as $alert)
            <a href="{{ route('admin.alerts.show', $alert) }}" class="notification-item">
              <div class="notification-icon {{ $alert->severity === 'critical' ? 'bg-danger' : 'bg-warning' }} text-white">
                <i class="bi {{ $alert->severity === 'critical' ? 'bi-exclamation-octagon-fill' : 'bi-exclamation-triangle-fill' }}"></i>
              </div>
              <div class="notification-content">
                <p class="notification-text"><strong>{{ $alert->ref }}</strong> {{ str($alert->title)->limit(60) }}</p>
                <span class="notification-time">{{ $alert->module }} · {{ $alert->detected_at->diffForHumans() }}</span>
              </div>
              @if ($alert->status === 'open')
                <span class="notification-unread-dot"></span>
              @endif
            </a>
          @empty
            <div class="p-4 text-center text-muted-green">
              <i class="bi bi-check2-circle fs-3 d-block mb-2"></i>
              No critical or high alerts open.
            </div>
          @endforelse
        </div>
        <a href="{{ route('admin.alerts.index', ['view' => 'open']) }}" class="notification-footer">View all open alerts</a>
      </div>
    </div>

    <div class="dropdown ms-2">
      <button class="navbar-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="profile-dropdown">
        <span class="navbar-profile-img avatar-initials" style="background-color: {{ avatar_color($admin->email) }}">{{ $admin->initials }}</span>
        <span class="navbar-profile-name d-none d-md-inline">{{ $admin->name }}</span>
        <i class="bi bi-chevron-down navbar-profile-caret"></i>
      </button>
      <ul class="dropdown-menu dropdown-menu-end dropdown-menu-profile" aria-labelledby="profile-dropdown">
        <li class="dropdown-header">Super Administrator</li>
        <li><a class="dropdown-item" href="{{ route('admin.profile') }}"><i class="bi bi-person"></i> My account</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.settings') }}"><i class="bi bi-gear"></i> Settings</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.audit-log.index') }}"><i class="bi bi-journal-text"></i> Audit log</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> Sign out</button>
          </form>
        </li>
      </ul>
    </div>
  </div>
</header>
