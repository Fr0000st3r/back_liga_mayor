<?php

namespace App\Http\Controllers\Activity;

use App\Http\Controllers\Controller;
use App\Models\ActivityEvent;
use App\Models\User;
use App\Services\Activity\ActivityTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    private const ALLOWED_CLIENT_EVENTS = [
        'session_started',
        'page_viewed',
        'onboarding_started',
        'onboarding_step_viewed',
        'onboarding_completed',
        'onboarding_reopened',
        'score_modal_opened',
        'score_modal_abandoned',
        'coming_soon_clicked',
        'credential_generated',
        'logout',
        'api_error',
    ];

    public function __construct(
        private readonly ActivityTracker $tracker,
    ) {}

    /**
     * Registra un evento enviado desde el frontend (solo lista blanca).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_name' => ['required', 'string', 'max:80'],
            'section'    => ['nullable', 'string', 'max:60'],
            'session_id' => ['nullable', 'string', 'max:100'],
            'league_id'  => ['nullable', 'integer'],
            'metadata'   => ['nullable', 'array'],
        ]);

        if (! in_array($validated['event_name'], self::ALLOWED_CLIENT_EVENTS, true)) {
            return response()->json([
                'status'  => false,
                'message' => 'Evento no permitido.',
            ], 422);
        }

        $user = $request->user();
        $userLeagueId = $user?->league?->id;

        if (
            isset($validated['league_id'])
            && $user?->user_type_id === 3
            && (int) $validated['league_id'] !== (int) $userLeagueId
        ) {
            return response()->json([
                'status'  => false,
                'message' => 'No autorizado para registrar actividad en esta liga.',
            ], 403);
        }

        $resolvedLeagueId = ($user?->user_type_id === 3)
            ? $userLeagueId
            : ($validated['league_id'] ?? $userLeagueId);

        $this->tracker->track(
            eventName: $validated['event_name'],
            user: $user,
            leagueId: $resolvedLeagueId,
            section: $validated['section'] ?? null,
            metadata: $validated['metadata'] ?? [],
            request: $request,
            sessionId: $validated['session_id'] ?? null,
        );

        return response()->json([
            'status' => true,
        ], 201);
    }

    /**
     * Vista privada /admin/actividad: resumen por usuario/liga + línea de tiempo.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->tracker->isAdmin($user)) {
            return response()->json([
                'status'  => false,
                'message' => 'No autorizado.',
            ], 403);
        }

        $filterUserId = $request->integer('user_id') ?: null;
        $filterLeagueId = $request->integer('league_id') ?: null;
        $filterEvent = $request->string('event_name')->trim()->toString() ?: null;
        $limit = min(max($request->integer('limit', 120), 1), 300);

        $timelineQuery = ActivityEvent::with(['user:id,name,email', 'league:id,name,slug'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($filterUserId) {
            $timelineQuery->where('user_id', $filterUserId);
        }
        if ($filterLeagueId) {
            $timelineQuery->where('league_id', $filterLeagueId);
        }
        if ($filterEvent) {
            $timelineQuery->where('event_name', $filterEvent);
        }

        $timeline = $timelineQuery->limit($limit)->get()->map(fn (ActivityEvent $e) => [
            'id'         => $e->id,
            'user_id'    => $e->user_id,
            'user_name'  => $e->user?->name,
            'user_email' => $e->user?->email,
            'league_id'  => $e->league_id,
            'league_name' => $e->league?->name,
            'session_id' => $e->session_id,
            'event_name' => $e->event_name,
            'section'    => $e->section,
            'metadata'   => $e->metadata,
            'device'     => $e->device,
            'created_at' => $e->created_at?->toIso8601String(),
        ]);

        $users = User::with('league:id,owner_id,name,slug')
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (User $u) {
                $eventsCount = ActivityEvent::where('user_id', $u->id)->count();
                $errorsCount = ActivityEvent::where('user_id', $u->id)
                    ->whereIn('event_name', ['api_error', 'login_failed'])
                    ->count();

                $lastEvent = ActivityEvent::where('user_id', $u->id)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();

                $lastOnboardingStep = ActivityEvent::where('user_id', $u->id)
                    ->where('event_name', 'onboarding_step_viewed')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();

                $onboardingsCompleted = DB::table('user_onboardings')
                    ->where('user_id', $u->id)
                    ->where('status', 'completed')
                    ->pluck('tour_key');

                return [
                    'id'                    => $u->id,
                    'name'                  => $u->name,
                    'email'                 => $u->email,
                    'league_id'             => $u->league?->id,
                    'league_name'           => $u->league?->name,
                    'first_login_at'        => $u->first_login_at?->toIso8601String(),
                    'last_seen_at'          => $u->last_seen_at?->toIso8601String(),
                    'last_section'          => $lastEvent?->section,
                    'last_event_name'       => $lastEvent?->event_name,
                    'events_count'          => $eventsCount,
                    'errors_count'          => $errorsCount,
                    'onboardings_completed' => $onboardingsCompleted,
                    'last_onboarding_step'  => $lastOnboardingStep ? [
                        'section'  => $lastOnboardingStep->section,
                        'metadata' => $lastOnboardingStep->metadata,
                        'at'       => $lastOnboardingStep->created_at?->toIso8601String(),
                    ] : null,
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => [
                'users'    => $users,
                'timeline' => $timeline,
            ],
        ]);
    }
}
