<?php

namespace App\Http\Controllers\Category;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Services\Category\CategoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService,
    ) {}

    /**
     * Obtiene el listado de categorías de la liga del usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $categories = $this->categoryService->getCategories(
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Categorías obtenidas exitosamente.',
            'data'    => $categories,
        ], 200);
    }

    /**
     * Obtiene el listado de categorías de una liga específica (retrocompatibilidad).
     */
    public function indexByLeague(int $leagueId, Request $request): JsonResponse
    {
        try {
            $categories = $this->categoryService->getCategoriesByLeague(
                $leagueId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Categorías obtenidas exitosamente.',
            'data'    => $categories,
        ], 200);
    }

    /**
     * Almacena una nueva categoría en la liga del usuario autenticado.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        try {
            $category = $this->categoryService->createCategory(
                $request->validated(),
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Categoría creada exitosamente.',
            'data'    => $category,
        ], 201);
    }

    /**
     * Almacena una nueva categoría en una liga específica (retrocompatibilidad).
     */
    public function storeByLeague(int $leagueId, StoreCategoryRequest $request): JsonResponse
    {
        try {
            $category = $this->categoryService->createCategory(
                $request->validated(),
                $request->user(),
                $leagueId,
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Categoría creada exitosamente.',
            'data'    => $category,
        ], 201);
    }

    /**
     * Obtiene los detalles de una categoría específica.
     */
    public function show(int $categoryId, Request $request): JsonResponse
    {
        try {
            $category = $this->categoryService->getCategoryById(
                $categoryId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Categoría obtenida exitosamente.',
            'data'    => $category,
        ], 200);
    }
}
