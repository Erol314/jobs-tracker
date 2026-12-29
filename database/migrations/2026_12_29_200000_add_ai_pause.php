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
            $table->timestamp('ai_paused_at')->nullable();
        });
        Schema::table('job_assessments', function (Blueprint $table) {
            // The model a Claude Code run was asked for, so a run stopped by a pause starts again with the same one.
            $table->string('run_model')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->dropColumn('run_model');
        });
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('ai_paused_at');
        });
    }
};
