<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_fails_when_no_valid_parameters_are_provided(): void
    {
        $response = $this->postJson('/api/dev/clean-data', []);

        $response->assertStatus(422)
            ->assertJson([
                'status' => false,
                'message' => 'No se especificaron tablas válidas para limpiar.',
            ]);
    }

    public function test_cleans_tournament_matches_when_matches_param_is_provided(): void
    {
        $response = $this->postJson('/api/dev/clean-data', [
            'matches' => true,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'cleaned_tables' => ['tournament_matches'],
            ]);
    }

    public function test_cleans_tournament_teams_when_tournaments_teams_param_is_provided(): void
    {
        $response = $this->postJson('/api/dev/clean-data', [
            'tournaments_teams' => true,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'cleaned_tables' => ['tournament_teams'],
            ]);
    }

    public function test_cleans_tournaments_when_tournaments_param_is_provided(): void
    {
        $response = $this->postJson('/api/dev/clean-data', [
            'tournaments' => true,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'cleaned_tables' => ['tournaments'],
            ]);
    }

    public function test_cleans_multiple_tables_with_correct_order(): void
    {
        $response = $this->postJson('/api/dev/clean-data', [
            'tournaments'       => true,
            'matches'           => true,
            'tournaments_teams' => true,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'cleaned_tables' => [
                    'tournament_matches',
                    'tournament_teams',
                    'tournaments',
                ],
            ]);
    }

    public function test_cleans_via_query_parameters_and_get_method(): void
    {
        $response = $this->getJson('/api/dev/clean-data?matches=1&tournaments_teams=1');

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'cleaned_tables' => [
                    'tournament_matches',
                    'tournament_teams',
                ],
            ]);
    }

    public function test_cleans_via_array_parameter(): void
    {
        $response = $this->postJson('/api/dev/clean-data', [
            'tables' => ['matches', 'tournaments'],
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'cleaned_tables' => [
                    'tournament_matches',
                    'tournaments',
                ],
            ]);
    }

    public function test_blocks_access_in_production_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $response = $this->postJson('/api/dev/clean-data', [
            'matches' => true,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'status'  => false,
                'message' => 'Este endpoint de desarrollo/pruebas no está disponible en producción.',
            ]);
    }
}
