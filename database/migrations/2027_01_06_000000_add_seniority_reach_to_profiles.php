<?php

declare(strict_types=1);

use App\Assessment\Seniority;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->unsignedTinyInteger('seniority_reach_up')->default(1);
            $table->unsignedTinyInteger('seniority_reach_down')->default(1);
            $table->boolean('takes_manager_roles')->default(false);
        });
        // The level becomes a step on the ladder; text that names none is cleared, so the check decides nothing.
        foreach (DB::table('profiles')->whereNotNull('seniority')->pluck('seniority', 'id') as $id => $text) {
            DB::table('profiles')->where('id', $id)
                ->update(['seniority' => Seniority::fromText(is_string($text) ? $text : null)?->value]);
        }
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['seniority_reach_up', 'seniority_reach_down', 'takes_manager_roles']);
        });
    }
};
