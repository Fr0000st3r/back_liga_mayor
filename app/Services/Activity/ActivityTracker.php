<?php

namespace App\Services\Activity;

use App\Models\ActivityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ActivityTracker
{
    /**
     * Claves prohibidas en metadata por privacidad.
     */
    private const FORBIDDEN_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
        'access_token',
        'authorization',
        'secret',
        'key',
        'keys',
        'birth_date',
        'birthdate',
        'fecha_nacimiento',
        'curp',
        'ine',
    ];

    /**
     * Registra un evento de actividad sin interrumpir el flujo principal si falla.
     */
    public function track(
        string $eventName,
        ?User $user = null,
        ?int $leagueId = null,
        ?string $section = null,
        array $metadata = [],
        ?Request $request = null,
        ?string $sessionId = null,
    ): ?ActivityEvent {
        try {
            $resolvedLeagueId = $leagueId ?? $user?->league?->id;
            $resolvedSessionId = $sessionId ?? $request?->header('X-Session-Id');
            $device = $this->summarizeDevice($request?->userAgent());
            $safeMetadata = $this->sanitizeMetadata($metadata);

            $event = ActivityEvent::create([
                'user_id'    => $user?->id,
                'league_id'  => $resolvedLeagueId,
                'session_id' => $resolvedSessionId ? mb_substr($resolvedSessionId, 0, 100) : null,
                'event_name' => mb_substr($eventName, 0, 80),
                'section'    => $section ? mb_substr($section, 0, 60) : null,
                'metadata'   => $safeMetadata ?: null,
                'device'     => $device,
                'created_at' => now(),
            ]);

            if ($user) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
            }

            $this->maybeTriggerAlert($event, $user);

            return $event;
        } catch (Throwable $e) {
            Log::warning('ActivityTracker failed', [
                'event_name' => $eventName,
                'error'      => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Verifica si un usuario tiene acceso a /admin/actividad.
     */
    public function isAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $emails = config('activity.admin_emails', []);
        $usernames = config('activity.admin_usernames', []);

        if (in_array(strtolower((string) $user->email), $emails, true)) {
            return true;
        }

        if (in_array(strtolower((string) $user->name), $usernames, true)) {
            return true;
        }

        return false;
    }

    /**
     * Limpia metadata para nunca almacenar datos sensibles.
     */
    public function sanitizeMetadata(array $metadata): array
    {
        $clean = [];

        foreach ($metadata as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::FORBIDDEN_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizeMetadata($value);
            } elseif (is_string($value)) {
                $clean[$key] = mb_substr($value, 0, 200);
            } elseif (is_int($value) || is_float($value) || is_bool($value) || is_null($value)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Resume el User-Agent sin guardar la cadena cruda completa.
     */
    public function summarizeDevice(?string $userAgent): ?string
    {
        if (! $userAgent) {
            return null;
        }

        $type = preg_match('/Mobile|Android|iPhone|iPad/i', $userAgent) ? 'Mobile' : 'Desktop';

        $browser = match (true) {
            str_contains($userAgent, 'Edg/')     => 'Edge',
            str_contains($userAgent, 'Chrome/')  => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/')  => 'Safari',
            default                              => 'Browser',
        };

        $os = match (true) {
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android')                                    => 'Android',
            str_contains($userAgent, 'Windows')                                    => 'Windows',
            str_contains($userAgent, 'Mac OS')                                     => 'macOS',
            str_contains($userAgent, 'Linux')                                      => 'Linux',
            default                                                                => 'OS',
        };

        return "{$type} · {$browser} · {$os}";
    }

    /**
     * Hook configurable de alertas para primer login, primer marcador y errores.
     */
    private function maybeTriggerAlert(ActivityEvent $event, ?User $user): void
    {
        if (! config('activity.alerts_enabled', true)) {
            return;
        }

        $shouldAlert = match ($event->event_name) {
            'first_login', 'api_error' => true,
            'score_saved'              => $user
                ? ActivityEvent::where('user_id', $user->id)->where('event_name', 'score_saved')->count() === 1
                : false,
            default                    => false,
        };

        if (! $shouldAlert) {
            return;
        }

        $payload = [
            'alert_type' => $event->event_name,
            'user_id'    => $event->user_id,
            'user_name'  => $user?->name,
            'league_id'  => $event->league_id,
            'section'    => $event->section,
            'device'     => $event->device,
            'metadata'   => $event->metadata,
            'at'         => $event->created_at?->toIso8601String(),
        ];

        Log::info('[ActivityAlert]', $payload);

        $webhookUrl = config('activity.alert_webhook_url');
        if ($webhookUrl) {
            try {
                Http::timeout(3)->post($webhookUrl, $payload);
            } catch (Throwable $e) {
                Log::warning('ActivityAlert webhook failed', ['error' => $e->getMessage()]);
            }
        }
    }
}
