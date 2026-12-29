<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MailStatus;
use App\Models\MailMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailMessage> */
class MailMessageFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [
            'provider' => 'gmail',
            'provider_message_id' => fake()->unique()->regexify('[0-9a-f]{16}'),
            'thread_id' => fake()->regexify('[0-9a-f]{16}'),
            'from_name' => 'Tailspin Travel Hiring',
            'from_email' => 'recruiting@tailspin.example',
            'subject' => 'Your application',
            'snippet' => 'Thank you for applying.',
            'received_at' => now(),
            'status' => MailStatus::Waiting,
        ];
    }
}
