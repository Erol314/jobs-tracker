<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Descriptions saved so far are plain text; new ones from boards and fetched pages are Markdown.
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('description_format', 16)->default('text')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', fn (Blueprint $table) => $table->dropColumn('description_format'));
    }
};
