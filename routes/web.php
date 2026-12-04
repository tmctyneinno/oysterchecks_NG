<?php

use App\Admin\AdminPanel;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Admin\SearchController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

/*
|--------------------------------------------------------------------------
| Super admin back office
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {

    Route::middleware('guest:admin')->group(function () {
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'login'])->name('login.attempt');
    });

    Route::middleware(['auth:admin', 'admin.active'])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('logout', [LoginController::class, 'logout'])->name('logout');
        Route::get('search', SearchController::class)->name('search');

        Route::get('profile', [AccountController::class, 'profile'])->name('profile');
        Route::put('profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::put('profile/password', [AccountController::class, 'updatePassword'])->name('profile.password');
        Route::get('settings', [AccountController::class, 'settings'])->name('settings');
        Route::put('settings', [AccountController::class, 'updateSettings'])->name('settings.update');

        // Every GRC module registered in App\Admin\AdminPanel gets CRUD + workflow actions.
        foreach (AdminPanel::resources() as $slug => $resource) {
            Route::resource($slug, ResourceController::class)->parameters([$slug => 'id']);
            Route::post("$slug/{id}/actions/{action}", [ResourceController::class, 'action'])->name("$slug.action");
        }
    });
});
