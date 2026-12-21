<?php

namespace App\Http\Controllers;

use App\Assessment\Assessments;
use App\Http\Requests\StoreJobPostingRequest;
use App\Ingest\PageFetcher;
use App\Models\JobPosting;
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
        $url = $request->validated('url');
        if ($url && $existing = JobPosting::firstWhere('url', $url)) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Already on your board']);

            return to_route('jobs.show', $existing);
        }

        $text = $request->validated('text');
        if (blank($text)) {
            $text = $fetcher->fetchText($url);
            if ($text === null) {
                return back()->withInput()->withErrors(['text' => "Couldn't read this page (login or JavaScript). Paste the job description."]);
            }
        }

        $job = JobPosting::create(['url' => $url, 'description' => $text, 'source' => 'manual']);
        Assessments::queue($job);

        return to_route('jobs.show', $job);
    }

    public function show(JobPosting $jobPosting): Response
    {
        return Inertia::render('Jobs/Show', ['job' => $jobPosting]);
    }
}
