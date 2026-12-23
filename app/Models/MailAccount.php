<?php

namespace App\Models;

use App\Mail\MailProvider;
use App\Mail\MailProviders;
use Illuminate\Database\Eloquent\Model;

/** The connected mailbox; the install has at most one. `provider` is a key of MailProviders::ALL. */
class MailAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['refresh_token', 'access_token'];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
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
