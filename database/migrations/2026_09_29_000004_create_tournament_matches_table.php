<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues');
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->unsignedSmallInteger('round'); // Número de jornada / fecha
            $table->foreignId('team_local_id')->constrained('teams');
            $table->foreignId('team_visitor_id')->constrained('teams');
            $table->unsignedTinyInteger('local_score')->nullable();
            $table->unsignedTinyInteger('visitor_score')->nullable();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->boolean('is_draw')->default(false);
            $table->foreignId('venue_id')->nullable()->constrained('venues')->nullOnDelete();
            $table->dateTime('match_date')->nullable();
            $table->string('status', 20)->default('pending'); // 'pending', 'in_progress', 'finished', 'postponed', 'cancelled'
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_matches');
    }
};
