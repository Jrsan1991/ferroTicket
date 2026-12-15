<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rol;
use Illuminate\Http\Request;

class RolController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(){ return response()->json(Rol::all()); }

    public function store(Request $request) {
        $data = $request->validate([
            'nombre' => 'required|string|unique:roles,nombre',
            'tipo_rol' => 'required|string',
            'descripcion' => 'nullable|string',
            'permisos' => 'nullable|array',
        ]);
        return response()->json(Rol::create($data), 201);
    }

    public function update(Request $request, int $id) {
        $rol = Rol::findOrFail($id);
        $rol->update($request->only(['nombre', 'tipo_rol', 'descripcion', 'permisos']));
        return response()->json($rol);
    }

    public function destroy(int $id) {
        Rol::findOrFail($id)->delete();
        return response()->json(['mensaje' => 'Rol eliminado']);
    }
}