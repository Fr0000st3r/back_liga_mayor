<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $directorA;
    private User $directorB;
    private League $leagueA;
    private League $leagueB;
    private Team $teamA;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('throttle');

        DB::table('user_types')->insertOrIgnore([
            ['id' => 1, 'name' => 'Superadmin', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Admin', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'Organizador', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->directorA = User::create([
            'user_type_id' => 3,
            'name'         => 'director_a',
            'email'        => 'director-a@example.com',
            'password'     => 'StrongPass123!',
            'is_active'    => true,
        ]);

        $this->directorB = User::create([
            'user_type_id' => 3,
            'name'         => 'director_b',
            'email'        => 'director-b@example.com',
            'password'     => 'StrongPass123!',
            'is_active'    => true,
        ]);

        $this->leagueA = League::create([
            'owner_id'  => $this->directorA->id,
            'name'      => 'Liga Copia A',
            'slug'      => 'liga-copia-a',
            'is_active' => true,
        ]);

        $this->leagueB = League::create([
            'owner_id'  => $this->directorB->id,
            'name'      => 'Liga Copia B',
            'slug'      => 'liga-copia-b',
            'is_active' => true,
        ]);

        $this->teamA = Team::create([
            'league_id' => $this->leagueA->id,
            'name'      => 'Equipo Copia A',
            'logo_url'  => 'https://cdn.example.com/team-a.webp',
            'is_active' => true,
        ]);
    }

    public function test_cleanup_routes_are_disabled(): void
    {
        foreach (['/api/dev/clean-data', '/api/testing/clean-data'] as $route) {
            $this->getJson($route)->assertStatus(404);
            $this->postJson($route, ['all' => true])->assertStatus(404);
            $this->deleteJson($route)->assertStatus(404);
        }
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email'    => 'director-a@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', [
            'email'    => 'director-a@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_register_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/register', [
                'email' => "invalid-{$i}",
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/register', [
            'email' => 'invalid-6',
        ])->assertStatus(429);
    }

    public function test_logout_revokes_current_sanctum_token(): void
    {
        $loginResponse = $this->postJson('/api/auth/login', [
            'email'    => 'director-a@example.com',
            'password' => 'StrongPass123!',
        ])->assertStatus(200);

        $token = $loginResponse->json('data.token');
        $this->assertNotEmpty($token);

        $this->assertSame(1, $this->directorA->tokens()->count());

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertStatus(200);

        $this->assertSame(0, $this->directorA->fresh()->tokens()->count());
    }

    public function test_team_logo_image_blocks_cross_league_idor(): void
    {
        Sanctum::actingAs($this->directorB);
        $this->getJson("/api/teams/{$this->teamA->id}/logo-image")
            ->assertStatus(403);

        Sanctum::actingAs($this->directorA);
        $this->get("/api/teams/{$this->teamA->id}/logo-image")
            ->assertRedirect('https://cdn.example.com/team-a.webp');
    }

    public function test_activity_events_rejects_spoofed_league_id(): void
    {
        Sanctum::actingAs($this->directorB);

        $this->postJson('/api/activity/events', [
            'event_name' => 'page_viewed',
            'section'    => 'resumen',
            'league_id'  => $this->leagueA->id,
        ])->assertStatus(403);

        $this->postJson('/api/activity/events', [
            'event_name' => 'page_viewed',
            'section'    => 'resumen',
        ])->assertStatus(201);

        $this->assertDatabaseHas('activity_events', [
            'user_id'   => $this->directorB->id,
            'league_id' => $this->leagueB->id,
        ]);
    }

    public function test_admin_activity_authorizes_by_email_only(): void
    {
        config()->set('activity.admin_emails', ['admin-real@example.com']);
        config()->set('activity.admin_usernames', ['director_b']);

        $admin = User::create([
            'user_type_id' => 3,
            'name'         => 'owner',
            'email'        => 'admin-real@example.com',
            'password'     => 'StrongPass123!',
            'is_active'    => true,
        ]);

        // Matching username alone must NOT grant admin access
        Sanctum::actingAs($this->directorB);
        $this->getJson('/api/admin/activity')->assertStatus(403);

        // Exact email MUST grant admin access
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/activity')->assertStatus(200);
    }

    public function test_cors_blocks_unlisted_origins(): void
    {
        $response = $this->withHeaders([
            'Origin'                        => 'https://evil.example',
            'Access-Control-Request-Method' => 'POST',
        ])->options('/api/auth/login');

        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }
}
