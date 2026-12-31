<?php

namespace App\Http\Controllers;

use App\Models\AtractivoTuristico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CatalogoTuristicoController extends Controller
{
    /**
     * Vitrina pública de turismo: solo emprendimientos autorizados y sin datos internos.
     */
    public function __invoke(Request $request): JsonResponse|InertiaResponse
    {
        $atractivos = AtractivoTuristico::autorizados()
            ->with('ruta')
            ->orderBy('nombre_emprendimiento')
            ->get()
            ->map(fn (AtractivoTuristico $atractivo): array => [
                'id_atractivo' => $atractivo->id_atractivo,
                'nombre_emprendimiento' => $atractivo->nombre_emprendimiento,
                'categoria' => $atractivo->categoria,
                'descripcion' => $atractivo->descripcion,
                'ubicacion' => $atractivo->ubicacion,
                'horario' => $atractivo->horario,
                'imagenes_urls' => $atractivo->imagenes_urls,
                'ruta' => $atractivo->ruta->nombre,
            ]);

        if ($request->expectsJson()) {
            return response()->json($atractivos);
        }

        return Inertia::render('catalogo/Index', [
            'atractivos' => $atractivos,
        ]);
    }
}
