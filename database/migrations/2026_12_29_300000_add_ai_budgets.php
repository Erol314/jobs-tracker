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
            // USD; null = no budget. Reaching one pauses AI use.
            $table->decimal('ai_budget_day', 10, 2)->nullable();
            $table->decimal('ai_budget_month', 10, 2)->nullable();
            // Why AI use is paused: owner, day_budget or month_budget. Null while it is on.
            $table->string('ai_paused_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn(['ai_budget_day', 'ai_budget_month', 'ai_paused_reason']);
        });
    }
};
