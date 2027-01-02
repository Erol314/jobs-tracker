<?php

declare(strict_types=1);

use App\Assessment\LanguageLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Profile languages become rows of a language and a level ("English B2" → English, B2), for the language check. */
return new class extends Migration
{
    public function up(): void
    {
        $this->convert(fn (mixed $l) => is_string($l) ? LanguageLevel::row($l) : $l);
    }

    public function down(): void
    {
        $this->convert(fn (mixed $l) => is_array($l)
            ? implode(' ', array_filter([$l['language'] ?? null, $l['level'] ?? null], is_string(...))) : $l);
    }

    /** @param  Closure(mixed): mixed  $entry */
    private function convert(Closure $entry): void
    {
        foreach (DB::table('profiles')->whereNotNull('languages')->pluck('languages', 'id') as $id => $json) {
            $list = is_string($json) ? json_decode($json, true) : null;
            if (is_array($list)) {
                DB::table('profiles')->where('id', $id)
                    ->update(['languages' => json_encode(array_values(array_map($entry, $list)))]);
            }
        }
    }
};
