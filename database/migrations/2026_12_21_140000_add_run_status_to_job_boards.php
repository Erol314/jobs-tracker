<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Live state of a fetch, polled by the Sources page: idle | queued | running, plus the current step.
        Schema::table('job_boards', function (Blueprint $table) {
            $table->string('status')->default('idle');
            $table->json('progress')->nullable();
            $table->timestamp('status_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_boards', fn (Blueprint $table) => $table->dropColumn(['status', 'progress', 'status_changed_at']));
    }
};
