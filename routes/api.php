<?php

use App\Http\Controllers\Activity\ActivityController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\OnboardingController;
use App\Http\Controllers\Category\CategoryController;
use App\Http\Controllers\Dev\DataCleanupController;
use App\Http\Controllers\League\LeagueController;
use App\Http\Controllers\Player\PlayerController;
use App\Http\Controllers\Team\TeamController;
use App\Http\Controllers\Tournament\MatchController;
use App\Http\Controllers\Tournament\PlayoffController;
use App\Http\Controllers\Tournament\StandingsController;
use App\Http\Controllers\Tournament\TournamentController;
use App\Http\Controllers\Venue\VenueController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    // Onboarding por sección
    Route::get('/me/onboardings', [OnboardingController::class, 'index']);
    Route::put('/me/onboardings/{tourKey}', [OnboardingController::class, 'upsert']);

    // Seguimiento de actividad (soporte y aprendizaje del piloto)
    Route::post('/activity/events', [ActivityController::class, 'store']);
    Route::get('/admin/activity', [ActivityController::class, 'index']);

    // League (1 Cuenta = 1 Liga)
    Route::get('/league', [LeagueController::class, 'showMyLeague']);
    Route::put('/league', [LeagueController::class, 'updateMyLeague']);
    Route::get('/leagues', [LeagueController::class, 'index']);
    Route::post('/leagues', [LeagueController::class, 'store']);

    // Categories (Categorías)
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::get('/categories/{categoryId}', [CategoryController::class, 'show']);
    Route::get('/leagues/{leagueId}/categories', [CategoryController::class, 'indexByLeague']);
    Route::post('/leagues/{leagueId}/categories', [CategoryController::class, 'storeByLeague']);

    // Venues (Sedes)
    Route::get('/venues', [VenueController::class, 'index']);
    Route::post('/venues', [VenueController::class, 'store']);
    Route::post('/leagues/{leagueId}/venues', [VenueController::class, 'storeByLeague']);

    // Teams (Equipos)
    Route::get('/teams', [TeamController::class, 'index']);
    Route::post('/teams', [TeamController::class, 'store']);
    Route::post('/teams/{teamId}/regenerate-logo', [TeamController::class, 'regenerateLogo']);
    Route::get('/teams/{teamId}/logo-image', [TeamController::class, 'logoImage']);
    Route::get('/leagues/{leagueId}/teams', [TeamController::class, 'getByLeague']);

    // Players (Jugadores)
    Route::get('/teams/{teamId}/players', [PlayerController::class, 'getByTeam']);
    Route::post('/players', [PlayerController::class, 'store']);
    Route::post('/players/{id}', [PlayerController::class, 'update']);

    // Tournaments (Torneos)
    Route::get('/tournaments', [TournamentController::class, 'index']);
    Route::post('/tournaments', [TournamentController::class, 'store']);
    Route::get('/tournaments/{tournamentId}', [TournamentController::class, 'show']);
    Route::match(['put', 'patch'], '/tournaments/{tournamentId}', [TournamentController::class, 'update']);
    Route::get('/tournament-types', [TournamentController::class, 'getTypes']);
    Route::get('/leagues/{leagueId}/tournaments', [TournamentController::class, 'getByLeague']);
    Route::get('/tournaments/{tournamentId}/teams', [TournamentController::class, 'getTeams']);
    Route::post('/tournaments/{tournamentId}/teams', [TournamentController::class, 'addTeams']);
    Route::post('/tournaments/{tournamentId}/generate-fixture', [TournamentController::class, 'generateFixture']);
    Route::post('/tournaments/{tournamentId}/draw-round', [TournamentController::class, 'drawRound']);
    Route::get('/tournaments/{tournamentId}/rounds-summary', [TournamentController::class, 'getRoundsSummary']);
    Route::get('/tournaments/{tournamentId}/rounds/{teamId}', [TournamentController::class, 'getTeamRoundsStatus']);
    Route::get('/tournaments/{tournamentId}/matches', [TournamentController::class, 'getMatches']);
    Route::post('/tournaments/{tournamentId}/friendly-matches', [MatchController::class, 'storeFriendly']);
    Route::get('/tournaments/{tournamentId}/standings', [StandingsController::class, 'index']);
    Route::post('/tournaments/{tournamentId}/generate-playoffs', [PlayoffController::class, 'generate']);
    Route::post('/tournaments/{tournamentId}/advance-playoffs', [PlayoffController::class, 'advance']);

    // Matches (Partidos)
    Route::post('/matches/{matchId}/score', [MatchController::class, 'recordScore']);
});

// Endpoint provisional de limpieza de datos para pruebas
Route::match(['get', 'post', 'delete'], '/dev/clean-data', [DataCleanupController::class, 'clean']);
Route::match(['get', 'post', 'delete'], '/testing/clean-data', [DataCleanupController::class, 'clean']);


