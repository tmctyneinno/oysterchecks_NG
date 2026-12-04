<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Dashboard') · {{ config('oyster.brand.name') }} Admin</title>
  <meta name="description" content="{{ config('oyster.brand.name') }} super admin back office">
  <link rel="icon" type="image/png" href="{{ asset('admin-assets/images/favicon.ico') }}">

  <link rel="stylesheet" href="{{ asset('admin-assets/libs/bootstrap/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/libs/bootstrap-icons/bootstrap-icons.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/libs/apexcharts/apexcharts.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/libs/flatpickr/flatpickr.min.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/css/main.css') }}">
  <link rel="stylesheet" href="{{ asset('admin-assets/css/oyster.css') }}">
  @stack('styles')
</head>
<body>

  @include('admin.partials.sidebar')

  <div class="main-wrapper">
    @include('admin.partials.navbar')

    @if ($maintenanceBanner)
      <div class="alert-custom alert-custom-warning">
        <i class="bi bi-megaphone-fill alert-custom-icon"></i>
        <div class="alert-custom-content">{{ $maintenanceBanner }}</div>
      </div>
    @endif

    @include('admin.partials.flash')

    @yield('content')

    @include('admin.partials.footer')
  </div>

  @include('admin.partials.confirm-modal')

  <script src="{{ asset('admin-assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('admin-assets/libs/apexcharts/apexcharts.min.js') }}"></script>
  <script src="{{ asset('admin-assets/libs/flatpickr/flatpickr.min.js') }}"></script>
  <script src="{{ asset('admin-assets/js/admin.js') }}"></script>
  @stack('scripts')
</body>
</html>
