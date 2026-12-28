<?php

namespace App\Http\Middleware;

use App\Http\UploadError;
use Closure;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;

class HandlePostTooLarge extends ValidatePostSize
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @return mixed
     *
     * @throws PostTooLargeException
     */
    #[\Override]
    public function handle($request, Closure $next)
    {
        try {
            return parent::handle($request, $next);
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
