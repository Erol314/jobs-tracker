<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The owner's own Google OAuth client, for reading Gmail. The secret is encrypted by the model cast.
        Schema::table('app_settings', function (Blueprint $table) {
            $table->string('google_client_id')->nullable();
            $table->text('google_client_secret')->nullable();
        });

        // The connected Gmail account (at most one row). Tokens are encrypted by the model casts.
        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->text('refresh_token');
            $table->text('access_token')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        // A reply found in Gmail: metadata and Gmail's preview only, never the body.
        Schema::create('mail_messages', function (Blueprint $table) {
            $table->id();
            $table->string('gmail_message_id')->unique();
            $table->string('gmail_thread_id');
            $table->string('from_name')->nullable();
            $table->string('from_email');
            $table->string('subject')->nullable();
            $table->string('snippet', 500)->nullable();
            $table->timestamp('received_at')->index();
            $table->string('status')->index();
            $table->foreignId('job_posting_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category')->nullable();
            $table->text('summary')->nullable();
            $table->string('suggested_stage')->nullable();
            $table->string('suggested_closed_reason')->nullable();
            $table->timestamp('suggestion_handled_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_accounts');
        Schema::table('app_settings', fn (Blueprint $table) => $table->dropColumn(['google_client_id', 'google_client_secret']));
    }
};
