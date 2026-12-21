<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Run state of one job board; the board's fetcher is App\Discovery\Boards::get($key). */
class JobBoard extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['enabled' => true];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'last_run_at' => 'datetime', 'last_found' => 'integer', 'last_matched' => 'integer', 'last_added' => 'integer'];
    }

    public static function for(string $key): self
    {
        return self::firstOrCreate(['key' => $key]);
    }
}
