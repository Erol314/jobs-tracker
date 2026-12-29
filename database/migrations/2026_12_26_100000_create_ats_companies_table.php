<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ats_companies', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('token', 120);
            $table->string('name', 200);
            $table->string('origin', 10)->default('default');
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_fetched_at')->nullable();
            $table->unsignedSmallInteger('misses')->default(0);
            $table->timestamp('gone_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'token']);
            $table->index(['provider', 'last_fetched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ats_companies');
    }
};
