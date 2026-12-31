<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConsentimientoController extends Controller
{
    /**
     * Registra la aceptación explícita de la política de datos vigente.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['consentimiento' => ['accepted']]);

        $request->user()->registrarConsentimiento($request);

        return back();
    }
}
