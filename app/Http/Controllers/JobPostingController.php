<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Discovery\ApplyLinks;
use App\Discovery\Boards;
use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\DescriptionFormat;
use App\Enums\MailStatus;
use App\Http\Requests\StoreJobPostingRequest;
use App\Ingest\PageFetcher;
use App\Ingest\PostingText;
use App\Location\ApplyBlock;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Profile;
use App\Support\UploadError;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class JobPostingController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Jobs/Create');
    }

    public function store(StoreJobPostingRequest $request, PageFetcher $fetcher): RedirectResponse
    {
        $url = $request->postingUrl();
        if ($url !== null && ($existing = JobPosting::firstWhere('url', $url)) !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Already on your board']);

            return to_route('jobs.show', $existing);
        }

        $text = $request->postingText();
        $format = DescriptionFormat::Text; // pasted by hand: formatted by guessing when shown
        if ($text === null) {
            $text = $url === null ? null : $fetcher->fetchMarkdown($url);
            if ($text === null) {
                return back()->withInput()->withErrors(['text' => "Couldn't read this page (login or JavaScript). Paste the job description."]);
            }
            $format = DescriptionFormat::Markdown;
        }

        $job = JobPosting::create([
            'url' => $url, 'description' => $text, 'description_format' => $format, 'source' => 'manual',
        ]);
        $assessment = Assessments::queue($job);
        if ($assessment->status === AssessmentStatus::Waiting && AppSetting::current()->auto_check_new_jobs) {
            Assessments::runInClaudeCode([$assessment->id]);
        }

        return to_route('jobs.show', $job);
    }

    public function show(JobPosting $jobPosting): Response
    {
        $jobPosting->load('company');
        $country = Profile::current()->residence_country;
        $boards = Boards::all();
        $paused = AiUse::paused();
        $account = MailAccount::current();
        $sourceName = fn (string $key) => isset($boards[$key]) ? $boards[$key]->name() : 'added by hand';

        return Inertia::render('Jobs/Show', [
            'job' => [
                'id' => $jobPosting->id,
                'title' => $jobPosting->title,
                'company' => $jobPosting->company?->name,
                'company_id' => $jobPosting->company?->id,
                'company_blocked' => $jobPosting->company?->blocked_at !== null,
                'location_text' => $jobPosting->location_text,
                'source' => $sourceName($jobPosting->source),
                'links' => array_map(fn (array $l) => ['source' => $l['source'], 'url' => $l['url']],
                    ApplyLinks::for($jobPosting, $boards)), // best place to apply first
                'stage' => $jobPosting->stage->value,
                'closed_reason' => $jobPosting->closed_reason?->value,
                'step' => $jobPosting->step?->value,
                'skip_reason' => $jobPosting->skip_reason?->value,
                'posting_closed' => $jobPosting->posting_closed_at !== null,
            ],
            'applyBlocked' => ApplyBlock::for($jobPosting, Profile::current(), $boards),
            // Apart from the job, and built only when asked for, like the lists below: the page's reload while
            // background work runs leaves them out (Jobs/Show.vue, useActivityReload).
            'description' => fn () => [
                'text' => $jobPosting->description,
                'html' => PostingText::toHtml($jobPosting->description, $jobPosting->description_format),
            ],
            'assessment' => $jobPosting->assessments()->where('status', 'done')->latest('id')->first()?->only(['model', 'eligibility', 'fit_score', 'data', 'created_at']),
            'assessments' => $jobPosting->assessments()->latest('id')
                ->get(['id', 'model', 'status', 'error', 'created_at', 'run_requested_at', 'updated_at', 'in_batch'])
                ->map(fn (JobAssessment $a) => [
                    ...$a->only(['id', 'model', 'status', 'error', 'created_at', 'in_batch']),
                    'running' => $a->isRunning($paused),
                ]),
            'events' => $jobPosting->events()->with('cvVersion:id,number,label')->latest('occurred_at')->latest('id')
                ->get(['id', 'type', 'body', 'file_path', 'cv_version_id', 'occurred_at'])
                ->map(fn ($e) => [
                    ...$e->only(['id', 'type', 'body', 'occurred_at']),
                    'has_file' => $e->file_path !== null,
                    'cv_version' => $e->cvVersion?->only(['id', 'number', 'label']),
                ]),
            'coverLetter' => $jobPosting->coverLetters()->with('cvVersion:id,number,label')->latest('id')->first()
                ?->toPage(),
            'closedReasons' => array_column(ClosedReason::cases(), 'value'),
            'cvVersions' => fn () => CvVersion::orderByDesc('number')->get(['id', 'number', 'label']),
            'activeCvId' => fn () => Profile::current()->active_cv_version_id,
            'maxFileBytes' => UploadError::MAX_CV_BYTES,
            'serverMaxBytes' => UploadError::serverLimitBytes(),
            'assessmentMode' => fn () => AppSetting::current()->assessment_mode->value,
            'pendingReplies' => $jobPosting->mailMessages()->whereNotNull('suggested_stage')->whereNull('suggestion_handled_at')
                ->with('jobPosting.company')->latest('received_at')->get()
                ->map(fn (MailMessage $m) => $m->toRow($account, $paused)),
            'waitingReplies' => $jobPosting->mailMessages()->whereIn('status', [MailStatus::Waiting, MailStatus::Queued])
                ->latest('received_at')->get()->map(fn (MailMessage $m) => $m->toRow($account, $paused)),
            'facts' => $jobPosting->company?->hiringFacts()->when($country, fn ($q) => $q->where('country', $country))
                ->latest('learned_at')->get(['id', 'country', 'can_hire', 'evidence', 'source', 'learned_at']) ?? [],
        ]);
    }
}
