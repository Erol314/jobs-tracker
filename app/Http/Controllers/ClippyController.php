<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\QueueWorker;
use App\Assessment\AiUse;
use App\Clippy\Clippy;
use App\Clippy\PageCoder;
use App\Jobs\AnswerClippy;
use App\Models\AppSetting;
use App\Models\ClippyMessage;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The chat with the paperclip in the corner. Nothing is sent to Claude until the owner writes something. */
class ClippyController extends Controller
{
    private const MAX_LENGTH = 1000;

    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->session()->reflash(); // see ActivityController

        return $this->chat($user);
    }

    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $sent = $request->validate([
            'text' => ['required', 'string', 'max:'.self::MAX_LENGTH],
            'page' => ['nullable', 'string', 'max:100'],
            'outline' => ['nullable', 'string', 'max:20000'],
            'seen' => ['nullable', 'string', 'max:12000'],
        ]);
        $text = trim($sent['text']);
        // The page in front of the owner, for changing it; without one Clippy can only talk.
        $page = PageCoder::isPage($sent['page'] ?? '') ? $sent['page'] : null;
        $problem = match (true) {
            AiUse::paused() => AiUse::PAUSED_MESSAGE,
            ($why = Clippy::unavailable()) !== null => $why,
            $this->answerIsOpen($user) => 'One moment: I am still answering your last message.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['text' => $problem]);
        }

        $chat = ['user_id' => $user->id];
        ClippyMessage::create([
            ...$chat, 'role' => ClippyMessage::USER, 'status' => ClippyMessage::DONE, 'text' => $text,
        ]);
        $answer = ClippyMessage::create([
            ...$chat,
            'role' => ClippyMessage::ASSISTANT,
            'status' => ClippyMessage::PENDING,
            'page' => $page,
            'outline' => $page === null ? null : ($sent['outline'] ?? ''),
        ]);
        AnswerClippy::dispatch($answer->id, $sent['seen'] ?? null);

        return $this->chat($user);
    }

    public function destroy(#[CurrentUser] User $user): JsonResponse
    {
        ClippyMessage::where('user_id', $user->id)->delete();

        return $this->chat($user);
    }

    /** Shows or hides Clippy. */
    public function toggle(Request $request): RedirectResponse
    {
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        AppSetting::current()->update(['clippy_enabled' => $enabled]);

        return back();
    }

    private function answerIsOpen(User $user): bool
    {
        return (bool) ClippyMessage::where('user_id', $user->id)->latest('id')->first()?->isOpen();
    }

    private function chat(User $user): JsonResponse
    {
        return response()->json([
            'messages' => Clippy::messages($user),
            'unavailable' => Clippy::unavailable(),
            // An answer is waited for, and the worker that would write it is not running.
            'stalled' => $this->answerIsOpen($user) && QueueWorker::missing(AnswerClippy::QUEUE),
        ]);
    }
}
