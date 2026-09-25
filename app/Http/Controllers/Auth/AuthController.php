<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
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
                'first_name' => $user->person->name,
                'last_name'  => $user->person->last_name,
                'is_active'  => $user->is_active,
                'created_at' => $user->created_at,
            ],
        ], 201);
    }
}
