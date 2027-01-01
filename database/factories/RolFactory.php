<?php

namespace Database\Factories;

use App\Models\Rol;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rol>
 */
class RolFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Con prefijo: un cargo inventado como "Auditor" chocaría con un rol del sistema.
            'nombre' => 'Perfil '.fake()->unique()->jobTitle(),
            'tipo_rol' => 'Turista',
            'descripcion' => fake()->sentence(),
            'permisos' => [],
        ];
    }

    /**
     * Indica que el rol es de administrador.
     */
    public function administrador(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_rol' => 'Administrador',
        ]);
    }

    /**
     * Indica que el rol otorga los permisos indicados.
     *
     * @param  array<int, string>  $permisos
     */
    public function conPermisos(array $permisos): static
    {
        return $this->state(fn (array $attributes) => [
            'permisos' => $permisos,
        ]);
    }
}
