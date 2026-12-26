<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DataCleanupController extends Controller
{
    /**
     * Mapeo de parámetros/alias permitidos hacia sus nombres reales de tabla en la BD.
     * El orden del array define el orden seguro de eliminación para respetar dependencias/FKs.
     */
    private const TABLE_MAPPING = [
        // Partidos
        'matches'             => 'tournament_matches',
        'tournaments_matches' => 'tournament_matches',
        'tournament_matches'  => 'tournament_matches',

        // Equipos en torneos
        'tournaments_teams'   => 'tournament_teams',
        'tournament_teams'    => 'tournament_teams',
        'teams_tournaments'   => 'tournament_teams',

        // Torneos
        'tournaments'         => 'tournaments',
        'tournament'          => 'tournaments',
    ];

    /**
     * Limpia dinámicamente las tablas solicitadas para facilitar pruebas.
     * Endpoint provisional para entornos locales y de pruebas.
     */
    public function clean(Request $request): JsonResponse
    {
        if (app()->environment('production')) {
            return response()->json([
                'status'  => false,
                'message' => 'Este endpoint de desarrollo/pruebas no está disponible en producción.',
            ], 403);
        }

        $tablesToClean = $this->resolveTablesToClean($request);

        if (empty($tablesToClean)) {
            return response()->json([
                'status'            => false,
                'message'           => 'No se especificaron tablas válidas para limpiar.',
                'available_params'  => [
                    'matches'           => 'Limpia la tabla tournament_matches',
                    'tournaments_teams' => 'Limpia la tabla tournament_teams',
                    'tournaments'       => 'Limpia la tabla tournaments',
                ],
                'examples'          => [
                    'query_params' => '/api/dev/clean-data?matches=1&tournaments_teams=1',
                    'json_body'    => [
                        'matches'           => true,
                        'tournaments_teams' => true,
                        'tournaments'       => true,
                    ],
                    'array_format' => [
                        'tables' => ['matches', 'tournaments_teams'],
                    ],
                ],
            ], 422);
        }

        try {
            Schema::disableForeignKeyConstraints();

            foreach ($tablesToClean as $table) {
                DB::table($table)->truncate();
            }
        } catch (Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Error al limpiar los registros: ' . $e->getMessage(),
            ], 500);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return response()->json([
            'status'         => true,
            'message'        => 'Registros limpiados exitosamente.',
            'cleaned_tables' => $tablesToClean,
        ], 200);
    }

    /**
     * Resuelve y ordena las tablas a limpiar a partir de la petición.
     *
     * @return string[]
     */
    private function resolveTablesToClean(Request $request): array
    {
        $selectedKeys = [];

        // Opción para limpiar todas las tablas configuradas
        if ($request->boolean('all')) {
            return array_values(array_unique(self::TABLE_MAPPING));
        }

        // 1. Soporte para array o lista separada por comas (tables o clean)
        $listInput = $request->input('tables') ?? $request->input('clean');
        if (is_string($listInput)) {
            $listInput = array_map('trim', explode(',', $listInput));
        }
        if (is_array($listInput)) {
            foreach ($listInput as $item) {
                if (is_string($item)) {
                    $selectedKeys[] = strtolower(trim($item));
                }
            }
        }

        // 2. Soporte para parámetros directos booleanos / flags
        foreach (self::TABLE_MAPPING as $key => $tableName) {
            if ($request->has($key)) {
                $val = $request->input($key);
                // Acepta true, 'true', 1, '1', '' (parámetro sin valor como ?matches) o null
                if ($val === true || $val === 'true' || $val === 1 || $val === '1' || $val === '' || $val === null) {
                    $selectedKeys[] = $key;
                }
            }
        }

        // 3. Mapear a nombres de tabla reales manteniendo el orden seguro definido en TABLE_MAPPING
        $resolvedTables = [];
        $uniqueKeys = array_unique($selectedKeys);

        foreach (self::TABLE_MAPPING as $key => $tableName) {
            if (in_array($key, $uniqueKeys, true)) {
                $resolvedTables[$tableName] = $tableName;
            }
        }

        return array_values($resolvedTables);
    }
}
