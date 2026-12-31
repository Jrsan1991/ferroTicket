<?php

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = Usuario::factory()->administrador()->create();
});

/**
 * Datos mínimos para registrar un emprendimiento.
 *
 * @return array<string, mixed>
 */
function datosEmprendimiento(array $cambios = []): array
{
    return [
        'id_ruta' => RutaFerroviaria::factory()->create()->id_ruta,
        'nombre_emprendimiento' => 'Dulces de Salinas',
        'categoria' => 'Gastronomía',
        'descripcion' => 'Dulces artesanales.',
        ...$cambios,
    ];
}

/**
 * Archivo de imagen simulado; no necesita la extensión GD.
 */
function fotoFalsa(string $nombre, int $kilobytes = 10): UploadedFile
{
    $tipo = str_replace('jpg', 'jpeg', pathinfo($nombre, PATHINFO_EXTENSION));

    return UploadedFile::fake()->create($nombre, $kilobytes, "image/{$tipo}");
}

describe('public showcase', function () {
    it('shows visitors only the authorized entries, without internal data', function () {
        AtractivoTuristico::factory()->autorizado()->conResponsable()->create([
            'nombre_emprendimiento' => 'Quesería',
            'ubicacion' => 'Salinas',
            'horario' => 'Fines de semana',
        ]);
        AtractivoTuristico::factory()->create(['nombre_emprendimiento' => 'Sin revisar']);
        AtractivoTuristico::factory()->create(['estado' => 'Inactivo']);

        $this->getJson(route('catalogo.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.nombre_emprendimiento', 'Quesería')
            ->assertJsonPath('0.ubicacion', 'Salinas')
            ->assertJsonPath('0.horario', 'Fines de semana')
            ->assertJsonMissingPath('0.id_usuario')
            ->assertJsonMissingPath('0.usuario')
            ->assertJsonMissingPath('0.estado');
    });

    it('renders the public page without signing in', function () {
        AtractivoTuristico::factory()->autorizado()->create();

        $this->get(route('catalogo.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('catalogo/Index')
                ->has('atractivos', 1));
    });

    it('publishes an entry once approved and withdraws it when deactivated', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->getJson(route('catalogo.index'))->assertJsonCount(0);

        $this->actingAs($this->admin)->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Autorizado'])->assertOk();
        $this->getJson(route('catalogo.index'))->assertJsonCount(1);

        $this->actingAs($this->admin)->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Inactivo'])->assertOk();
        $this->getJson(route('catalogo.index'))->assertJsonCount(0);
    });
});

describe('images', function () {
    it('stores the uploaded photos and exposes their public address', function () {
        $this->actingAs($this->admin)
            ->post(route('atractivos.store'), datosEmprendimiento([
                'estado' => 'Autorizado',
                'imagenes' => [fotoFalsa('frente.jpg'), fotoFalsa('local.png')],
            ]))
            ->assertSessionHasNoErrors();

        $atractivo = AtractivoTuristico::sole();
        expect($atractivo->imagenes)->toHaveCount(2)
            ->and($atractivo->imagenes_urls[0])->toBe(asset('storage/'.$atractivo->imagenes[0]));
        Storage::disk('public')->assertExists($atractivo->imagenes);

        $this->getJson(route('catalogo.index'))->assertJsonPath('0.imagenes_urls', $atractivo->imagenes_urls);
    });

    it('returns 422 for a file that is not an allowed image', function (UploadedFile $archivo) {
        $this->actingAs($this->admin)
            ->postJson(route('atractivos.store'), datosEmprendimiento(['imagenes' => [$archivo]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('imagenes.0');

        expect(Storage::disk('public')->allFiles())->toBeEmpty();
    })->with([
        'a document' => fn () => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf'),
        'a vector image' => fn () => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        'too heavy' => fn () => fotoFalsa('foto.jpg', 1537),
    ]);

    it('replaces photos on edit and deletes the removed files', function () {
        Storage::disk('public')->put('atractivos/vieja.jpg', 'x');
        Storage::disk('public')->put('atractivos/queda.jpg', 'x');
        $atractivo = AtractivoTuristico::factory()->create(['imagenes' => ['atractivos/vieja.jpg', 'atractivos/queda.jpg']]);

        // El navegador envía las ediciones con archivos como POST con _method=put.
        $this->actingAs($this->admin)
            ->post(route('atractivos.update', $atractivo), [
                '_method' => 'put',
                'eliminar_imagenes' => ['atractivos/vieja.jpg'],
                'imagenes' => [fotoFalsa('nueva.webp')],
            ])
            ->assertSessionHasNoErrors();

        $imagenes = $atractivo->fresh()->imagenes;
        expect($imagenes)->toHaveCount(2)->toContain('atractivos/queda.jpg')->not->toContain('atractivos/vieja.jpg');
        Storage::disk('public')->assertMissing('atractivos/vieja.jpg');
        Storage::disk('public')->assertExists($imagenes);
    });

    it('ignores removal requests for files of other entries', function () {
        Storage::disk('public')->put('atractivos/ajena.jpg', 'x');
        AtractivoTuristico::factory()->create(['imagenes' => ['atractivos/ajena.jpg']]);
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson(route('atractivos.update', $atractivo), ['eliminar_imagenes' => ['atractivos/ajena.jpg']])
            ->assertOk();

        Storage::disk('public')->assertExists('atractivos/ajena.jpg');
    });

    it('returns 422 when the photos would exceed five', function () {
        $atractivo = AtractivoTuristico::factory()->create([
            'imagenes' => ['a.jpg', 'b.jpg', 'c.jpg', 'd.jpg', 'e.jpg'],
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('atractivos.update', $atractivo), [
                '_method' => 'put',
                'imagenes' => [fotoFalsa('sexta.jpg')],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['imagenes' => 'Un emprendimiento admite como máximo 5 imágenes.']);

        expect(Storage::disk('public')->allFiles())->toBeEmpty();
    });

    it('sends an authorized entry back to review when an editor adds a photo', function () {
        $atractivo = AtractivoTuristico::factory()->autorizado()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->post(route('atractivos.update', $atractivo), [
                '_method' => 'put',
                'imagenes' => [fotoFalsa('nueva.jpg')],
            ])
            ->assertSessionHasNoErrors();

        expect($atractivo->fresh()->estado)->toBe('Pendiente');
    });

    it('deletes the photos together with the entry', function () {
        Storage::disk('public')->put('atractivos/foto.jpg', 'x');
        $atractivo = AtractivoTuristico::factory()->create(['imagenes' => ['atractivos/foto.jpg']]);

        $this->actingAs($this->admin)->deleteJson(route('atractivos.destroy', $atractivo))->assertOk();

        Storage::disk('public')->assertMissing('atractivos/foto.jpg');
    });
});
