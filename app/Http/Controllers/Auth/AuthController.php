<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\Activity\ActivityTracker;
use App\Services\Auth\AuthService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly ActivityTracker $activityTracker,
    ) {}

    /**
     * Registra un nuevo usuario en el sistema.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());

        return response()->json([
            'status'  => true,
            'message' => 'Usuario registrado exitosamente.',
            'data'    => [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'first_name' => $user->person?->name,
                'last_name'  => $user->person?->last_name,
                'league'     => $user->league ? [
                    'id'          => $user->league->id,
                    'name'        => $user->league->name,
                    'slug'        => $user->league->slug,
                    'description' => $user->league->description,
                ] : null,
                'is_active'  => $user->is_active,
                'created_at' => $user->created_at,
            ],
        ], 201);
    }

    /**
     * Autentica al usuario y devuelve un token de acceso.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->login($request->validated());
        } catch (AuthenticationException $e) {
            $identifier = $request->input('email') ?? $request->input('username') ?? $request->input('name');
            $this->activityTracker->track(
                eventName: 'login_failed',
                section: 'login',
                metadata: [
                    'identifier' => is_string($identifier) ? mb_substr($identifier, 0, 80) : null,
                ],
                request: $request,
            );

            return response()->json([
                'status'  => false,
                'message' => 'Credenciales incorrectas.',
            ], 401);
        }

        $user = $result['user'];

        if (! $user->first_login_at) {
            $user->forceFill(['first_login_at' => now()])->saveQuietly();
            $this->activityTracker->track(
                eventName: 'first_login',
                user: $user,
                section: 'login',
                metadata: ['role' => 'director'],
                request: $request,
            );
        }

        $this->activityTracker->track(
            eventName: 'login_success',
            user: $user,
            section: 'login',
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Inicio de sesión exitoso.',
            'data'    => [
                'token'      => $result['token'],
                'token_type' => 'Bearer',
                'user'       => [
                    'id'         => $user->id,
                    'name'       => $user->name,
                    'email'      => $user->email,
                    'first_name' => $user->person?->name,
                    'last_name'  => $user->person?->last_name,
                    'league'     => $user->league ? [
                        'id'          => $user->league->id,
                        'name'        => $user->league->name,
                        'slug'        => $user->league->slug,
                        'description' => $user->league->description,
                    ] : null,
                    'is_active'  => $user->is_active,
                ],
            ],
        ], 200);
    }

    /**
     * Cierra la sesión actual revocando el token de acceso en uso.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            $request->user()?->tokens()->delete();
        }

        return response()->json([
            'status'  => true,
            'message' => 'Sesión cerrada exitosamente.',
        ], 200);
    }
}

