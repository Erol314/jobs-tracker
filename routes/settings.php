<?php

use App\Http\Controllers\Settings\AiSettingsController;
use App\Http\Controllers\Settings\AutomationSettingsController;
use App\Http\Controllers\Settings\EmailSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::redirect('settings/claude', '/settings/ai');
    Route::get('settings/ai', [AiSettingsController::class, 'edit'])->name('ai-settings.edit');
    Route::put('settings/ai', [AiSettingsController::class, 'update'])->name('ai-settings.update');
    Route::post('settings/ai/providers', [AiSettingsController::class, 'storeProvider'])
        ->name('ai-settings.providers.store');
    Route::put('settings/ai/providers/{aiProvider}', [AiSettingsController::class, 'updateProvider'])
        ->name('ai-settings.providers.update');
    Route::delete('settings/ai/providers/{aiProvider}', [AiSettingsController::class, 'destroyProvider'])
        ->name('ai-settings.providers.destroy');
    Route::post('settings/ai/refresh-models', [AiSettingsController::class, 'refreshModels'])
        ->name('ai-settings.refresh-models');
    Route::post('settings/ai/check-waiting', [AiSettingsController::class, 'checkWaiting'])
        ->name('ai-settings.check-waiting');

    Route::get('settings/email', [EmailSettingsController::class, 'edit'])->name('email-settings.edit');
    Route::put('settings/email', [EmailSettingsController::class, 'update'])->name('email-settings.update');

    Route::get('settings/automation', [AutomationSettingsController::class, 'edit'])
        ->name('automation-settings.edit');
    Route::put('settings/automation', [AutomationSettingsController::class, 'update'])
        ->name('automation-settings.update');
    Route::post('settings/automation/apply-existing', [AutomationSettingsController::class, 'applyExisting'])
        ->name('automation-settings.apply-existing');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
