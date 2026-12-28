<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('name');
            $table->string('base_url', 2048)->nullable();
            $table->text('api_key')->nullable();
            $table->string('default_model');
            $table->string('recheck_model')->nullable();
            $table->timestamps();
        });

        Schema::table('job_assessments', function (Blueprint $table) {
            $table->foreignId('provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
        });

        Schema::table('app_settings', function (Blueprint $table) {
            $table->foreignId('active_provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->json('agent_cli_paths')->nullable();
        });

        $now = now();
        $rows = DB::table('app_settings')->get();
        foreach ($rows as $row) {
            $providerId = DB::table('ai_providers')->insertGetId([
                'type' => 'anthropic',
                'name' => 'Anthropic',
                'base_url' => null,
                'api_key' => $row->claude_api_key,
                'default_model' => $row->default_model,
                'recheck_model' => $row->recheck_model,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $updates = ['active_provider_id' => $providerId];
            if ($row->assessment_mode === 'claude_code') {
                $updates['assessment_mode'] = 'agent_cli';
            }
            if (is_string($row->claude_cli_path) && $row->claude_cli_path !== '') {
                $updates['agent_cli_paths'] = json_encode(['claude_code' => $row->claude_cli_path]);
            }

            DB::table('app_settings')->where('id', $row->id)->update($updates);
        }

        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn(['claude_api_key', 'claude_cli_path']);
            $table->string('assessment_mode')->default('agent_cli')->change();
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->text('claude_api_key')->nullable();
            $table->string('claude_cli_path')->nullable();
            $table->string('assessment_mode')->default('claude_code')->change();
        });

        $rows = DB::table('app_settings')->get();
        foreach ($rows as $row) {
            $provider = null;
            if ($row->active_provider_id !== null) {
                $candidate = DB::table('ai_providers')->where('id', $row->active_provider_id)->first();
                if ($candidate !== null && $candidate->type === 'anthropic') {
                    $provider = $candidate;
                }
            }
            if ($provider === null) {
                $provider = DB::table('ai_providers')->where('type', 'anthropic')->orderBy('id')->first();
            }

            $paths = is_string($row->agent_cli_paths) ? json_decode($row->agent_cli_paths, true) : null;
            $updates = [
                'claude_cli_path' => is_array($paths) ? ($paths['claude_code'] ?? null) : null,
            ];
            if ($provider !== null) {
                $updates['claude_api_key'] = $provider->api_key;
                $updates['default_model'] = $provider->default_model;
                $updates['recheck_model'] = $provider->recheck_model ?? $provider->default_model;
            }
            if ($row->assessment_mode === 'agent_cli') {
                $updates['assessment_mode'] = 'claude_code';
            }

            DB::table('app_settings')->where('id', $row->id)->update($updates);
        }

        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_provider_id');
            $table->dropColumn('agent_cli_paths');
        });

        Schema::table('job_assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('provider_id');
        });

        Schema::dropIfExists('ai_providers');
    }
};
