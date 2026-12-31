<?php

namespace Database\Factories;

use App\Models\TokenMfa;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<TokenMfa>
 */
class TokenMfaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo: un código vigente "123456".
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_usuario' => Usuario::factory(),
            'codigo' => Hash::make('123456'),
            'expira_en' => now()->addMinutes(10),
            'usado_en' => null,
            'intentos' => 0,
        ];
    }
}
