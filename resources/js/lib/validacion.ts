/**
 * Valida en tiempo real la contraseña una vez escrita su confirmación.
 *
 * Usa `touch` y `validate()` porque validar por nombre no vuelve a consultar mientras la
 * contraseña no cambie: al corregir solo la confirmación el error seguiría visible.
 */
export function validarContrasena(
    evento: Event,
    tocar: (campo: string) => void,
    validar: () => void,
): void {
    const formulario = (evento.target as HTMLInputElement).form;
    const confirmacion = formulario?.elements.namedItem(
        'password_confirmation',
    );

    if (confirmacion instanceof HTMLInputElement && confirmacion.value !== '') {
        tocar('password');
        validar();
    }
}
