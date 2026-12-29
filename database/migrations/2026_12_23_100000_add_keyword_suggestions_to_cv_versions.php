<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Search keywords Claude suggests from this version's details (must-have, too broad, must-not); null: none yet.
        Schema::table('cv_versions', function (Blueprint $table) {
            $table->json('keyword_suggestions')->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('cv_versions', fn (Blueprint $table) => $table->dropColumn('keyword_suggestions'));
    }
};
