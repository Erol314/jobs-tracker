<?php

namespace App\Http\Controllers;

use App\Auth\EmailCode;
use App\Auth\OwnerAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

/** Signing in with a code sent by email, and confirming with one that it is still the owner at the keyboard. */
class EmailCodeController extends Controller
{
    public function send(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = Str::lower($request->string('email')->toString());
        (new EmailCode(EmailCode::SIGN_IN))->send($email, OwnerAccount::withEmail($email) || OwnerAccount::open());

        return to_route('login');
    }

    public function signIn(Request $request): RedirectResponse
    {
        $email = (new EmailCode(EmailCode::SIGN_IN))->check($this->code($request));
        $user = OwnerAccount::withEmail($email) ?? $this->newOwner($email);
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        if ($user->hasEnabledTwoFactorAuthentication()) { // the code replaces the password, not the second step
            $request->session()->put(['login.id' => $user->id, 'login.remember' => true]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();

        return redirect()->intended(route('board'));
    }

    public function sendConfirmation(Request $request): RedirectResponse
    {
        (new EmailCode(EmailCode::CONFIRM))->send($this->user($request)->email);

        return to_route('password.confirm');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $email = (new EmailCode(EmailCode::CONFIRM))->check($this->code($request));
        if ($email !== $this->user($request)->email) { // changed since the code was sent
            throw ValidationException::withMessages(['email' => 'Your address has changed. Get a new code.']);
        }
        $request->session()->passwordConfirmed();

        return redirect()->intended(route('security.edit'));
    }

    private function newOwner(string $email): User
    {
        $user = OwnerAccount::open() ? OwnerAccount::create($email) : null;
        if ($user === null) {
            throw ValidationException::withMessages(['email' => 'This app has an owner by now. It is made for one.']);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Welcome! Your account is ready.']);

        return $user;
    }

    private function code(Request $request): string
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        return $request->string('code')->toString();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
