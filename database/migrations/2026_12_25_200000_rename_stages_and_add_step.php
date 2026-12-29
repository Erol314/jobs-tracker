<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Shortlisted" read as if the company had shortlisted you, so it became "To apply"; "In process" became
 * "Interviewing". Jobs also get a step inside their stage, such as the interview round.
 */
return new class extends Migration
{
    private const RENAMES = ['shortlisted' => 'to_apply', 'in_process' => 'interviewing'];

    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('step')->nullable(); // a Step of the current stage, e.g. the interview round
        });
        $this->rename(self::RENAMES);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::RENAMES));
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('step');
        });
    }

    /** @param array<string, string> $map */
    private function rename(array $map): void
    {
        foreach ($map as $from => $to) {
            DB::table('job_postings')->where('stage', $from)->update(['stage' => $to]);
            DB::table('mail_messages')->where('suggested_stage', $from)->update(['suggested_stage' => $to]);
            // Timeline entries read "shortlisted → applied".
            $events = DB::table('job_events')->where('type', 'stage_changed')->where('body', 'like', "%{$from}%");
            foreach ($events->get(['id', 'body']) as $e) {
                if (! is_string($e->body)) {
                    continue;
                }
                $body = preg_replace('/\b'.$from.'\b/', $to, $e->body);
                DB::table('job_events')->where('id', $e->id)->update(['body' => $body]);
            }
        }
    }
};
