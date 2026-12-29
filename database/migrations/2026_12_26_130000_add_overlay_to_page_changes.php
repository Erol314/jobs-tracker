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
        Schema::table('page_changes', function (Blueprint $table) {
            // Above the whole app, such as a floating button: there one time, not again in each window.
            $table->boolean('overlay')->default(false);
        });
        // Scripts from before: those that add to the screen and do not look at what the pages show.
        DB::table('page_changes')->whereNull('component')
            ->where('js', 'like', '%document.body%')->where('js', 'not like', '%app.each(%')
            ->update(['overlay' => true]);
    }

    public function down(): void
    {
        Schema::table('page_changes', fn (Blueprint $table) => $table->dropColumn('overlay'));
    }
};
