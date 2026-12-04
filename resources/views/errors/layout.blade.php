<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('code') · {{ config('oyster.brand.name') }}</title>
  <link rel="icon" type="image/png" href="{{ asset('admin-assets/images/favicon.ico') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/libs/bootstrap/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/libs/bootstrap-icons/bootstrap-icons.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/css/main.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/css/oyster.css') }}">
</head>
<body>
  <div class="login-wrapper">
    <div class="login-bg-shape login-bg-shape-1"></div>
    <div class="login-bg-shape login-bg-shape-2"></div>
    <div class="login-card text-center">
      <a href="{{ url('/admin') }}" class="login-brand text-decoration-none">
        <i class="bi bi-shield-fill-check"></i>
        <span>{{ config('oyster.brand.name') }}</span>
      </a>
      <div class="error-title-huge">
        @php $digits = str_split((string) $__env->yieldContent('code')); @endphp
        <span>{{ $digits[0] ?? '' }}</span>
        <i class="bi bi-asterisk"></i>
        <span>{{ $digits[2] ?? '' }}</span>
      </div>
      <h2 class="error-subtitle">@yield('heading')</h2>
      <p class="error-desc">@yield('message')</p>
      <div class="error-actions-group">
        <a href="{{ url('/admin') }}" class="btn-custom btn-custom-primary"><i class="bi bi-house"></i> Back to dashboard</a>
        <a href="javascript:history.back()" class="btn-custom btn-custom-light"><i class="bi bi-arrow-left"></i> Go back</a>
      </div>
    </div>
  </div>
</body>
</html>
