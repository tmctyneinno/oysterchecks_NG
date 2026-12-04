@extends('admin.layouts.app')

@section('title', 'My account')

@section('content')
  <x-admin.page-header title="My account" subtitle="Your super admin profile and sign-in security." :crumbs="['My account' => null]" />

  <div class="row g-4 mb-4">
    <div class="col-12 col-lg-6">
      <form method="POST" action="{{ route('admin.profile.update') }}" class="card border-light shadow-sm p-4 h-100 mb-0" novalidate>
        @csrf @method('PUT')
        <div class="d-flex align-items-center gap-3 mb-4">
          <x-admin.avatar :name="$admin->name" :size="56" />
          <div>
            <h5 class="card-title mb-0">{{ $admin->name }}</h5>
            <span class="text-muted-green small">Super Administrator · last sign-in {{ $admin->last_login_at?->diffForHumans() ?? 'never' }}</span>
          </div>
        </div>

        @foreach (['name' => ['Full name', 'text'], 'email' => ['Email address', 'email'], 'phone' => ['Phone', 'text']] as $key => [$label, $type])
          <div class="mb-3">
            <label for="p_{{ $key }}" class="form-label-custom">{{ $label }}</label>
            <input type="{{ $type }}" class="form-control-custom @error($key, 'profile') is-invalid-custom @enderror" id="p_{{ $key }}" name="{{ $key }}" value="{{ old($key, $admin->{$key}) }}">
            @error($key, 'profile')<div class="form-feedback-custom invalid-custom"><i class="bi bi-exclamation-circle-fill"></i> {{ $message }}</div>@enderror
          </div>
        @endforeach

        <div class="mt-auto pt-2">
          <button type="submit" class="btn-custom btn-custom-primary"><i class="bi bi-check2"></i> Save profile</button>
        </div>
      </form>
    </div>

    <div class="col-12 col-lg-6">
      <form method="POST" action="{{ route('admin.profile.password') }}" class="card border-light shadow-sm p-4 h-100 mb-0" novalidate>
        @csrf @method('PUT')
        <h5 class="card-title mb-4">Change password</h5>

        @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $key => $label)
          <div class="mb-3">
            <label for="pw_{{ $key }}" class="form-label-custom">{{ $label }}</label>
            <input type="password" class="form-control-custom @error($key, 'password') is-invalid-custom @enderror" id="pw_{{ $key }}" name="{{ $key }}" autocomplete="{{ $key === 'current_password' ? 'current-password' : 'new-password' }}">
            @error($key, 'password')<div class="form-feedback-custom invalid-custom"><i class="bi bi-exclamation-circle-fill"></i> {{ $message }}</div>@enderror
          </div>
        @endforeach
        <p class="form-help">At least 8 characters, including letters and numbers.</p>

        <div class="mt-auto pt-2">
          <button type="submit" class="btn-custom btn-custom-secondary"><i class="bi bi-key"></i> Update password</button>
        </div>
      </form>
    </div>

    <div class="col-12">
      <div class="card border-light shadow-sm p-4 mb-0">
        <div class="card-header mb-2">
          <h2 class="card-title">Your recent activity</h2>
          <a href="{{ route('admin.audit-log.index', ['actor_type' => 'admin', 'search' => $admin->name]) }}" class="small">Full log</a>
        </div>
        @forelse ($activity as $entry)
          <div class="timeline-item">
            <span class="timeline-dot"></span>
            <div>
              <div class="timeline-title"><code class="audit-action">{{ $entry->action }}</code> {{ $entry->detail['title'] ?? '' }}</div>
              <div class="timeline-meta">{{ $entry->created_at->format('M d, Y H:i') }} · {{ $entry->ip_address }}</div>
            </div>
          </div>
        @empty
          <p class="text-muted-green mb-0">No activity yet.</p>
        @endforelse
      </div>
    </div>
  </div>
@endsection
