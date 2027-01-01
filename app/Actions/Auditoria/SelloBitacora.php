<?php

namespace App\Actions\Auditoria;

/**
 * El sello de integridad de la bitácora (RF-09.1): cada registro lleva la huella SHA-256 de
 * su contenido y de la huella del anterior, así que cambiar, quitar o intercalar uno rompe la
 * cadena desde ese punto.
 */
final class SelloBitacora
{
    /**
     * La huella "anterior" del primer registro.
     */
    public const ORIGEN = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Comienzo del mensaje con el que la base de datos rechaza cambiar o borrar.
     */
    public const AVISO_INMUTABLE = 'La bitácora de auditoría es inmutable';

    private const CAMPOS = [
        'id_usuario',
        'accion',
        'modulo',
        'entidad',
        'id_entidad',
        'valores_anteriores',
        'valores_nuevos',
        'direccion_ip',
        'user_agent',
        'created_at',
    ];

    /**
     * @param  array<string, mixed>  $fila  Las columnas tal como se guardan, con el JSON sin decodificar.
     */
    public static function calcular(array $fila, string $anterior): string
    {
        $datos = [];

        foreach (self::CAMPOS as $campo) {
            $valor = $fila[$campo] ?? null;
            // Como texto: la base puede devolver el número que se guardó como cadena, y viceversa.
            $datos[$campo] = $valor === null ? null : (string) $valor;
        }

        $datos['hash_anterior'] = $anterior;

        return hash('sha256', json_encode(
            $datos,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        ));
    }
}
