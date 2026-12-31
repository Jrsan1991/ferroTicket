import type { RolResumen } from './usuario';

export type User = {
    id_usuario: number;
    id_rol: number;
    nombre: string;
    apellido: string;
    name: string;
    identificacion: string;
    email: string;
    username: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    rol?: RolResumen;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
