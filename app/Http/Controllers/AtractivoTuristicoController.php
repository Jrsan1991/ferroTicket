<?php

namespace App\Http\Controllers;

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AtractivoTuristicoController extends Controller
{
    /**
     * Muestra un listado de los atractivos turísticos.
     *
     * Quien no administra el catálogo ve los autorizados y los que tiene a su cargo.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', AtractivoTuristico::class);

        $usuario = $request->user();
        $gestiona = $usuario->can('gestionar', AtractivoTuristico::class);

        $atractivos = AtractivoTuristico::with('ruta')
            ->unless($gestiona, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('estado', AtractivoTuristico::AUTORIZADO)
                ->orWhere('id_usuario', $usuario->id_usuario)))
            ->orderBy('nombre_emprendimiento')
            ->get();

        if ($request->expectsJson()) {
            return response()->json($atractivos);
        }

        if ($gestiona) {
            $atractivos->load('usuario:id_usuario,nombre,apellido');
        }

        return Inertia::render('atractivos/Index', [
            'atractivos' => $atractivos,
            'rutas' => RutaFerroviaria::orderBy('nombre')->get(['id_ruta', 'codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'usuarios' => $gestiona
                ? Usuario::orderBy('apellido')->orderBy('nombre')->get(['id_usuario', 'nombre', 'apellido'])
                : [],
            'maxImagenes' => AtractivoTuristico::MAX_IMAGENES,
            'permisos' => [
                'crear' => $usuario->can('create', AtractivoTuristico::class),
                'editar' => $usuario->tienePermiso('atractivos.editar'),
                'eliminar' => $usuario->tienePermiso('atractivos.eliminar'),
                'acreditar' => $usuario->can('acreditar', AtractivoTuristico::class),
            ],
        ]);
    }

    /**
     * Muestra el atractivo turístico indicado.
     */
    public function show(Request $request, AtractivoTuristico $atractivo): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $atractivo);

        $atractivo->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($atractivo);
        }

        if ($request->user()->can('update', $atractivo)) {
            $atractivo->load('usuario:id_usuario,nombre,apellido');
        }

        return Inertia::render('atractivos/Show', [
            'atractivo' => $atractivo,
        ]);
    }

    /**
     * Almacena un nuevo atractivo turístico. Nace pendiente de aprobación.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', AtractivoTuristico::class);

        $data = $request->validate($this->atractivoRules());

        if (($data['estado'] ?? 'Pendiente') !== 'Pendiente') {
            Gate::authorize('acreditar', AtractivoTuristico::class);
        }

        $data['imagenes'] = $this->guardarImagenes($request);

        $atractivo = AtractivoTuristico::create($data)->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($atractivo, 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El atractivo {$atractivo->nombre_emprendimiento} fue registrado correctamente.",
        ]);

        return back();
    }

    /**
     * Actualiza el atractivo turístico indicado.
     *
     * Cambiar el estado requiere el permiso atractivos.acreditar. Si se edita un
     * atractivo autorizado sin ese permiso, vuelve a quedar pendiente de aprobación.
     */
    public function update(Request $request, AtractivoTuristico $atractivo): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $atractivo);

        $data = $request->validate([
            ...collect($this->atractivoRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
            'eliminar_imagenes' => ['sometimes', 'array'],
            'eliminar_imagenes.*' => ['string'],
        ]);

        $puedeAprobar = $request->user()->can('acreditar', AtractivoTuristico::class);

        if (isset($data['estado']) && $data['estado'] !== $atractivo->estado) {
            Gate::authorize('acreditar', AtractivoTuristico::class);
        }

        $actuales = $atractivo->imagenes ?? [];
        $quitar = array_values(array_intersect($actuales, $data['eliminar_imagenes'] ?? []));
        $nuevas = count($request->file('imagenes', []));

        if ($nuevas > 0 && count($actuales) - count($quitar) + $nuevas > AtractivoTuristico::MAX_IMAGENES) {
            throw ValidationException::withMessages([
                'imagenes' => 'Un emprendimiento admite como máximo '.AtractivoTuristico::MAX_IMAGENES.' imágenes.',
            ]);
        }

        $atractivo->fill(Arr::except($data, ['imagenes', 'eliminar_imagenes']));

        if ($quitar !== [] || $nuevas > 0) {
            $atractivo->imagenes = [...array_values(array_diff($actuales, $quitar)), ...$this->guardarImagenes($request)];
        }

        $requiereRevision = ! $puedeAprobar
            && $atractivo->estado === AtractivoTuristico::AUTORIZADO
            && $atractivo->isDirty();

        if ($requiereRevision) {
            $atractivo->estado = 'Pendiente';
        }

        $atractivo->save();
        Storage::disk('public')->delete($quitar);

        if ($request->expectsJson()) {
            return response()->json($atractivo->load('ruta'));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $requiereRevision
                ? "Cambios guardados. {$atractivo->nombre_emprendimiento} se publicará de nuevo cuando se apruebe."
                : "El atractivo {$atractivo->nombre_emprendimiento} fue actualizado correctamente.",
        ]);

        return back();
    }

    /**
     * Elimina el atractivo turístico indicado y sus imágenes.
     */
    public function destroy(Request $request, AtractivoTuristico $atractivo): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $atractivo);

        $atractivo->delete();
        Storage::disk('public')->delete($atractivo->imagenes ?? []);

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Atractivo eliminado']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El atractivo fue eliminado correctamente.']);

        return to_route('atractivos.index');
    }

    /**
     * Guarda en el disco público las imágenes recibidas.
     *
     * @return list<string>
     */
    protected function guardarImagenes(Request $request): array
    {
        return array_values(array_map(
            fn (UploadedFile $archivo): string => (string) $archivo->store('atractivos', 'public'),
            $request->file('imagenes', []),
        ));
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function atractivoRules(): array
    {
        return [
            'id_ruta' => ['required', 'integer', 'exists:rutas_ferroviarias,id_ruta'],
            'id_usuario' => ['nullable', 'integer', 'exists:usuarios,id_usuario'],
            'nombre_emprendimiento' => ['required', 'string', 'max:120'],
            'categoria' => ['required', 'string', 'max:50'],
            'descripcion' => ['required', 'string'],
            'ubicacion' => ['nullable', 'string', 'max:160'],
            'horario' => ['nullable', 'string', 'max:160'],
            'estado' => ['sometimes', Rule::in(AtractivoTuristico::ESTADOS)],
            'imagenes' => ['sometimes', 'array', 'max:'.AtractivoTuristico::MAX_IMAGENES],
            'imagenes.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:1536'],
        ];
    }
}
