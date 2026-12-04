<?php

namespace App\Providers;

use App\Admin\AdminPanel;
use App\Models\Alert;
use App\Models\Setting;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // The web app expects plain JSON (no {"data": ...} envelope).
        JsonResource::withoutWrapping();

        // Data shared by the admin shell (sidebar counters, notifications, banner).
        View::composer('admin.layouts.app', function ($view) {
            $view->with([
                'navigation' => AdminPanel::navigation(),
                'navBadges' => AdminPanel::badges(),
                'notifications' => rescue(fn () => Alert::open()
                    ->whereIn('severity', ['critical', 'high'])
                    ->latest('detected_at')->limit(5)->get(), collect(), false),
                'maintenanceBanner' => rescue(fn () => Setting::get('maintenance_banner'), null, false),
            ]);
        });
    }
}
