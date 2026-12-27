<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('app:create-owner {email} {--name=Owner}')]
#[Description('Create the single owner account of this install (public registration is disabled)')]
class CreateOwner extends Command
{
    public function handle(): int
    {
        if (User::exists()) {
            $this->error('An owner already exists. This install supports one user.');

            return self::FAILURE;
        }

        $email = $this->argument('email');
        if (Validator::make(['email' => $email], ['email' => 'email'])->fails()) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (leave it empty to sign in with codes sent by email)');
        if (filled($password)) {
            if ($password !== $this->secret('Confirm password')) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
            if (! is_string($password) || strlen($password) < 8) {
                $this->error('Password must be at least 8 characters.');

                return self::FAILURE;
            }
        }

        // No mail server is assumed on a self-hosted install, so the owner starts verified.
        $password = filled($password) ? $password : null;
        User::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password])
            ->forceFill(['email_verified_at' => now()])->save();
        $this->info("Owner {$email} created. Sign in at ".url('/login'));

        return self::SUCCESS;
    }
}
