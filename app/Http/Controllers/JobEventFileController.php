<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\JobEvent;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobEventFileController extends Controller
{
    public function show(JobEvent $jobEvent): StreamedResponse
    {
        abort_unless(filled($jobEvent->file_path) && Storage::disk('local')->exists($jobEvent->file_path), 404);

        return Storage::disk('local')->download($jobEvent->file_path);
    }
}
