@extends('admin.layouts.auth')

@section('title', 'Sign in')

@section('content')
  <div class="login-card">
    <a href="{{ route('admin.login') }}" class="login-brand text-decoration-none">
      <i class="bi bi-shield-fill-check"></i>
      <span>{{ config('oyster.brand.name') }}</span>
    </a>

    <p class="login-subtitle">Super admin console. Sign in to manage the platform.</p>

    @if (session('success'))
      <div class="alert-custom alert-custom-success py-2"><i class="bi bi-check-circle-fill alert-custom-icon"></i><div class="alert-custom-content">{{ session('success') }}</div></div>
    @endif
    @error('email')
      <div class="alert-custom alert-custom-danger py-2"><i class="bi bi-exclamation-triangle-fill alert-custom-icon"></i><div class="alert-custom-content">{{ $message }}</div></div>
    @enderror

    <form action="{{ route('admin.login.attempt') }}" method="POST" id="loginForm" class="needs-validation" novalidate>
      @csrf
      <div class="login-form-group">
        <label for="email" class="login-form-label">Email address</label>
        <div class="login-input-group">
          <i class="bi bi-envelope input-icon"></i>
          <input type="email" id="email" name="email" value="{{ old('email') }}" class="login-input" placeholder="you@oysterchecks.com" required autofocus autocomplete="username">
        </div>
      </div>

      <div class="login-form-group">
        <label for="password" class="login-form-label">Password</label>
        <div class="login-input-group">
          <i class="bi bi-shield-lock input-icon"></i>
          <input type="password" id="password" name="password" class="login-input login-input-password" placeholder="••••••••" required autocomplete="current-password">
          <button type="button" class="password-toggle-btn" id="toggle-password" aria-label="Show password">
            <i class="bi bi-eye"></i>
          </button>
        </div>
      </div>

      <div class="login-options">
        <label class="custom-control-label">
          <input type="checkbox" class="custom-checkbox-input" name="remember" value="1" id="rememberMe" @checked(old('remember'))>
          <span>Keep me signed in</span>
        </label>
        <span class="forgot-password-link text-muted-green" title="Ask another super admin to reset it from Super Admins">Forgot password?</span>
      </div>

      <button type="submit" class="btn-login" id="btn-submit">
        <span>Sign in to dashboard</span>
        <i class="bi bi-arrow-right"></i>
      </button>
    </form>

    <div class="login-divider">Secure area</div>
    <p class="login-footer-text mb-0">
      <i class="bi bi-lock-fill"></i> Every sign-in is recorded in the tamper-evident audit log.
    </p>
  </div>
@endsection
