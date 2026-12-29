<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What Clippy changed on the app's pages. Kept apart from the chat, which the owner may clear.
        Schema::create('page_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('clippy_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('component')->nullable(); // the page, such as Jobs/Show; null: every page
            $table->text('css')->nullable();
            $table->text('js')->nullable();
            $table->boolean('once')->default(false); // a script to run a single time, not on every visit
            $table->timestamp('ran_at')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
        Schema::table('clippy_messages', function (Blueprint $table) {
            // The page the owner was looking at while asking: its component and the outline of its elements.
            $table->string('page')->nullable();
            $table->text('outline')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clippy_messages', fn (Blueprint $table) => $table->dropColumn(['page', 'outline']));
        Schema::dropIfExists('page_changes');
    }
};
