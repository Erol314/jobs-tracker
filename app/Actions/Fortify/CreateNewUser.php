<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<mixed>  $input  the form, as sent
     */
    #[\Override]
    public function create(array $input): User
    {
        $valid = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->safe();

        return User::create([
            'name' => $valid->string('name')->value(),
            'email' => $valid->string('email')->value(),
            'password' => $valid->string('password')->value(),
        ]);
    }
}
