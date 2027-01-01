<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_leads', function (Blueprint $table) {
            $table->id();
            $table->string('name_key', 100)->unique();
            $table->string('name', 200);
            $table->string('title', 250);
            $table->json('hints');
            $table->json('links');
            $table->string('status', 10)->default('pending');
            $table->string('provider', 20)->nullable();
            $table->string('token', 120)->nullable();
            $table->timestamp('tried_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_leads');
    }
};
