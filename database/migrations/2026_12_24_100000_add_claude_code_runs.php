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
            $table->string('claude_cli_path')->nullable();
            $table->boolean('auto_check_new_jobs')->default(true);
        });
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->timestamp('run_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn(['claude_cli_path', 'auto_check_new_jobs']);
        });
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->dropColumn('run_requested_at');
        });
    }
};
