<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            // API mode: send checks nobody waits for (found jobs, bulk re-checks) in Batch API batches.
            $table->boolean('batch_checks')->default(false);
        });
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->boolean('in_batch')->default(false); // goes out in a batch, not on its own
            $table->string('batch_id')->nullable()->index(); // Anthropic's batch, once sent
        });
    }

    public function down(): void
    {
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->dropIndex(['batch_id']);
            $table->dropColumn(['in_batch', 'batch_id']);
        });
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('batch_checks');
        });
    }
};
