<?php

namespace App\Services\Category;

use App\Models\Category;
use App\Models\League;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class CategoryService
{
    /**
     * Crea una nueva categoría para la liga del usuario o la liga especificada.
     *
     * @param  array{
     *     name: string,
     *     gender?: string|null,
     *     min_age?: int|null,
     *     max_age?: int|null,
     *     description?: string|null,
     *     league_id?: int|null,
     * } $data
     * @param  User  $user
     * @param  int|null $leagueId
     * @return Category
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createCategory(array $data, User $user, ?int $leagueId = null): Category
    {
        $targetLeagueId = $leagueId ?? $data['league_id'] ?? $user->league?->id;

        if (! $targetLeagueId) {
            throw new InvalidArgumentException('No se encontró una liga asociada a tu cuenta para crear la categoría.');
        }

        $league = League::findOrFail($targetLeagueId);

        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para crear categorías en esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Category::create([
            'league_id'   => $league->id,
            'name'        => $data['name'],
            'gender'      => $data['gender'] ?? null,
            'min_age'     => $data['min_age'] ?? null,
            'max_age'     => $data['max_age'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active'   => true,
        ]);
    }

    /**
     * Obtiene el listado de categorías de la liga del usuario o de una liga específica.
     *
     * @param  User  $user
     * @param  int|null $leagueId
     * @return Collection<int, Category>
     * @throws AuthorizationException
     */
    public function getCategories(User $user, ?int $leagueId = null): Collection
    {
        $targetLeagueId = $leagueId ?? $user->league?->id;

        if (! $targetLeagueId && in_array($user->user_type_id, [1, 2], true)) {
            return Category::with('league')->get();
        }

        if (! $targetLeagueId) {
            return new Collection();
        }

        $league = League::findOrFail($targetLeagueId);

        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar las categorías de esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Category::where('league_id', $targetLeagueId)->get();
    }

    /**
     * Obtiene el listado de categorías de una liga (retrocompatibilidad).
     */
    public function getCategoriesByLeague(int $leagueId, User $user): Collection
    {
        return $this->getCategories($user, $leagueId);
    }

    /**
     * Obtiene los detalles de una categoría específica previa verificación de permisos.
     *
     * @param  int   $categoryId
     * @param  User  $user
     * @return Category
     * @throws AuthorizationException
     */
    public function getCategoryById(int $categoryId, User $user): Category
    {
        $category = Category::with('league')->findOrFail($categoryId);

        if ($user->user_type_id === 3 && $category->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar esta categoría.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return $category;
    }
}
