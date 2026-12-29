<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Dev\SimulatorController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Platform\PlatformTenantController;
use App\Http\Controllers\Tenant\TranslationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('home');

// Session auth (minimal; MFA for privileged roles is a later slice).
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

// Personal locale selection (LOC-02).
Route::post('/locale', [LandingController::class, 'setLocale'])->name('locale.set')
    ->middleware(['auth', 'tenant.member']);

// Tenant console — requires auth + active membership in the resolved tenant.
Route::middleware(['auth', 'tenant.member'])->group(function () {
    Route::get('/translations', [TranslationController::class, 'index'])->name('translations.index');
    Route::post('/translations/draft', [TranslationController::class, 'startDraft'])->name('translations.draft');
    Route::post('/translations/draft/{version}/entry', [TranslationController::class, 'putEntry'])->name('translations.entry');
    Route::post('/translations/draft/{version}/publish', [TranslationController::class, 'publish'])->name('translations.publish');
    Route::post('/translations/rollback', [TranslationController::class, 'rollback'])->name('translations.rollback');
});

// Platform console — platform staff only (separate guard/boundary).
Route::middleware(['auth'])->prefix('platform')->group(function () {
    Route::get('/tenants', [PlatformTenantController::class, 'index'])->name('platform.tenants');
});

// Local-only Chapa SIMULATOR screens (never real money; disabled in production).
if (! app()->environment('production')) {
    Route::get('/_sim/chapa/checkout', [SimulatorController::class, 'checkout'])->name('sim.chapa.checkout');
    Route::post('/_sim/chapa/pay', [SimulatorController::class, 'pay'])->name('sim.chapa.pay');
}
