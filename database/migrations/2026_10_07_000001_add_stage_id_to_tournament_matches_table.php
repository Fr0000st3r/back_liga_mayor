<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_matches', function (Blueprint $table) {
            $table->foreignId('stage_id')->nullable()->after('tournament_id')->constrained('stages')->nullOnDelete();
        });

        // Asigna stage_id a los partidos existentes basándose en la etapa actual de su torneo
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                UPDATE tournament_matches tm
                SET stage_id = t.current_stage_id
                FROM tournaments t
                WHERE tm.tournament_id = t.id
            ");
        } else {
            DB::statement("
                UPDATE tournament_matches
                SET stage_id = (SELECT current_stage_id FROM tournaments WHERE tournaments.id = tournament_matches.tournament_id)
                WHERE tournament_id IN (SELECT id FROM tournaments)
            ");
        }
    }

    public function down(): void
    {
        Schema::table('tournament_matches', function (Blueprint $table) {
            $table->dropForeign(['stage_id']);
            $table->dropColumn('stage_id');
        });
    }
};
