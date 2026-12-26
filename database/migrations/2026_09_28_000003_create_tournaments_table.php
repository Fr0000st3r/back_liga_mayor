<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues');
            $table->foreignId('category_id')->constrained('categories');
            $table->string('name', 100);
            $table->string('type', 30); // 'knockout' (llaves/eliminación directa) | 'round_robin' (todos contra todos/puntos)
            $table->boolean('has_return_leg')->default(false); // ida y vuelta en fase regular / llaves
            $table->boolean('has_playoffs')->default(false); // aplica para torneos por puntos
            $table->unsignedTinyInteger('playoff_teams_count')->nullable(); // 2, 4, 8, 16 clasificados a liguilla
            $table->boolean('playoff_has_return_leg')->default(false); // ida y vuelta en liguilla
            $table->unsignedTinyInteger('points_per_win')->default(3);
            $table->unsignedTinyInteger('points_per_draw')->default(1);
            $table->unsignedTinyInteger('points_per_loss')->default(0);
            $table->string('status', 20)->default('draft'); // 'draft', 'in_progress', 'completed', 'cancelled'
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};
