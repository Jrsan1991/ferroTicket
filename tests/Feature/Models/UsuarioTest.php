<?php

use App\Models\Usuario;

it('records the signed in user as the author of a change', function () {
    $autor = Usuario::factory()->create();
    $usuario = Usuario::factory()->create();

    $this->actingAs($autor);
    $usuario->update(['ciudad' => 'Ibarra']);

    expect($usuario->fresh())
        ->updated_by->toBe($autor->id_usuario)
        ->editor->is($autor)->toBeTrue();
});

it('keeps the previous author when nothing changes', function () {
    $autor = Usuario::factory()->create();
    $usuario = Usuario::factory()->create();

    $this->actingAs($autor);
    $usuario->save();

    expect($usuario->fresh()->updated_by)->toBeNull();
});

it('does not count the remember token refreshed on logout as a change', function () {
    $usuario = Usuario::factory()->create();

    $this->actingAs($usuario)->post(route('logout'));

    expect($usuario->fresh()->updated_by)->toBeNull();
});
