<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // State of each job board the app fetches from (the boards themselves are classes in app/Discovery/Boards).
        Schema::create('job_boards', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->unsignedInteger('last_found')->nullable();
            $table->unsignedInteger('last_added')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::table('job_postings', function (Blueprint $table) {
            // The same job seen on other boards: [{source, url}].
            $table->json('also_seen')->nullable();
            $table->index(['source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropIndex(['source', 'external_id']);
            $table->dropColumn('also_seen');
        });
        Schema::dropIfExists('job_boards');
    }
};
