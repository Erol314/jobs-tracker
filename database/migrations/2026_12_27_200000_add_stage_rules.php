<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rules that move jobs between stages on their own (Settings → Automation). A job remembers who set its stage and
 * where it was before, so a rule move can be undone and a rule never undoes a move the owner made by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->json('stage_rules')->nullable(); // {rule: {mode, fit?, days?}}; missing keys use the defaults
        });
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('stage_set_by')->nullable(); // 'owner' or 'rule:<key>'; null = never moved
            $table->string('stage_before')->nullable(); // the stage before the current one
            $table->string('step_before')->nullable();
            $table->string('suggested_stage')->nullable(); // a rule in Suggest mode that is not about an email
            $table->string('suggested_closed_reason')->nullable();
            $table->string('suggested_rule')->nullable();
            $table->json('dismissed_rules')->nullable(); // suggestions turned down while in this stage
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn(['stage_set_by', 'stage_before', 'step_before', 'suggested_stage',
                'suggested_closed_reason', 'suggested_rule', 'dismissed_rules']);
        });
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('stage_rules');
        });
    }
};
