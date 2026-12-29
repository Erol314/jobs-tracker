<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\BackgroundActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        // Asked between a form post and the page it leads to, this must not use up that page's message.
        $request->session()->reflash();

        return response()->json(BackgroundActivity::current());
    }
}
