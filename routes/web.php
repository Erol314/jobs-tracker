<?php

use App\Http\Controllers\JobPostingController;
use App\Http\Controllers\JobProfileController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('job-profile', [JobProfileController::class, 'edit'])->name('job-profile.edit');
    Route::put('job-profile', [JobProfileController::class, 'update'])->name('job-profile.update');

    Route::get('jobs/create', [JobPostingController::class, 'create'])->name('jobs.create');
    Route::post('jobs', [JobPostingController::class, 'store'])->name('jobs.store');
    Route::get('jobs/{jobPosting}', [JobPostingController::class, 'show'])->name('jobs.show');
});

require __DIR__.'/settings.php';
