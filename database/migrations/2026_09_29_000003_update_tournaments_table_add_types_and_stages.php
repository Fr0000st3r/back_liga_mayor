<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Limpiamos los registros existentes de torneos para evitar inconsistencias de tipos/llaves foráneas
        Schema::disableForeignKeyConstraints();
        DB::table('tournament_teams')->truncate();
        DB::table('tournaments')->truncate();
        Schema::enableForeignKeyConstraints();

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn('type');
            $table->foreignId('tournament_type_id')->after('name')->constrained('tournament_types');
            $table->foreignId('current_stage_id')->nullable()->after('tournament_type_id')->constrained('stages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropForeign(['current_stage_id']);
            $table->dropForeign(['tournament_type_id']);
            $table->dropColumn(['current_stage_id', 'tournament_type_id']);
            $table->string('type', 30)->default('round_robin')->after('name');
        });
    }
};
