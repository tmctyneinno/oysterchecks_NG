<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title') · {{ config('oyster.brand.name') }} Admin</title>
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
    @yield('content')
  </div>
  <script src="{{ asset('admin-assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('admin-assets/js/auth.js') }}"></script>
</body>
</html>
