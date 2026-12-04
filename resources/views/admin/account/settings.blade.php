@extends('admin.layouts.app')

@section('title', 'Platform settings')

@php
  $text = fn ($key) => old($key, $settings[$key]);
  $err = fn ($key) => $errors->has($key) ? 'is-invalid-custom' : '';
@endphp

@section('content')
  <x-admin.page-header title="Platform settings" subtitle="Organisation defaults, SLAs and security policy applied across OysterChecks." :crumbs="['Settings' => null]" />

  <form method="POST" action="{{ route('admin.settings.update') }}" novalidate>
    @csrf @method('PUT')

    <div class="row g-4 mb-4">
      <div class="col-12 col-lg-6">
        <div class="card border-light shadow-sm p-4 h-100 mb-0">
          <h5 class="card-title mb-4">Organisation</h5>
          <div class="mb-3">
            <label class="form-label-custom" for="company_name">Company name</label>
            <input class="form-control-custom {{ $err('company_name') }}" id="company_name" name="company_name" value="{{ $text('company_name') }}">
          </div>
          <div class="mb-3">
            <label class="form-label-custom" for="support_email">Support email</label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-envelope"></i></span>
              <input type="email" class="form-control-custom {{ $err('support_email') }}" id="support_email" name="support_email" value="{{ $text('support_email') }}">
            </div>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label-custom" for="default_jurisdiction">Default jurisdiction</label>
              <select class="form-select-custom" id="default_jurisdiction" name="default_jurisdiction">
                @foreach (enum_options('jurisdiction') as $v => $l)<option value="{{ $v }}" @selected($text('default_jurisdiction') == $v)>{{ $l }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label-custom" for="base_currency">Base currency</label>
              <select class="form-select-custom" id="base_currency" name="base_currency">
                @foreach (enum_options('currency') as $v => $l)<option value="{{ $v }}" @selected($text('base_currency') == $v)>{{ $l }}</option>@endforeach
              </select>
            </div>
          </div>
          <div class="mt-3">
            <label class="form-label-custom" for="maintenance_banner">Maintenance banner</label>
            <input class="form-control-custom" id="maintenance_banner" name="maintenance_banner" value="{{ $text('maintenance_banner') }}" placeholder="Shown at the top of every admin page when set">
          </div>
        </div>
      </div>

      <div class="col-12 col-lg-6">
        <div class="card border-light shadow-sm p-4 h-100 mb-0">
          <h5 class="card-title mb-4">SLAs & review cycles</h5>
          @foreach ([
              'alert_ack_minutes' => ['Default alert acknowledgement SLA', 'minutes'],
              'privileged_review_days' => ['Privileged access review cycle', 'days'],
              'sar_submission_days' => ['SAR submission target after decision', 'days'],
          ] as $key => [$label, $unit])
            <div class="mb-3">
              <label class="form-label-custom" for="{{ $key }}">{{ $label }}</label>
              <div class="input-group-custom {{ $err($key) }}">
                <input type="number" class="form-control-custom" id="{{ $key }}" name="{{ $key }}" value="{{ $text($key) }}">
                <span class="input-group-text-custom">{{ $unit }}</span>
              </div>
              @error($key)<div class="form-feedback-custom invalid-custom"><i class="bi bi-exclamation-circle-fill"></i> {{ $message }}</div>@enderror
            </div>
          @endforeach
        </div>
      </div>

      <div class="col-12">
        <div class="card border-light shadow-sm p-4 mb-0">
          <h5 class="card-title mb-4">Security policy for platform users</h5>
          <div class="row g-3 align-items-end">
            <div class="col-md-4">
              <label class="form-label-custom" for="password_min_length">Minimum password length</label>
              <div class="input-group-custom {{ $err('password_min_length') }}">
                <input type="number" class="form-control-custom" id="password_min_length" name="password_min_length" value="{{ $text('password_min_length') }}">
                <span class="input-group-text-custom">characters</span>
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label-custom" for="session_timeout_minutes">Idle session timeout</label>
              <div class="input-group-custom {{ $err('session_timeout_minutes') }}">
                <input type="number" class="form-control-custom" id="session_timeout_minutes" name="session_timeout_minutes" value="{{ $text('session_timeout_minutes') }}">
                <span class="input-group-text-custom">minutes</span>
              </div>
            </div>
            <div class="col-md-4">
              <div class="form-switch-custom mb-2">
                <input type="hidden" name="require_mfa" value="0">
                <input class="form-switch-input-custom" type="checkbox" id="require_mfa" name="require_mfa" value="1" @checked((bool) $text('require_mfa'))>
                <label class="form-switch-label" for="require_mfa">Require MFA for all users</label>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="form-actions-bar">
      <span class="text-muted-green small">Changes are recorded in the audit log.</span>
      <button type="submit" class="btn-custom btn-custom-primary ms-auto"><i class="bi bi-check2"></i> Save settings</button>
    </div>
  </form>
@endsection
