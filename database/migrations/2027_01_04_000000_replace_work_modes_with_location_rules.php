<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One list of work modes for every place becomes a "where × how" table (LocationRules), filled so every profile keeps
 * working as before: the wanted hybrid and on-site modes within the commute and in relocation countries, remote
 * wherever the owner could be hired from or has targeted (remote was never limited by the work modes), nothing for
 * jobs limited to other countries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->json('location_rules')->nullable();
        });
        foreach (DB::table('profiles')->get(['id', 'work_modes']) as $profile) {
            $modes = is_string($profile->work_modes) ? json_decode($profile->work_modes, true) : null;
            $wanted = is_array($modes) ? array_filter($modes, is_string(...)) : [];
            $office = array_values(array_intersect(['hybrid', 'onsite'], $wanted));
            DB::table('profiles')->where('id', $profile->id)->update(['location_rules' => json_encode([
                'near' => ['remote', ...$office], 'country' => ['remote'], 'relocate' => ['remote', ...$office],
                'region' => ['remote'], 'world' => [],
            ])]);
        }
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('work_modes');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->json('work_modes')->nullable();
        });
        foreach (DB::table('profiles')->get(['id', 'location_rules']) as $profile) {
            $rules = is_string($profile->location_rules) ? json_decode($profile->location_rules, true) : null;
            $modes = [];
            foreach (is_array($rules) ? $rules : [] as $row) {
                $modes = [...$modes, ...(is_array($row) ? array_filter($row, is_string(...)) : [])];
            }
            $modes = array_values(array_unique($modes));
            DB::table('profiles')->where('id', $profile->id)->update(['work_modes' => json_encode($modes)]);
        }
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('location_rules');
        });
    }
};
