<?php

namespace App\Http\Requests;

use App\Actions\Reportes\FiltrosReporte;
use App\Models\ReporteProgramado;
use App\Models\Tarifa;
use App\Models\Venta;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Los datos de un envío programado, al crearlo o editarlo.
 */
class GuardarReporteProgramadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('reportes.exportar');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'frecuencia' => ['required', Rule::in(ReporteProgramado::FRECUENCIAS)],
            'hora' => ['required', 'date_format:H:i'],
            'dia_semana' => ['nullable', 'required_if:frecuencia,semanal', 'integer', 'between:1,7'],
            'dia_mes' => ['nullable', 'required_if:frecuencia,mensual', 'integer', 'between:1,28'],
            'formato' => ['required', Rule::in(ReporteProgramado::FORMATOS)],
            'destinatarios' => ['required', 'array', 'min:1', 'max:10'],
            'destinatarios.*' => ['required', 'email', 'max:255', 'distinct:ignore_case'],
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
            'destinatarios.required' => 'Indica al menos un correo.',
            'destinatarios.max' => 'Admite hasta 10 correos.',
            'destinatarios.*.email' => 'Hay un correo que no es válido.',
            'destinatarios.*.distinct' => 'Hay un correo repetido.',
            'dia_semana.required_if' => 'Elige el día de la semana.',
            'dia_mes.required_if' => 'Elige el día del mes (del 1 al 28).',
            'dia_mes.between' => 'Usa un día del 1 al 28, que existe todos los meses.',
        ];
    }

    /**
     * Las columnas de la programación, con su expresión cron.
     *
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        $datos = $this->validated();
        $diaSemana = $datos['frecuencia'] === 'semanal' ? (int) $datos['dia_semana'] : null;
        $diaMes = $datos['frecuencia'] === 'mensual' ? (int) $datos['dia_mes'] : null;

        return [
            'nombre' => $datos['nombre'],
            'frecuencia' => $datos['frecuencia'],
            'hora' => $datos['hora'],
            'dia_semana' => $diaSemana,
            'dia_mes' => $diaMes,
            'expresion_cron' => ReporteProgramado::expresion($datos['frecuencia'], $datos['hora'], $diaSemana, $diaMes),
            'formato' => $datos['formato'],
            'destinatarios' => array_values($datos['destinatarios']),
            'filtros' => [
                'id_ruta' => isset($datos['id_ruta']) ? (int) $datos['id_ruta'] : null,
                'tarifa' => $datos['tarifa'] ?? null,
                'canal' => $datos['canal'] ?? null,
                'agrupar' => $datos['agrupar'] ?? 'ruta',
            ],
        ];
    }
}
