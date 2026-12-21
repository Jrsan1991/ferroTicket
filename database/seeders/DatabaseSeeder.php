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
     * Puebla la base de datos de la aplicación.
     */
    public function run(): void
    {
        $this->call(RolSeeder::class);

        $rolAdministrador = Rol::where('nombre', 'Administrador')->firstOrFail();

        Usuario::factory()->create([
            'id_rol' => $rolAdministrador->id_rol,
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => 'test@example.com',
        ]);
    }
}
