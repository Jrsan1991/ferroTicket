// Tipos de dominio asociados a Usuario y Rol para las vistas de gestión.

export type RolResumen = {
    id_rol: number;
    nombre: string;
    tipo_rol: string;
    descripcion?: string | null;
    permisos?: string[] | null;
};

export type UsuarioDetalle = {
    id_usuario: number;
    id_rol: number;
    nombre: string;
    apellido: string;
    name: string;
    identificacion: string;
    telefono: string | null;
    direccion: string | null;
    ciudad: string | null;
    pais: string | null;
    genero: string | null;
    fecha_nacimiento: string | null;
    email: string;
    username: string;
    email_verified_at: string | null;
    two_factor_confirmed_at?: string | null;
    activo: boolean;
    fecha_baja: string | null;
    motivo_baja?: string | null;
    updated_by?: number | null;
    created_at: string;
    updated_at: string;
    rol?: RolResumen;
    editor?: { id_usuario: number; name: string } | null;
    reservas_count?: number;
    notificaciones_count?: number;
};

export type FiltrosUsuarios = {
    buscar: string | null;
    id_rol: string | number | null;
    estado: 'activo' | 'inactivo' | null;
};

export type ResumenUsuarios = {
    total: number;
    activos: number;
    administradores: number;
    verificados: number;
    conReservas: number;
};

export type PermisosGestionUsuarios = {
    crear: boolean;
    editar: boolean;
    eliminar: boolean;
    esAdministrador: boolean;
};
