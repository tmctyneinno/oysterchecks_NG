@php $admin = auth('admin')->user(); @endphp
<div class="sidebar-wrapper" id="sidebar">
  <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
    <i class="bi bi-shield-fill-check"></i>
    <span>{{ config('oyster.brand.name') }}</span>
  </a>

  <div class="flex-grow-1 overflow-y-auto sidebar-scroll">
    <div class="sidebar-menu-section">
      <div class="sidebar-menu-title">Overview</div>
      <ul class="sidebar-menu-list">
        <li class="sidebar-menu-item">
          <a href="{{ route('admin.dashboard') }}" class="sidebar-menu-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" title="Dashboard">
            <i class="bi bi-grid-fill"></i>
            <span>Dashboard</span>
          </a>
        </li>
      </ul>
    </div>

    @foreach ($navigation as $group => $resources)
      <div class="sidebar-menu-section">
        <div class="sidebar-menu-title">{{ $group }}</div>
        <ul class="sidebar-menu-list">
          @foreach ($resources as $resource)
            <li class="sidebar-menu-item">
              <a href="{{ route('admin.'.$resource::$slug.'.index') }}"
                 class="sidebar-menu-link {{ request()->routeIs('admin.'.$resource::$slug.'.*') ? 'active' : '' }}"
                 title="{{ $resource::$label }}">
                <i class="bi {{ $resource::$icon }}"></i>
                <span>{{ $resource::$label }}</span>
                @if (! empty($navBadges[$resource::$slug]))
                  <span class="sidebar-menu-badge">{{ $navBadges[$resource::$slug] }}</span>
                @endif
              </a>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach

    <div class="sidebar-menu-section">
      <div class="sidebar-menu-title">System</div>
      <ul class="sidebar-menu-list">
        <li class="sidebar-menu-item">
          <a href="{{ route('admin.settings') }}" class="sidebar-menu-link {{ request()->routeIs('admin.settings') ? 'active' : '' }}" title="Settings">
            <i class="bi bi-sliders"></i>
            <span>Platform Settings</span>
          </a>
        </li>
      </ul>
    </div>
  </div>

  <a href="{{ route('admin.profile') }}" class="sidebar-profile text-decoration-none">
    <span class="sidebar-profile-img avatar-initials" style="background-color: {{ avatar_color($admin->email) }}">{{ $admin->initials }}</span>
    <div class="sidebar-profile-info">
      <div class="sidebar-profile-name">{{ $admin->name }}</div>
      <div class="sidebar-profile-email">{{ $admin->email }}</div>
    </div>
  </a>
</div>
