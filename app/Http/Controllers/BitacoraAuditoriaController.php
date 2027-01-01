<?php

namespace App\Http\Controllers;

use App\Actions\Auditoria\CatalogoEventos;
use App\Actions\Auditoria\FiltrosBitacora;
use App\Actions\Auditoria\SelloBitacora;
use App\Actions\Auditoria\VerificarCadena;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Exceptions\BitacoraInmutableException;
use App\Models\BitacoraAuditoria;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Consulta forense de la bitácora (RF-09.2). Es de solo lectura: lo único que admite además
 * de consultar es verificar su integridad.
 */
class BitacoraAuditoriaController extends Controller
{
    /**
     * Listado paginado y filtrable, del más reciente al más antiguo o en orden cronológico.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', BitacoraAuditoria::class);

        $datos = $request->validate([
            ...FiltrosBitacora::reglas(),
            'orden' => ['nullable', Rule::in(['asc', 'desc'])],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $filtros = FiltrosBitacora::desdeDatos($datos);
        $orden = $datos['orden'] ?? 'desc';

        $registros = $filtros->aplicar(BitacoraAuditoria::query()->with('usuario'))
            ->orderBy('id_bitacora', $orden)
            ->paginate((int) ($datos['por_pagina'] ?? 50))
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($registros);
        }

        return Inertia::render('bitacora/Index', [
            'registros' => $registros,
            'filtros' => [...$filtros->parametros(), 'orden' => $orden],
            'modulos' => [...array_keys(CatalogoEventos::MODULOS), CatalogoEventos::GENERAL],
            'acciones' => BitacoraAuditoria::distinct()->orderBy('accion')->pluck('accion'),
            'entidades' => BitacoraAuditoria::distinct()->orderBy('entidad')->pluck('entidad'),
            'usuarios' => Usuario::whereIn('id_usuario', BitacoraAuditoria::whereNotNull('id_usuario')->distinct()->select('id_usuario'))
                ->orderBy('apellido')
                ->get(['id_usuario', 'nombre', 'apellido']),
            'puedeExportar' => $request->user()->can('export', BitacoraAuditoria::class),
        ]);
    }

    /**
     * Un registro con su comprobación de integridad y la historia de lo que toca.
     */
    public function show(Request $request, BitacoraAuditoria $registro): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $registro);

        $registro->load('usuario');

        if ($request->expectsJson()) {
            return response()->json($registro);
        }

        $anterior = BitacoraAuditoria::where('id_bitacora', '<', $registro->id_bitacora)->latest('id_bitacora')->value('hash')
            ?? SelloBitacora::ORIGEN;

        return Inertia::render('bitacora/Show', [
            'registro' => $registro,
            'integro' => $registro->hash_anterior === $anterior
                && $registro->hash === SelloBitacora::calcular($registro->getAttributes(), $anterior),
            'trazabilidad' => $registro->id_entidad === null ? [] : BitacoraAuditoria::query()
                ->with('usuario')
                ->where('entidad', $registro->entidad)
                ->where('id_entidad', $registro->id_entidad)
                ->orderBy('id_bitacora')
                ->limit(100)
                ->get(),
        ]);
    }

    /**
     * Recorre la cadena completa y dice si está íntegra.
     */
    public function verificar(Request $request, VerificarCadena $verificar, DetectorAnomalias $detector): JsonResponse|RedirectResponse
    {
        Gate::authorize('viewAny', BitacoraAuditoria::class);

        $cadena = $verificar();

        if ($cadena['falla'] !== null) {
            $detector->bitacoraAlterada(
                "La cadena de integridad se rompe en el registro #{$cadena['falla']['id_bitacora']}. {$cadena['falla']['motivo']}",
                $cadena['falla']['id_bitacora'],
            );
        } else {
            BitacoraAuditoria::registrarEvento('Verificar integridad', 'Bitacora', ['revisados' => $cadena['revisados']]);
        }

        if ($request->expectsJson()) {
            return response()->json($cadena);
        }

        Inertia::flash('toast', $cadena['falla'] === null
            ? ['type' => 'success', 'message' => "Bitácora íntegra: {$cadena['revisados']} registros verificados."]
            : ['type' => 'error', 'message' => "La cadena se rompe en el registro #{$cadena['falla']['id_bitacora']}. Se abrió una alerta crítica."]);

        return back();
    }

    /**
     * Nadie puede cambiar ni borrar la bitácora: el intento se deniega y queda registrado.
     */
    public function inmutable(Request $request, BitacoraAuditoria $registro): never
    {
        throw new BitacoraInmutableException($request->isMethod('delete') ? 'borrar' : 'modificar', $registro->id_bitacora);
    }
}
