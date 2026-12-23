<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The connected Gmail account; the install has at most one. */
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

    public static function current(): ?self
    {
        return self::first();
    }
}
