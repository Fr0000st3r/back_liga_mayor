<?php

namespace App\Services\League;

use App\Models\League;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LeagueService
{
    /**
     * Obtiene la liga del usuario autenticado.
     *
     * @param  User $user
     * @return League|null
     */
    public function getMyLeague(User $user): ?League
    {
        return League::with(['owner.person', 'categories', 'venues'])
            ->where('owner_id', $user->id)
            ->first();
    }

    /**
     * Obtiene el listado de ligas según el rol/tipo de usuario y sus permisos.
     *
     * @param  User $user
     * @return Collection<int, League>
     * @throws AuthorizationException
     */
    public function getLeaguesForUser(User $user): Collection
    {
        if (in_array($user->user_type_id, [1, 2], true)) {
            return League::with(['owner.person'])->get();
        }

        if ($user->user_type_id === 3) {
            return League::with(['owner.person'])
                ->where('owner_id', $user->id)
                ->get();
        }

        throw new AuthorizationException('No tienes permisos para consultar ligas.');
    }

    /**
     * Crea un nuevo registro de liga asegurando que el usuario solo tenga una liga.
     *
     * @param  array{ name: string, description?: string|null, logo?: string|null } $data
     * @param  int $ownerId
     * @return League
     * @throws InvalidArgumentException
     */
    public function createLeague(array $data, int $ownerId): League
    {
        $existingLeague = League::where('owner_id', $ownerId)->first();
        if ($existingLeague) {
            throw new InvalidArgumentException('Ya cuentas con una liga registrada (' . $existingLeague->name . '). Tu cuenta solo puede administrar una liga.');
        }

        $slug = $this->generateUniqueSlug($data['name']);

        return League::create([
            'name'        => $data['name'],
            'slug'        => $slug,
            'owner_id'    => $ownerId,
            'description' => $data['description'] ?? null,
            'logo'        => $data['logo'] ?? null,
            'is_active'   => true,
        ]);
    }

    /**
     * Actualiza los datos de la liga del usuario autenticado.
     *
     * @param  array{ name?: string, description?: string|null, logo?: string|null } $data
     * @param  User $user
     * @return League
     * @throws InvalidArgumentException
     */
    public function updateMyLeague(array $data, User $user): League
    {
        $league = League::where('owner_id', $user->id)->first();
        if (! $league) {
            throw new InvalidArgumentException('No tienes una liga asociada a tu cuenta.');
        }

        $updateData = [];
        if (isset($data['name']) && $data['name'] !== $league->name) {
            $updateData['name'] = $data['name'];
            $updateData['slug'] = $this->generateUniqueSlug($data['name']);
        }
        if (array_key_exists('description', $data)) {
            $updateData['description'] = $data['description'];
        }
        if (array_key_exists('logo', $data)) {
            $updateData['logo'] = $data['logo'];
        }

        if (! empty($updateData)) {
            $league->update($updateData);
        }

        return $league->fresh(['owner.person', 'categories', 'venues']);
    }

    /**
     * Genera un slug único para la liga basado en el nombre proporcionado.
     *
     * @param  string $name
     * @return string
     */
    public function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $originalSlug = $slug;
        $count = 1;

        while (League::where('slug', $slug)->exists()) {
            $slug = "{$originalSlug}-{$count}";
            $count++;
        }

        return $slug;
    }
}
