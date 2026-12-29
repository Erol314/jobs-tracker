<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One request for practice questions for a job: written by Claude in the background, like a cover letter.
        Schema::create('practice_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cv_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model');
            $table->string('status')->index();
            $table->string('step')->nullable();
            $table->text('focus')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('run_requested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('practice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_set_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('skill');
            $table->text('requirement')->nullable();
            $table->string('type');
            $table->string('difficulty');
            $table->text('question');
            $table->text('why')->nullable();
            $table->json('points');
            $table->text('reference')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_items');
        Schema::dropIfExists('practice_sets');
    }
};
