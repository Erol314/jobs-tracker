<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AiUseController;
use App\Http\Controllers\AtsCompanyController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BoardRecheckController;
use App\Http\Controllers\BoardSearchController;
use App\Http\Controllers\ClippyController;
use App\Http\Controllers\CompanyBlockController;
use App\Http\Controllers\CoverLetterController;
use App\Http\Controllers\CvVersionController;
use App\Http\Controllers\EmailCodeController;
use App\Http\Controllers\GmailConnectionController;
use App\Http\Controllers\JobEventController;
use App\Http\Controllers\JobEventFileController;
use App\Http\Controllers\JobOverrideController;
use App\Http\Controllers\JobPostingController;
use App\Http\Controllers\JobProfileController;
use App\Http\Controllers\JobRecheckController;
use App\Http\Controllers\JobRuleMoveController;
use App\Http\Controllers\JobStageController;
use App\Http\Controllers\JobStepController;
use App\Http\Controllers\KeywordPreviewController;
use App\Http\Controllers\MailAccountController;
use App\Http\Controllers\PageChangeController;
use App\Http\Controllers\RepliesController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\UsageController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/board')->name('home');

Route::middleware('guest')->group(function () {
    Route::post('login/code', [EmailCodeController::class, 'send'])->name('email-code.send');
    Route::post('login/code/check', [EmailCodeController::class, 'signIn'])->name('email-code.sign-in');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/board')->name('dashboard');
    Route::get('board', [BoardController::class, 'index'])->name('board');
    Route::get('board/search', BoardSearchController::class)->name('board.search');
    Route::post('board/recheck', [BoardRecheckController::class, 'store'])->name('board.recheck');
    Route::put('ai-use', [AiUseController::class, 'update'])->name('ai-use.update');
    Route::get('usage', [UsageController::class, 'index'])->name('usage');
    Route::get('activity', [ActivityController::class, 'show'])->name('activity');
    Route::get('clippy', [ClippyController::class, 'index'])->name('clippy.index');
    Route::post('clippy', [ClippyController::class, 'store'])->middleware('throttle:20,1')->name('clippy.store');
    Route::delete('clippy', [ClippyController::class, 'destroy'])->name('clippy.destroy');
    Route::patch('clippy', [ClippyController::class, 'toggle'])->name('clippy.toggle');
    Route::post('page-changes', [PageChangeController::class, 'store'])->name('page-changes.store');
    Route::delete('page-changes', [PageChangeController::class, 'allOff'])->name('page-changes.all-off');
    Route::get('page-changes/{change}/export', [PageChangeController::class, 'export'])->whereNumber('change')
        ->name('page-changes.export');
    Route::patch('page-changes/{change}', [PageChangeController::class, 'update'])->whereNumber('change')
        ->name('page-changes.update');
    Route::delete('page-changes/{change}', [PageChangeController::class, 'destroy'])->whereNumber('change')
        ->name('page-changes.destroy');
    Route::post('page-changes/{change}/run', [PageChangeController::class, 'run'])->whereNumber('change')
        ->name('page-changes.run');
    Route::patch('jobs/{jobPosting}/stage', [JobStageController::class, 'update'])->name('jobs.stage');
    Route::patch('jobs/{jobPosting}/step', [JobStepController::class, 'update'])->name('jobs.step');
    Route::post('jobs/{jobPosting}/undo-move', [JobRuleMoveController::class, 'undo'])->name('jobs.undo-move');
    Route::post('jobs/{jobPosting}/suggestion/accept', [JobRuleMoveController::class, 'accept'])
        ->name('jobs.suggestion.accept');
    Route::post('jobs/{jobPosting}/suggestion/dismiss', [JobRuleMoveController::class, 'dismiss'])
        ->name('jobs.suggestion.dismiss');
    Route::post('jobs/{jobPosting}/override', [JobOverrideController::class, 'store'])->name('jobs.override');
    Route::post('jobs/{jobPosting}/events', [JobEventController::class, 'store'])->name('jobs.events.store');
    Route::post('jobs/{jobPosting}/recheck', [JobRecheckController::class, 'store'])->name('jobs.recheck');
    Route::post('jobs/{jobPosting}/check-now', [JobRecheckController::class, 'now'])->name('jobs.check-now');
    Route::post('jobs/{jobPosting}/cover-letters', [CoverLetterController::class, 'store'])
        ->name('jobs.cover-letters.store');
    Route::patch('cover-letters/{coverLetter}', [CoverLetterController::class, 'update'])->name('cover-letters.update');
    Route::post('companies/{company}/block', [CompanyBlockController::class, 'store'])->name('companies.block');
    Route::delete('companies/{company}/block', [CompanyBlockController::class, 'destroy'])->name('companies.unblock');
    Route::get('events/{jobEvent}/file', [JobEventFileController::class, 'show'])->name('jobs.events.file');

    Route::get('job-profile', [JobProfileController::class, 'edit'])->name('job-profile.edit');
    Route::put('job-profile', [JobProfileController::class, 'update'])->name('job-profile.update');
    Route::get('job-profile/keyword-preview', KeywordPreviewController::class)->name('job-profile.keyword-preview');
    Route::post('job-profile/keyword-suggestions', [JobProfileController::class, 'suggestKeywords'])->name('job-profile.suggest-keywords');

    Route::get('sources', [SourceController::class, 'index'])->name('sources.index');
    Route::put('sources/himalayas/api-key', [SourceController::class, 'saveHimalayasKey'])
        ->name('sources.himalayas-key.update');
    Route::delete('sources/himalayas/api-key', [SourceController::class, 'removeHimalayasKey'])
        ->name('sources.himalayas-key.destroy');
    Route::get('sources/{board}/companies', [AtsCompanyController::class, 'index'])->name('sources.companies.index');
    Route::post('sources/{board}/companies', [AtsCompanyController::class, 'store'])->name('sources.companies.store');
    Route::patch('sources/{board}/companies/{company}', [AtsCompanyController::class, 'update'])
        ->name('sources.companies.update');
    Route::patch('sources/{board}', [SourceController::class, 'update'])->name('sources.update');
    Route::post('sources/run', [SourceController::class, 'runAll'])->name('sources.run-all');
    Route::post('sources/{board}/run', [SourceController::class, 'run'])->name('sources.run');

    Route::get('cv', [CvVersionController::class, 'index'])->name('cv.index');
    Route::post('cv', [CvVersionController::class, 'store'])->name('cv.store');
    Route::get('cv/{cvVersion}', [CvVersionController::class, 'show'])->name('cv.show');
    Route::put('cv/{cvVersion}', [CvVersionController::class, 'update'])->name('cv.update');
    Route::post('cv/{cvVersion}/activate', [CvVersionController::class, 'activate'])->name('cv.activate');
    Route::post('cv/{cvVersion}/read', [CvVersionController::class, 'read'])->name('cv.read');
    Route::get('cv/{cvVersion}/file', [CvVersionController::class, 'file'])->name('cv.file');
    Route::get('cv/{cvVersion}/preview', [CvVersionController::class, 'preview'])->name('cv.preview');
    Route::delete('cv/{cvVersion}', [CvVersionController::class, 'destroy'])->name('cv.destroy');

    Route::get('jobs/create', [JobPostingController::class, 'create'])->name('jobs.create');
    Route::post('jobs', [JobPostingController::class, 'store'])->name('jobs.store');
    Route::get('jobs/{jobPosting}', [JobPostingController::class, 'show'])->name('jobs.show');

    Route::get('gmail/connect', [GmailConnectionController::class, 'connect'])->name('gmail.connect');
    Route::get('gmail/callback', [GmailConnectionController::class, 'callback'])->name('gmail.callback');
    Route::delete('mail', [MailAccountController::class, 'disconnect'])->name('mail.disconnect');
    Route::get('replies', [RepliesController::class, 'index'])->name('replies.index');
    Route::post('replies/sort', [RepliesController::class, 'sort'])->name('replies.sort');
    Route::post('replies/{mailMessage}/accept', [RepliesController::class, 'accept'])->name('replies.accept');
    Route::post('replies/{mailMessage}/dismiss', [RepliesController::class, 'dismiss'])->name('replies.dismiss');
    Route::post('mail/check', [MailAccountController::class, 'check'])->name('mail.check');
});

require __DIR__.'/settings.php';
