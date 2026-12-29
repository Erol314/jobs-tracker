<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Set when the owner never wants this company's jobs: discovery drops them before they are stored.
            $table->timestamp('blocked_at')->nullable();
            $table->string('block_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['blocked_at', 'block_note']);
        });
    }
};
