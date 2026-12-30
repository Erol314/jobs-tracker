<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Board\StageRules;
use App\Enums\EventType;
use App\Enums\RuleMode;
use App\Models\JobPosting;
use App\Support\UploadError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class JobEventController extends Controller
{
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(EventType::class)->except([EventType::StageChanged, EventType::Email])],
            'body' => ['nullable', 'string', 'max:5000'],
            'occurred_at' => ['nullable', 'date'],
            'cv_version_id' => ['nullable', 'prohibited_unless:type,cv_sent', 'exists:cv_versions,id'],
            'file' => ['nullable', 'prohibited_unless:type,cv_sent', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ], [
            'file.uploaded' => UploadError::message($request->file('file')),
        ]);

        $file = $request->file('file');
        $event = $jobPosting->events()->create([
            'type' => $request->enum('type', EventType::class) ?? abort(422),
            'body' => $data['body'] ?? null,
            'occurred_at' => $data['occurred_at'] ?? now(),
            'cv_version_id' => $data['cv_version_id'] ?? null,
            'file_path' => $file instanceof UploadedFile ? $file->store('cv', 'local') : null,
        ]);
        if (StageRules::load()->afterEvent($event) === RuleMode::Auto) {
            $message = __('Moved to Applied. Undo it on the board card.');
            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        }

        return back();
    }
}
