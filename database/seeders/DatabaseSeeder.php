<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\League;
use App\Models\Person;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Tipos de usuario del sistema
        $userTypes = [
            ['id' => 1, 'name' => 'Superadmin', 'is_active' => true],
            ['id' => 2, 'name' => 'Admin', 'is_active' => true],
            ['id' => 3, 'name' => 'Organizador', 'is_active' => true],
        ];
        foreach ($userTypes as $type) {
            DB::table('user_types')->updateOrInsert(
                ['id' => $type['id']],
                ['name' => $type['name'], 'is_active' => $type['is_active'], 'created_at' => now(), 'updated_at' => now()]
            );
        }

        // 2. Roles del sistema
        $roles = [
            ['id' => 1, 'name' => 'Superadmin', 'is_active' => true],
            ['id' => 2, 'name' => 'Admin', 'is_active' => true],
            ['id' => 3, 'name' => 'Organizador', 'is_active' => true],
        ];
        foreach ($roles as $role) {
            DB::table('roles')->updateOrInsert(
                ['id' => $role['id']],
                ['name' => $role['name'], 'is_active' => $role['is_active'], 'created_at' => now(), 'updated_at' => now()]
            );
        }

        // 3. Tipos de torneo y fases (Eliminación directa, Todos contra todos, etc.)
        $this->call(TournamentTypeAndStageSeeder::class);

        // 4. Usuario Organizador 1 (con liga, sede, categorías y equipos de prueba)
        $user1 = User::firstOrCreate(
            ['email' => 'contacto@equipo.com'],
            [
                'user_type_id' => 3,
                'name'         => 'equipofuerte',
                'password'     => 'secret123',
                'is_active'    => true,
            ]
        );

        Person::firstOrCreate(
            ['user_id' => $user1->id],
            ['name' => 'Carlos', 'last_name' => 'Urrutia']
        );

        // Liga de prueba para el usuario 1
        $league = League::firstOrCreate(
            ['owner_id' => $user1->id],
            [
                'name'      => 'Liga Mayor Local',
                'slug'      => 'liga-mayor-local',
                'logo_url'  => null,
                'is_active' => true,
            ]
        );

        // Sede de prueba
        Venue::firstOrCreate(
            ['league_id' => $league->id],
            [
                'address'      => 'Estadio Central, Cancha 1',
                'location_url' => 'https://maps.google.com',
                'is_active'    => true,
            ]
        );

        // Categorías de prueba
        Category::firstOrCreate(
            ['league_id' => $league->id, 'name' => 'Libre Varonil'],
            [
                'gender'      => 'M',
                'min_age'     => 18,
                'max_age'     => 45,
                'description' => 'Categoría Libre Varonil de prueba',
                'is_active'   => true,
            ]
        );

        Category::firstOrCreate(
            ['league_id' => $league->id, 'name' => 'Femenil Libre'],
            [
                'gender'      => 'F',
                'min_age'     => 18,
                'max_age'     => 45,
                'description' => 'Categoría Femenil Libre de prueba',
                'is_active'   => true,
            ]
        );

        // Equipos de prueba
        $demoTeams = [
            'Águilas FC',
            'Tigres del Norte',
            'Deportivo Rayos',
            'Atlético San Pancho',
            'Guerreros CF',
            'Halcones Rojos',
        ];

        foreach ($demoTeams as $teamName) {
            Team::firstOrCreate(
                ['league_id' => $league->id, 'name' => $teamName],
                ['is_active' => true]
            );
        }

        // 5. Usuario 2: Cuenta nueva sin ligas ni datos (para probar onboarding)
        $user2 = User::firstOrCreate(
            ['email' => 'nuevo@equipo.com'],
            [
                'user_type_id' => 3,
                'name'         => 'Usuario Nuevo',
                'password'     => 'secret123',
                'is_active'    => true,
            ]
        );

        Person::firstOrCreate(
            ['user_id' => $user2->id],
            ['name' => 'Nuevo', 'last_name' => 'Usuario']
        );
    }
}

