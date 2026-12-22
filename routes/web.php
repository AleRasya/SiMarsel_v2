<?php

use App\Http\Controllers\Account\AccountPageController;
use App\Http\Controllers\Performance\PerformancePageController;
use App\Models\Account;
use App\Models\Division;
use App\Models\PromoCode;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::view('/login', 'pages.auth.index')->middleware('guest')->name('login');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', PerformancePageController::class)->name('dashboard');
    Route::view('/tasks', 'pages.tasks.index')->name('tasks.index');
    Route::view('/creative-desk/dashboard', 'pages.creativedesk.dashboard')->name('creative-desk.dashboard');
    Route::view('/promo', 'pages.promo.index')
        ->can('viewAny', PromoCode::class)
        ->name('promo.index');
    Route::view('/creative-desk/create-konten', 'pages.create-konten.index')
        ->name('creative-desk.create-konten.index');
    Route::view('/creative-desk/data-talent', 'pages.creativedesk.data-talent')
        ->name('creative-desk.data-talent.index');
    Route::get('/settings', AccountPageController::class)
        ->can('viewAny', Account::class)
        ->name('settings.index');
    Route::view('/markaz', 'pages.settings.markaz-page')
        ->can('manage-markaz-integration')
        ->name('markaz.index');
    Route::redirect('/divisions', '/settings?tab=divisions')
        ->can('viewAny', Division::class)
        ->name('divisions.index');
});
