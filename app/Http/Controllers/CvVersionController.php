<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\Rechecks;
use App\Cv\CvExtraction;
use App\Cv\CvExtractionFailed;
use App\Cv\CvTextExtractor;
use App\Jobs\ExtractCv;
use App\Models\CvVersion;
use App\Models\Profile;
use App\Support\UploadError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvVersionController extends Controller
{
    private const MAX_TEXT = 50000;

    public function index(): Response
    {
        $activeId = Profile::current()->active_cv_version_id;

        return Inertia::render('Cv/Index', [
            'versions' => CvVersion::withCount('events')->orderByDesc('number')->get()
                ->map(fn (CvVersion $v) => [
                    ...$v->only(['id', 'number', 'label', 'notes', 'original_name', 'text', 'created_at']),
                    'is_active' => $v->id === $activeId,
                    'has_file' => $v->file_path !== null,
                    'preview' => $v->previewKind(),
                    'sent_count' => $v->events_count,
                    'words' => str_word_count($v->text),
                ]),
            'extensions' => CvTextExtractor::EXTENSIONS,
            'maxFileBytes' => UploadError::MAX_CV_BYTES,
            'serverMaxBytes' => UploadError::serverLimitBytes(),
        ]);
    }

    public function store(Request $request, CvTextExtractor $extractor): RedirectResponse
    {
        $data = $request->validate([
            'file' => [
                'nullable',
                'required_without:text',
                'file',
                'extensions:'.implode(',', CvTextExtractor::EXTENSIONS),
                'max:10240',
            ],
            'text' => ['nullable', 'required_without:file', 'string', 'max:'.self::MAX_TEXT],
            'label' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'activate' => ['boolean'],
        ], [
            'file.uploaded' => UploadError::message($request->file('file')),
        ]);

        $file = $request->file('file');
        $file = $file instanceof UploadedFile ? $file : null; // the rules allow one file, never a list
        $text = $data['text'] ?? null;
        if ($file !== null) {
            try {
                $text = $extractor->extract($file->getPathname(), $file->getClientOriginalExtension());
            } catch (CvExtractionFailed $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
            if (mb_strlen($text) > self::MAX_TEXT) {
                throw ValidationException::withMessages(['file' => 'This file has more text than a CV should ('.self::MAX_TEXT.' characters max).']);
            }
        }

        $version = CvVersion::create([
            'number' => CvVersion::nextNumber(),
            'label' => filled($data['label'] ?? null) ? $data['label']
                : ($file !== null ? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) : 'Pasted text'),
            'notes' => $data['notes'] ?? null,
            'text' => $text,
            'file_path' => $file?->store('cv-versions', 'local'),
            'original_name' => $file?->getClientOriginalName(),
        ]);

        if ($request->boolean('activate', true) || Profile::current()->active_cv_version_id === null) {
            $version->activate();
        }
        ExtractCv::queueIfApi($version);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('CV v:n saved. Check the extracted text below.', ['n' => $version->number])]);

        return to_route('cv.show', $version);
    }

    public function show(Request $request, CvVersion $cvVersion): Response
    {
        $compare = $request->integer('compare');

        return Inertia::render('Cv/Show', [
            'version' => [
                ...$cvVersion->only(['id', 'number', 'label', 'notes', 'text', 'skills', 'original_name', 'created_at', 'updated_at']),
                'is_active' => $cvVersion->isActive(),
                'has_file' => $cvVersion->file_path !== null,
                'preview' => $cvVersion->previewKind(),
                'unread' => $cvVersion->unread(),
            ],
            'versions' => CvVersion::orderByDesc('number')->get(['id', 'number', 'label']),
            'compare' => $compare !== 0 && $compare !== $cvVersion->id
                ? CvVersion::find($compare, ['id', 'number', 'label', 'text'])
                : null,
            'sent' => $cvVersion->events()->with('jobPosting.company')->latest('occurred_at')->get()
                ->map(fn ($e) => [
                    'job_id' => $e->job_posting_id,
                    'title' => $e->jobPosting->title,
                    'company' => $e->jobPosting->company?->name,
                    'occurred_at' => $e->occurred_at,
                ]),
            'recheck' => $cvVersion->isActive() ? Rechecks::summary() : null,
        ]);
    }

    /** Label, notes, and corrections to the extracted text. */
    public function update(Request $request, CvVersion $cvVersion): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'text' => ['required', 'string', 'max:'.self::MAX_TEXT],
            'skills' => ['nullable', 'string', 'max:3000'],
        ]);
        // Emptying the skills asks for a fresh read of the whole CV; editing them keeps the details of the rest.
        $skills = $request->string('skills')->trim()->value();
        $skills = $skills !== '' ? CvExtraction::clean(explode(',', $skills)) : null;
        $cvVersion->update([
            'label' => $request->string('label')->value(),
            'notes' => $data['notes'] ?? null,
            'text' => $request->string('text')->value(),
            'skills' => $skills,
            'details' => $skills === null ? null : CvExtraction::withSkills($cvVersion->details, $skills),
        ]);
        if ($skills === null) {
            ExtractCv::queueIfApi($cvVersion);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('CV v:n updated.', ['n' => $cvVersion->number])]);

        return to_route('cv.show', $cvVersion);
    }

    /** Asks Claude to read this CV (again): after an error, or when a key came later. */
    public function read(CvVersion $cvVersion): RedirectResponse
    {
        ExtractCv::queueIfApi($cvVersion);

        return back();
    }

    public function activate(CvVersion $cvVersion): RedirectResponse
    {
        $cvVersion->activate();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Claude now judges jobs against CV v:n.', ['n' => $cvVersion->number])]);

        return back();
    }

    public function file(CvVersion $cvVersion): StreamedResponse
    {
        abort_unless(filled($cvVersion->file_path) && Storage::disk('local')->exists($cvVersion->file_path), 404);

        return Storage::disk('local')->download($cvVersion->file_path, $cvVersion->original_name);
    }

    /** The uploaded file, to be shown inside the page. Only PDF and DOCX: anything else is shown as its text. */
    public function preview(CvVersion $cvVersion): BinaryFileResponse
    {
        $kind = $cvVersion->previewKind();
        abort_unless(
            $kind !== null && filled($cvVersion->file_path) && Storage::disk('local')->exists($cvVersion->file_path),
            404,
        );

        return response()->file(Storage::disk('local')->path($cvVersion->file_path), [
            'Content-Type' => $kind === 'pdf'
                ? 'application/pdf'
                : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache',
        ]);
    }

    public function destroy(CvVersion $cvVersion): RedirectResponse
    {
        if ($cvVersion->isActive()) {
            throw ValidationException::withMessages(['version' => 'Make another version active before deleting this one.']);
        }
        $cvVersion->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('CV v:n deleted.', ['n' => $cvVersion->number])]);

        return to_route('cv.index');
    }
}
