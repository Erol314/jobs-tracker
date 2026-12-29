<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 'claude_code': jobs wait until the owner runs the check from Claude Code (their own subscription).
        // 'api': the queue worker calls the Claude API with the stored key.
        Schema::table('app_settings', function (Blueprint $table) {
            $table->string('assessment_mode')->default('claude_code');
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', fn (Blueprint $table) => $table->dropColumn('assessment_mode'));
    }
};
