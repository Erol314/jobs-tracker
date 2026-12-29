<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One answer to a practice question, and Claude's grade of it.
        Schema::create('practice_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->text('answer');
            $table->string('model');
            $table->string('status')->index();
            $table->unsignedTinyInteger('score')->nullable();
            $table->json('feedback')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('run_requested_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_attempts');
    }
};
