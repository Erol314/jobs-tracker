<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\AiSpendSettingsController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\AutomationSettingsController;
use App\Http\Controllers\Settings\ClaudeSettingsController;
use App\Http\Controllers\Settings\EmailSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\WallpaperController;
use App\Http\Middleware\ConfirmWithoutPassword;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/email/code', [ProfileController::class, 'sendEmailCode'])
        ->middleware([RequirePassword::class, 'throttle:6,1'])
        ->name('profile.email-code');
    Route::post('settings/profile/email', [ProfileController::class, 'confirmEmail'])
        ->middleware(RequirePassword::class)
        ->name('profile.email');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware(ConfirmWithoutPassword::class)
        ->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware(['throttle:6,1', ConfirmWithoutPassword::class])
        ->name('user-password.update');

    Route::get('settings/appearance', [AppearanceController::class, 'edit'])->name('appearance.edit');
    Route::post('settings/appearance/wallpaper', [WallpaperController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('appearance.wallpaper.store');
    Route::delete('settings/appearance/wallpaper', [WallpaperController::class, 'destroy'])
        ->name('appearance.wallpaper.destroy');
    Route::get('settings/appearance/wallpaper/{file}', [WallpaperController::class, 'show'])
        ->whereIn('file', ['sharp', 'frost'])
        ->name('appearance.wallpaper.show');

    Route::get('settings/claude', [ClaudeSettingsController::class, 'edit'])->name('claude-settings.edit');
    Route::put('settings/claude', [ClaudeSettingsController::class, 'update'])->name('claude-settings.update');
    Route::post('settings/claude/refresh-models', [ClaudeSettingsController::class, 'refreshModels'])->name('claude-settings.refresh-models');
    Route::post('settings/claude/check-waiting', [ClaudeSettingsController::class, 'checkWaiting'])->name('claude-settings.check-waiting');

    Route::get('settings/email', [EmailSettingsController::class, 'edit'])->name('email-settings.edit');
    Route::put('settings/email', [EmailSettingsController::class, 'update'])->name('email-settings.update');

    Route::get('settings/ai-spend', [AiSpendSettingsController::class, 'edit'])->name('ai-spend-settings.edit');
    Route::put('settings/ai-spend', [AiSpendSettingsController::class, 'update'])->name('ai-spend-settings.update');
    Route::put('settings/ai-spend/prices', [AiSpendSettingsController::class, 'updatePrices'])
        ->name('ai-spend-settings.update-prices');
    Route::post('settings/ai-spend/check-prices', [AiSpendSettingsController::class, 'checkPrices'])
        ->name('ai-spend-settings.check-prices');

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
