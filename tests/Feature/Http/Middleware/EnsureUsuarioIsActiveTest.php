<?php

use App\Models\Usuario;

it('signs out a deactivated account and sends it to the sign in page', function () {
    $usuario = Usuario::factory()->inactivo()->create();

    $this->actingAs($usuario)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Tu cuenta fue desactivada. Comunícate con un administrador.']);

    $this->assertGuest();
});

it('returns 403 when a deactivated account calls a protected endpoint', function () {
    $usuario = Usuario::factory()->administrador()->inactivo()->create();

    $this->actingAs($usuario)
        ->getJson(route('usuarios.index'))
        ->assertForbidden()
        ->assertJson(['mensaje' => 'La cuenta está desactivada']);

    $this->assertGuest();
});

it('does not run the action requested by a deactivated account', function () {
    $administrador = Usuario::factory()->administrador()->inactivo()->create();
    $objetivo = Usuario::factory()->create(['nombre' => 'Luis']);

    $this->actingAs($administrador)
        ->patch(route('usuarios.update', $objetivo), ['nombre' => 'Carlos'], ['X-Inertia' => 'true'])
        ->assertStatus(303);

    expect($objetivo->fresh()->nombre)->toBe('Luis');
});

it('lets an active account through', function () {
    $this->actingAs(Usuario::factory()->create())
        ->get(route('dashboard'))
        ->assertOk();
});
