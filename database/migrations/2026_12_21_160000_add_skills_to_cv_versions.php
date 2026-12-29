<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Skills Claude extracted from this version's text (null: not extracted yet), most important first.
        Schema::table('cv_versions', function (Blueprint $table) {
            $table->json('skills')->nullable()->after('text');
        });
    }

    public function down(): void
    {
        Schema::table('cv_versions', fn (Blueprint $table) => $table->dropColumn('skills'));
    }
};
