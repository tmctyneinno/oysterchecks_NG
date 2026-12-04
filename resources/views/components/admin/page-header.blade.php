{{-- <x-admin.page-header title="..." subtitle="..." :crumbs="['Label' => url|null]"> <x-slot:actions>...</x-slot:actions> --}}
@props(['title', 'subtitle' => null, 'crumbs' => []])
<div class="page-header">
  <div class="min-w-0">
    <nav aria-label="breadcrumb" class="mb-1">
      <ol class="breadcrumb mb-0 small">
        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}" class="text-decoration-none text-muted-green">Home</a></li>
        @foreach ($crumbs as $label => $url)
          @if ($url)
            <li class="breadcrumb-item"><a href="{{ $url }}" class="text-decoration-none text-muted-green">{{ $label }}</a></li>
          @else
            <li class="breadcrumb-item active text-main" aria-current="page">{{ $label }}</li>
          @endif
        @endforeach
      </ol>
    </nav>
    <h1 class="page-title">{{ $title }}</h1>
    @if ($subtitle)
      <p class="page-subtitle">{{ $subtitle }}</p>
    @endif
  </div>
  @isset($actions)
    <div class="page-header-actions">{{ $actions }}</div>
  @endisset
</div>
