<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What Claude read out of this version (residence, languages, skills with depth, domains); null: not read yet.
        Schema::table('cv_versions', function (Blueprint $table) {
            $table->json('details')->nullable()->after('skills');
        });
    }

    public function down(): void
    {
        Schema::table('cv_versions', fn (Blueprint $table) => $table->dropColumn('details'));
    }
};
