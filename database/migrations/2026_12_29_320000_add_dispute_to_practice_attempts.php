<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The owner's note when they disagree with a grade, and the grade they disagreed with.
        Schema::table('practice_attempts', function (Blueprint $table) {
            $table->text('dispute')->nullable();
            $table->json('first_grade')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('practice_attempts', function (Blueprint $table) {
            $table->dropColumn(['dispute', 'first_grade']);
        });
    }
};
