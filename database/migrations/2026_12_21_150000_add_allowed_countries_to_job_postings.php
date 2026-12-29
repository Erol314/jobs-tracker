<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Countries a remote job is limited to, when the board says so (Himalayas "location requirements").
        Schema::table('job_postings', function (Blueprint $table) {
            $table->json('allowed_countries')->nullable()->after('location_text');
        });

        // Himalayas jobs fetched before this column: their location text is "Remote (France, Spain)".
        // A list cut short at 250 characters loses its last name, which then just fails to match a country.
        DB::table('job_postings')->where('source', 'himalayas')->where('location_text', 'like', 'Remote (%')
            ->get(['id', 'location_text'])->each(function ($job) {
                $text = is_string($job->location_text) ? $job->location_text : '';
                $names = array_map('trim', explode(',', rtrim(substr($text, 8), ')')));
                DB::table('job_postings')->where('id', $job->id)->update(['allowed_countries' => json_encode($names)]);
            });
    }

    public function down(): void
    {
        Schema::table('job_postings', fn (Blueprint $table) => $table->dropColumn('allowed_countries'));
    }
};
