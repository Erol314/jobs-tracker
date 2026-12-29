<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The usage ledger: one row per call to Claude, or per job when one Claude Code run checked several.
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->string('via'); // api | claude_code
            $table->string('model');
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->nullable(); // an estimate; null when the model's price is unknown
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('stop_reason')->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('shared_by')->default(1); // rows that split one call between them
            // Copied in, so the sums per board survive a job being edited or deleted.
            $table->foreignId('job_posting_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
    }
};
