{{--
  Renders one App\Admin\Field with the template's form components.
  Vars: $field, $record (nullable), $bag (error bag name, default 'default'), $prefixId (optional)
--}}
@php
  $bag = $bag ?? 'default';
  $errs = $errors->getBag($bag);
  $id = ($prefixId ?? 'f').'_'.$field->name;
  $prefill = request()->query($field->name);
  $value = old($field->name, $prefill ?? $field->formValue($record ?? null));
  $hasError = $errs->has($field->name) || $errs->has($field->name.'.*');
  $invalid = $hasError ? 'is-invalid-custom' : '';
  $attrs = collect($field->attributes)->map(fn ($v, $k) => $k.'="'.e($v).'"')->implode(' ');
  $options = in_array($field->type, ['select', 'multiselect', 'checkboxes'], true) ? $field->resolveOptions() : [];
@endphp

<div class="col-12 col-md-{{ $field->col }}">
  @if ($field->type === 'toggle')
    <div class="form-switch-custom mt-md-4 pt-md-1">
      <input type="hidden" name="{{ $field->name }}" value="0">
      <input class="form-switch-input-custom" type="checkbox" name="{{ $field->name }}" value="1" id="{{ $id }}" @checked((bool) $value)>
      <label class="form-switch-label" for="{{ $id }}">{{ $field->label }}</label>
    </div>
  @else
    <label for="{{ $id }}" class="form-label-custom">
      {{ $field->label }} @if ($field->required)<span class="text-danger">*</span>@endif
    </label>

    @switch($field->type)
      @case('textarea')
        <textarea class="form-control-custom {{ $invalid }}" id="{{ $id }}" name="{{ $field->name }}" rows="3"
          placeholder="{{ $field->placeholder }}" {!! $attrs !!}>{{ $value }}</textarea>
        @break

      @case('select')
        <select class="form-select-custom {{ $invalid }}" id="{{ $id }}" name="{{ $field->name }}" {!! $attrs !!}>
          <option value="">{{ $field->placeholder ?? 'Select '.strtolower($field->label).'...' }}</option>
          @foreach ($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected((string) $value === (string) $optValue)>{{ $optLabel }}</option>
          @endforeach
        </select>
        @break

      @case('multiselect')
        @php $selected = array_map('strval', (array) $value); @endphp
        <div class="checklist-box {{ $hasError ? 'is-invalid-custom' : '' }}" data-checklist>
          <input type="hidden" name="{{ $field->name }}" value="">
          <div class="checklist-search">
            <i class="bi bi-search"></i>
            <input type="text" placeholder="Filter {{ strtolower($field->label) }}..." data-checklist-filter>
            <span class="checklist-count" data-checklist-count>{{ count(array_filter($selected)) }} selected</span>
          </div>
          <div class="checklist-items">
            @forelse ($options as $optValue => $optLabel)
              <label class="checklist-item" data-label="{{ strtolower($optLabel) }}">
                <input class="form-check-input-custom" type="checkbox" name="{{ $field->name }}[]" value="{{ $optValue }}" @checked(in_array((string) $optValue, $selected, true))>
                <span>{{ $optLabel }}</span>
              </label>
            @empty
              <div class="text-muted-green small p-2">Nothing to choose from yet.</div>
            @endforelse
          </div>
        </div>
        @break

      @case('checkboxes')
        @php $selected = array_map('strval', (array) $value); @endphp
        <div class="checkbox-grid {{ $hasError ? 'is-invalid-custom' : '' }}">
          <input type="hidden" name="{{ $field->name }}" value="">
          @foreach ($options as $optValue => $optLabel)
            <div class="form-check-custom">
              <input class="form-check-input-custom" type="checkbox" name="{{ $field->name }}[]" value="{{ $optValue }}" id="{{ $id }}_{{ $loop->index }}" @checked(in_array((string) $optValue, $selected, true))>
              <label class="form-check-label" for="{{ $id }}_{{ $loop->index }}">{{ $optLabel }}</label>
            </div>
          @endforeach
        </div>
        @break

      @default
        @php
          $type = match ($field->type) { 'datetime' => 'datetime-local', 'tags' => 'text', default => $field->type };
          $step = $field->type === 'number' && ! isset($field->attributes['step']) ? 'step=any' : '';
        @endphp
        @if ($field->prefix || $field->suffix)
          <div class="input-group-custom {{ $invalid }}">
            @if ($field->prefix)<span class="input-group-text-custom">{{ $field->prefix }}</span>@endif
            <input type="{{ $type }}" class="form-control-custom" id="{{ $id }}" name="{{ $field->name }}"
              value="{{ $field->type === 'password' ? '' : $value }}" placeholder="{{ $field->placeholder }}" {{ $step }} {!! $attrs !!}>
            @if ($field->suffix)<span class="input-group-text-custom">{{ $field->suffix }}</span>@endif
          </div>
        @else
          <input type="{{ $type }}" class="form-control-custom {{ $invalid }}" id="{{ $id }}" name="{{ $field->name }}"
            value="{{ $field->type === 'password' ? '' : $value }}" placeholder="{{ $field->placeholder }}"
            @if ($field->type === 'password') autocomplete="new-password" @endif {{ $step }} {!! $attrs !!}>
        @endif
    @endswitch
  @endif

  @if ($hasError)
    <div class="form-feedback-custom invalid-custom">
      <i class="bi bi-exclamation-circle-fill"></i> {{ $errs->first($field->name) ?: $errs->first($field->name.'.*') }}
    </div>
  @elseif ($field->help)
    <div class="form-help">{{ $field->help }}</div>
  @endif
</div>
