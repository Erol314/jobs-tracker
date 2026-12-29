<?php

declare(strict_types=1);

namespace App\Models;

use App\Mail\MailProvider;
use App\Mail\MailProviders;
use Illuminate\Database\Eloquent\Model;

/**
 * The connected mailbox; the install has at most one. `provider` is a key of MailProviders::ALL.
 * `watched_companies` holds the company names (lower case) the last complete check covered: a name not in it is new,
 * and its older mail is searched too.
 *
 * @property list<string>|null $watched_companies
 */
class MailAccount extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected $hidden = ['refresh_token', 'access_token'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'watched_companies' => 'array',
        ];
    }

    public function provider(): MailProvider
    {
        return MailProviders::get($this->provider);
    }

    public static function current(): ?self
    {
        return self::first();
    }
}
