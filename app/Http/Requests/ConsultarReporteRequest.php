<?php

namespace App\Http\Requests;

use App\Actions\Reportes\FiltrosReporte;
use App\Models\Tarifa;
use App\Models\Venta;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros de un reporte, para verlo en pantalla o exportarlo.
 */
class ConsultarReporteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso($this->routeIs('reportes.exportar') ? 'reportes.exportar' : 'reportes.ver');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('desde'), 'after_or_equal:desde')],
            'id_ruta' => ['nullable', 'integer', Rule::exists('rutas_ferroviarias', 'id_ruta')],
            'tarifa' => ['nullable', Rule::in(Tarifa::TIPOS_PASAJERO)],
            'canal' => ['nullable', Rule::in(Venta::CANALES)],
            'agrupar' => ['nullable', Rule::in(array_keys(FiltrosReporte::AGRUPACIONES))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'desde.date_format' => 'La fecha inicial no es válida.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'id_ruta.exists' => 'La ruta elegida no existe.',
        ];
    }
}
