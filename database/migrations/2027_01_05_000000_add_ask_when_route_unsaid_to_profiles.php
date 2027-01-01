<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            // A remote job limited to other countries that doesn't say how it hires: keep it marked "ask them" (true)
            // or skip it (LocationCheck).
            $table->boolean('ask_when_route_unsaid')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('ask_when_route_unsaid');
        });
    }
};
