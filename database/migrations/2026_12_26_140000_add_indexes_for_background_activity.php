<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** For the small question pages ask while something runs in the background: has anything changed since? */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', fn (Blueprint $table) => $table->index('updated_at'));
        Schema::table('mail_messages', fn (Blueprint $table) => $table->index('updated_at'));
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->index('updated_at');
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->dropIndex(['status', 'updated_at']);
            $table->dropIndex(['updated_at']);
        });
        Schema::table('mail_messages', fn (Blueprint $table) => $table->dropIndex(['updated_at']));
        Schema::table('job_postings', fn (Blueprint $table) => $table->dropIndex(['updated_at']));
    }
};
