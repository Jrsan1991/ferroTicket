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
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->jobTitle(),
            'tipo_rol' => 'Turista',
            'descripcion' => fake()->sentence(),
            'permisos' => [],
        ];
    }

    /**
     * Indicate that the role is an administrator.
     */
    public function administrador(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_rol' => 'Administrador',
        ]);
    }

    /**
     * Indicate that the role grants the given permissions.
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
