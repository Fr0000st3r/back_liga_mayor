<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Limpiar duplicados previos conservando el registro más reciente por liga
        $duplicateLeagueIds = DB::table('venues')
            ->select('league_id')
            ->groupBy('league_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('league_id');

        foreach ($duplicateLeagueIds as $leagueId) {
            $latestId = DB::table('venues')
                ->where('league_id', $leagueId)
                ->orderBy('id', 'desc')
                ->value('id');

            DB::table('venues')
                ->where('league_id', $leagueId)
                ->where('id', '!=', $latestId)
                ->delete();
        }

        Schema::table('venues', function (Blueprint $table) {
            $table->unique('league_id');
        });
    }

    public function down(): void
    {
        Schema::table('venues', function (Blueprint $table) {
            $table->dropUnique(['league_id']);
        });
    }
};
