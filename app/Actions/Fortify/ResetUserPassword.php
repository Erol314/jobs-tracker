<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<mixed>  $input  the form, as sent
     */
    public function reset(User $user, array $input): void
    {
        $valid = Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->safe();

        $user->forceFill([
            'password' => $valid->string('password')->value(),
        ])->save();
    }
}
