<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('normalized_name')->unique();
            $table->timestamps();
        });

        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();
            $table->string('location_text')->nullable();
            $table->longText('description');
            $table->string('url', 2048)->nullable()->unique();
            $table->string('source')->default('manual');
            $table->string('external_id')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->string('stage')->default('inbox')->index();
            $table->string('closed_reason')->nullable();
            $table->string('skip_reason')->nullable()->index();
            $table->timestamp('overridden_at')->nullable();
            $table->timestamp('stage_changed_at')->useCurrent();
            $table->timestamp('posting_closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_hiring_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('country', 2);
            $table->boolean('can_hire');
            $table->json('routes')->nullable();
            $table->text('evidence')->nullable();
            $table->foreignId('job_posting_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source');
            $table->timestamp('learned_at');
            $table->timestamps();
        });

        Schema::create('job_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->string('model');
            $table->string('status');
            $table->string('eligibility')->nullable();
            $table->unsignedTinyInteger('fit_score')->nullable();
            $table->json('data')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('called_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('job_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });

        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->json('citizenships');
            $table->char('residence_country', 2)->nullable();
            $table->string('timezone')->nullable();
            $table->json('hiring_routes');
            $table->boolean('has_eu_work_authorization')->default(false);
            $table->boolean('needs_visa_sponsorship')->default(false);
            $table->json('relocation_countries');
            $table->json('work_modes');
            $table->json('onsite_cities');
            $table->json('languages');
            $table->longText('cv_text')->nullable();
            $table->text('target_roles')->nullable();
            $table->json('must_have_keywords');
            $table->json('must_not_keywords');
            $table->unsignedInteger('min_salary')->nullable();
            $table->char('salary_currency', 3)->nullable();
            $table->string('seniority')->nullable();
            $table->text('dealbreakers')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->text('claude_api_key')->nullable();
            $table->string('default_model')->default('claude-haiku-5-5');
            $table->string('recheck_model')->default('claude-opus-5-5');
            $table->unsignedInteger('max_assessments_per_day')->default(200);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['app_settings', 'profiles', 'job_events', 'job_assessments', 'company_hiring_facts', 'job_postings', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
