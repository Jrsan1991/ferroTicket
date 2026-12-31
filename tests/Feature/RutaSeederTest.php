<?php

use App\Models\RutaFerroviaria;
use Database\Seeders\RutaSeeder;

it('registers the Ibarra - Salinas route with its stops and can run again', function () {
    $this->seed(RutaSeeder::class);
    $this->seed(RutaSeeder::class);

    $ruta = RutaFerroviaria::sole();

    expect($ruta)
        ->codigo_ruta->toBe('IBR-SAL')
        ->distancia_km->toBe(30.1)
        ->and($ruta->paradas->pluck('nombre')->all())->toBe(['Ibarra', 'Salinas']);
});

it('keeps an Ibarra - Salinas route already registered and gives it stops', function () {
    $propia = RutaFerroviaria::factory()->create([
        'codigo_ruta' => '01',
        'estacion_origen' => 'Ibarra',
        'estacion_destino' => 'Salinas',
        'distancia_km' => 80,
    ]);

    $this->seed(RutaSeeder::class);

    expect(RutaFerroviaria::sole())
        ->id_ruta->toBe($propia->id_ruta)
        ->distancia_km->toBe(80.0)
        ->and($propia->paradas()->count())->toBe(2);
});
