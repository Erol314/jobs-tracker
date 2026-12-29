<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            // [{name, country, lat, lng, radius_km}]: where hybrid and on-site work is possible. The first is home;
            // more places (a second city) can follow later.
            $table->json('places')->nullable()->after('work_modes');
            // Country codes and groups (EU, EEA, EUROPE) to search remote jobs in, and the countries to rank first.
            $table->json('target_regions')->nullable()->after('places');
            $table->json('priority_countries')->nullable()->after('target_regions');
            // Working-hours window: a timezone (null: the profile's own) plus or minus this many hours.
            $table->string('tz_window_center')->nullable()->after('timezone');
            $table->unsignedTinyInteger('tz_window_hours')->nullable()->after('tz_window_center');
        });
        // Replaced by places, which know their distance.
        Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn('onsite_cities'));
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['places', 'target_regions', 'priority_countries', 'tz_window_center', 'tz_window_hours']);
            $table->json('onsite_cities')->nullable();
        });
    }
};
