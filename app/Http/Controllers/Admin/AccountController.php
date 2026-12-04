<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * The signed-in super admin's own profile and the platform settings.
 */
class AccountController extends Controller
{
    public function profile(Request $request): View
    {
        return view('admin.account.profile', [
            'admin' => $request->user('admin'),
            'activity' => AuditLog::where('actor_type', 'admin')->where('actor_id', $request->user('admin')->id)->latest('id')->limit(8)->get(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $admin = $request->user('admin');

        $data = $request->validateWithBag('profile', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('admins')->ignore($admin->id)],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $admin->update($data);
        AuditLog::record('admin.profile_updated', $admin, ['fields' => array_keys($admin->getChanges())]);

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password:admin'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $request->user('admin')->update(['password' => $data['password']]);
        AuditLog::record('admin.password_changed', $request->user('admin'));

        return back()->with('success', 'Password changed.');
    }

    public function settings(): View
    {
        return view('admin.account.settings', ['settings' => $this->settingsValues()]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'support_email' => ['required', 'email'],
            'default_jurisdiction' => ['required', Rule::in(array_keys(enum_options('jurisdiction')))],
            'base_currency' => ['required', Rule::in(array_keys(enum_options('currency')))],
            'alert_ack_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'privileged_review_days' => ['required', 'integer', 'min:7', 'max:365'],
            'sar_submission_days' => ['required', 'integer', 'min:1', 'max:30'],
            'password_min_length' => ['required', 'integer', 'min:8', 'max:64'],
            'session_timeout_minutes' => ['required', 'integer', 'min:5', 'max:720'],
            'require_mfa' => ['nullable', 'boolean'],
            'maintenance_banner' => ['nullable', 'string', 'max:255'],
        ]);

        $data['require_mfa'] = $request->boolean('require_mfa');
        Setting::put($data);
        AuditLog::record('settings.updated', null, ['keys' => array_keys($data)]);

        return back()->with('success', 'Platform settings saved.');
    }

    public static function defaults(): array
    {
        return [
            'company_name' => 'OysterChecks',
            'support_email' => 'support@oysterchecks.com',
            'default_jurisdiction' => 'UK',
            'base_currency' => 'GBP',
            'alert_ack_minutes' => 120,
            'privileged_review_days' => 90,
            'sar_submission_days' => 7,
            'password_min_length' => 12,
            'session_timeout_minutes' => 30,
            'require_mfa' => 1,
            'maintenance_banner' => '',
        ];
    }

    private function settingsValues(): array
    {
        return collect(self::defaults())->map(fn ($default, $key) => Setting::get($key, $default))->all();
    }
}
