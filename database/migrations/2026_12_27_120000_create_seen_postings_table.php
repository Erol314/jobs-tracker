<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every posting a board returned, so the next run skips it and paged boards know when to stop reading.
        Schema::create('seen_postings', function (Blueprint $table) {
            $table->id();
            $table->string('board');
            $table->string('external_id');
            // Reached the saving step (stored, or already known); false: no keyword, or a place the owner can't take.
            $table->boolean('kept');
            $table->timestamp('seen_at')->index();
            $table->unique(['board', 'external_id']);
        });

        Schema::table('job_boards', function (Blueprint $table) {
            // The profile filters the "not kept" rows were judged by; when they change, those rows are forgotten.
            $table->string('seen_filters_hash')->nullable();
            $table->unsignedInteger('last_pages')->nullable(); // pages read, for boards read page by page
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seen_postings');
        Schema::table('job_boards', function (Blueprint $table) {
            $table->dropColumn(['seen_filters_hash', 'last_pages']);
        });
    }
};
