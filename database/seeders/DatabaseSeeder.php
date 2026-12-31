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
        $this->call([RolSeeder::class, RutaSeeder::class, ReglaDescuentoSeeder::class]);

        $rolAdministrador = Rol::where('nombre', 'Administrador')->firstOrFail();

        // Sin consentimiento previo: quien use la cuenta debe aceptar la política de datos por sí mismo.
        Usuario::factory()->sinConsentimiento()->create([
            'id_rol' => $rolAdministrador->id_rol,
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => 'test@example.com',
        ]);
    }
}
