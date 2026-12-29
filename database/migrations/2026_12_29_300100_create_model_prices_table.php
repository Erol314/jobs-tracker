<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every price the app counts with, in USD per million tokens. The code holds none: Anthropic's are read from
        // its price page every day (AnthropicPrices), the owner's own are set in Settings › AI spend and win.
        Schema::create('model_prices', function (Blueprint $table) {
            $table->id();
            $table->string('model')->unique(); // without a date suffix: claude-haiku-4-5, not claude-haiku-4-5-20251001
            $table->string('name')->nullable(); // as Anthropic's page names it
            // Anthropic's; cache_write is the five-minute cache, the app's only one.
            $table->decimal('input_usd', 12, 6)->nullable();
            $table->decimal('output_usd', 12, 6)->nullable();
            $table->decimal('cache_write_usd', 12, 6)->nullable();
            $table->decimal('cache_read_usd', 12, 6)->nullable();
            // Anthropic's price for prompts over long_prompt_from tokens, for a model that has one (Haiku 5.5).
            $table->unsignedInteger('long_prompt_from')->nullable();
            $table->decimal('long_input_usd', 12, 6)->nullable();
            $table->decimal('long_output_usd', 12, 6)->nullable();
            $table->decimal('long_cache_write_usd', 12, 6)->nullable();
            $table->decimal('long_cache_read_usd', 12, 6)->nullable();
            // The owner's own, all four or none.
            $table->decimal('own_input_usd', 12, 6)->nullable();
            $table->decimal('own_output_usd', 12, 6)->nullable();
            $table->decimal('own_cache_write_usd', 12, 6)->nullable();
            $table->decimal('own_cache_read_usd', 12, 6)->nullable();
            $table->timestamp('changed_at')->nullable(); // when Anthropic's price last changed, as the app saw it
            $table->timestamps();
        });
        Schema::table('app_settings', function (Blueprint $table) {
            $table->timestamp('prices_checked_at')->nullable(); // last time Anthropic's price page was read
            $table->text('prices_error')->nullable(); // why the last reading failed; null when it worked
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn(['prices_checked_at', 'prices_error']);
        });
        Schema::dropIfExists('model_prices');
    }
};
