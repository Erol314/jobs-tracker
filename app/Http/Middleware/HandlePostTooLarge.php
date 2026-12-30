<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\UploadError;
use Closure;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;

/** Laravel's post size check, but a too large upload on a page returns to the form with a message instead of a 413. */
final class HandlePostTooLarge
{
    public function __construct(private ValidatePostSize $validate) {}

    /**
     * @param  Closure(Request): mixed  $next
     *
     * @throws PostTooLargeException
     */
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            return $this->validate->handle($request, $next);
        } catch (PostTooLargeException $e) {
            if ($request->is('api/*') || $request->expectsJson()) {
                throw $e;
            }

            return back()->withErrors([
                'file' => UploadError::tooLargeMessage(),
            ]);
        }
    }
}
