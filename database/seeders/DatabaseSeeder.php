<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $rolAdministrador = Rol::factory()->administrador()->create([
            'nombre' => 'Administrador',
        ]);

        Usuario::factory()->create([
            'id_rol' => $rolAdministrador->id_rol,
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => 'test@example.com',
        ]);
    }
}
