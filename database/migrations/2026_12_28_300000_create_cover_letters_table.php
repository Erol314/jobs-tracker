<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cover_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cv_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model');
            $table->string('status')->index();
            $table->text('notes')->nullable();
            $table->string('language')->nullable();
            $table->string('length')->default('short');
            $table->text('generated_text')->nullable();
            $table->text('text')->nullable();
            $table->json('data')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('run_requested_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cover_letters');
    }
};
