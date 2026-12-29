<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('model_prices', function (Blueprint $table) {
            // Anthropic's Batch API prices (USD per million tokens); cache prices in a batch get the same share off.
            $table->decimal('batch_input_usd', 12, 6)->nullable();
            $table->decimal('batch_output_usd', 12, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('model_prices', function (Blueprint $table) {
            $table->dropColumn(['batch_input_usd', 'batch_output_usd']);
        });
    }
};
