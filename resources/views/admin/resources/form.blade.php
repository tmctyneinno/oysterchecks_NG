@extends('admin.layouts.app')

@php
  $editing = $record->exists;
  $title = $editing ? 'Edit '.strtolower($resource::$singular) : 'New '.strtolower($resource::$singular);
  $sections = collect($resource->form())
      ->map(fn ($fields) => collect($fields)->filter(fn ($f) => $editing ? $f->onEdit : $f->onCreate))
      ->filter(fn ($fields) => $fields->isNotEmpty());
@endphp

@section('title', $title)

@section('content')
  <x-admin.page-header
      :title="$editing ? $resource->title($record) : $title"
      :subtitle="$editing ? 'Update the details below and save your changes.' : $resource::$description"
      :crumbs="array_filter([
          $resource::$label => $resource::route('index'),
          ($editing ? $resource->title($record) : null) => $editing ? $resource::route('show', $record->getKey()) : null,
          ($editing ? 'Edit' : 'Create') => null,
      ], fn ($v, $k) => $k !== '', ARRAY_FILTER_USE_BOTH)" />

  @if ($errors->any())
    <div class="alert-custom alert-custom-danger">
      <i class="bi bi-exclamation-triangle-fill alert-custom-icon"></i>
      <div class="alert-custom-content">
        <strong>Please fix {{ $errors->count() }} {{ str('error')->plural($errors->count()) }}:</strong>
        {{ collect($errors->all())->take(3)->implode(' ') }}
      </div>
    </div>
  @endif

  <form method="POST" action="{{ $editing ? $resource::route('update', $record->getKey()) : $resource::route('store') }}" novalidate>
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="row g-4 mb-4">
      @foreach ($sections as $sectionTitle => $fields)
        <div class="col-12 {{ $sections->count() > 1 && ! ($loop->last && $loop->odd) ? 'col-xl-6' : '' }}">
          <div class="card border-light shadow-sm p-4 h-100 mb-0">
            <h5 class="card-title mb-4">{{ $sectionTitle }}</h5>
            <div class="row g-3">
              @foreach ($fields as $field)
                @include('admin.partials.field', ['field' => $field, 'record' => $record])
              @endforeach
            </div>
          </div>
        </div>
      @endforeach
    </div>

    <div class="form-actions-bar">
      <span class="text-muted-green small d-none d-md-inline"><span class="text-danger">*</span> Required fields</span>
      <div class="d-flex gap-2 ms-auto">
        <a href="{{ $editing ? $resource::route('show', $record->getKey()) : $resource::route('index') }}" class="btn-custom btn-custom-light">Cancel</a>
        <button type="submit" class="btn-custom btn-custom-primary">
          <i class="bi bi-check2"></i> {{ $editing ? 'Save changes' : 'Create '.strtolower($resource::$singular) }}
        </button>
      </div>
    </div>
  </form>
@endsection
