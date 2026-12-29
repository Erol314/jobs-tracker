<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_assessments', function (Blueprint $table) {
            // Which profile and CV the verdict was made with, so the board can offer to check the older ones again.
            $table->string('profile_hash', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_assessments', function (Blueprint $table) {
            $table->dropColumn('profile_hash');
        });
    }
};
