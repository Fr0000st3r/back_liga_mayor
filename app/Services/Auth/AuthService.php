<?php

namespace App\Services\Auth;

use App\Models\League;
use App\Models\Person;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthService
{
    /**
     * Registra un nuevo usuario junto con su persona responsable y opcionalmente su liga.
     * Se ejecuta en una transacción para garantizar la integridad de los datos.
     *
     * @param  array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     first_name: string,
     *     last_name: string,
     *     league_name?: string|null,
     *     league_description?: string|null,
     * } $data
     * @return User
     */
    public function register(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'user_type_id' => 3,
                'name'         => $data['name'],
                'email'        => $data['email'],
                'password'     => $data['password'],
                'is_active'    => true,
            ]);

            Person::create([
                'user_id'   => $user->id,
                'name'      => $data['first_name'],
                'last_name' => $data['last_name'],
            ]);

            if (! empty($data['league_name'])) {
                League::create([
                    'owner_id'    => $user->id,
                    'name'        => $data['league_name'],
                    'slug'        => Str::slug($data['league_name']),
                    'description' => $data['league_description'] ?? null,
                    'is_active'   => true,
                ]);
            }

            return $user->load(['person', 'league']);
        });
    }

    /**
     * Autentica un usuario y devuelve un token de acceso personal (Sanctum).
     *
     * @param  array{ email: string, password: string } $credentials
     * @return array{ user: User, token: string }
     * @throws AuthenticationException
     */
    public function login(array $credentials): array
    {
        $identifier = trim($credentials['email']);
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false ? 'email' : 'name';

        if (! Auth::attempt([
            $field     => $identifier,
            'password' => $credentials['password'],
        ])) {
            throw new AuthenticationException('Credenciales incorrectas.');
        }

        /** @var User $user */
        $user = Auth::user();

        // Revoca todos los tokens anteriores para evitar sesiones huérfanas
        $user->tokens()->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'user'  => $user->load(['person', 'league']),
            'token' => $token,
        ];
    }
}
