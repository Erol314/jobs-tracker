<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Assessment\ClaudeModels;
use App\Discovery\Boards;
use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\DescriptionFormat;
use App\Enums\MailStatus;
use App\Http\Requests\StoreJobPostingRequest;
use App\Http\UploadError;
use App\Ingest\PageFetcher;
use App\Ingest\PostingText;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Profile;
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
        if (AiUse::paused()) {
            $message = __('Saved. Claude checks it once you resume AI use.');
            Inertia::flash('toast', ['type' => 'info', 'message' => $message]);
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
                'url' => $jobPosting->url,
                'source' => $sourceName($jobPosting->source),
                'also_seen' => array_map(fn (array $s) => ['source' => $sourceName($s['source']), 'url' => $s['url']], $jobPosting->also_seen ?? []),
                'description' => $jobPosting->description,
                'description_html' => PostingText::toHtml($jobPosting->description, $jobPosting->description_format),
                'stage' => $jobPosting->stage->value,
                'closed_reason' => $jobPosting->closed_reason?->value,
                'step' => $jobPosting->step?->value,
                'skip_reason' => $jobPosting->skip_reason?->value,
                'posting_closed' => $jobPosting->posting_closed_at !== null,
            ],
            'assessment' => $jobPosting->assessments()->where('status', 'done')->latest('id')->first()?->only(['model', 'eligibility', 'fit_score', 'data', 'created_at']),
            'assessments' => $jobPosting->assessments()->latest('id')
                ->get(['id', 'model', 'status', 'error', 'created_at', 'updated_at', 'run_requested_at'])
                ->map(fn (JobAssessment $a) => [
                    ...$a->only(['id', 'model', 'status', 'error', 'created_at']),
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
            'cvVersions' => CvVersion::orderByDesc('number')->get(['id', 'number', 'label']),
            'activeCvId' => Profile::current()->active_cv_version_id,
            'maxFileBytes' => UploadError::MAX_CV_BYTES,
            'serverMaxBytes' => UploadError::serverLimitBytes(),
            'assessmentMode' => AppSetting::current()->assessment_mode->value,
            'recheckModel' => ClaudeModels::nameOf(AppSetting::current()->recheck_model),
            'pendingReplies' => $jobPosting->mailMessages()->whereNotNull('suggested_stage')->whereNull('suggestion_handled_at')
                ->with('jobPosting.company')->latest('received_at')->get()
                ->map(fn (MailMessage $m) => $m->toRow($account, $paused)),
            'waitingReplies' => $jobPosting->mailMessages()->whereIn('status', [MailStatus::Waiting, MailStatus::Queued])
                ->with('jobPosting.company')->latest('received_at')->get()
                ->map(fn (MailMessage $m) => $m->toRow($account, $paused)),
            'facts' => $jobPosting->company?->hiringFacts()->when($country, fn ($q) => $q->where('country', $country))
                ->latest('learned_at')->get(['id', 'country', 'can_hire', 'evidence', 'source', 'learned_at']) ?? [],
        ]);
    }
}
