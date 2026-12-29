<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->string('label');
            $table->text('notes')->nullable();
            $table->longText('text');
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->timestamps();
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->foreignId('active_cv_version_id')->nullable()->constrained('cv_versions')->nullOnDelete();
        });

        Schema::table('job_events', function (Blueprint $table) {
            $table->foreignId('cv_version_id')->nullable()->constrained('cv_versions')->nullOnDelete();
        });

        // A CV pasted before versions existed becomes v1 and stays the one Claude reads.
        $profile = DB::table('profiles')->whereNotNull('cv_text')->where('cv_text', '!=', '')->first();
        if ($profile !== null) {
            $id = DB::table('cv_versions')->insertGetId([
                'number' => 1, 'label' => 'Pasted text', 'text' => $profile->cv_text,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('profiles')->where('id', $profile->id)->update(['active_cv_version_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('job_events', fn (Blueprint $table) => $table->dropConstrainedForeignId('cv_version_id'));
        Schema::table('profiles', fn (Blueprint $table) => $table->dropConstrainedForeignId('active_cv_version_id'));
        Schema::dropIfExists('cv_versions');
    }
};
