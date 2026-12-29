<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Postings of the last run that mention a must-have keyword, between "fetched" and "new".
        Schema::table('job_boards', function (Blueprint $table) {
            $table->unsignedInteger('last_matched')->nullable()->after('last_found');
        });
    }

    public function down(): void
    {
        Schema::table('job_boards', fn (Blueprint $table) => $table->dropColumn('last_matched'));
    }
};
