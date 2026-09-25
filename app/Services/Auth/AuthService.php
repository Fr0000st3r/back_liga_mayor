<?php

namespace App\Services\Auth;

use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuthService
{
    /**
     * Registra un nuevo usuario junto con su persona responsable.
     * Se ejecuta en una transacción para garantizar la integridad de los datos.
     *
     * @param  array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     first_name: string,
     *     last_name: string,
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

            return $user->load('person');
        });
    }
}
