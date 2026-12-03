import type { Role } from './role';
import type { Empresa } from './empresa';
import type { Sucursal } from './sucursal';

export type { Role };

export interface User {
    id: number;
    role_id: number | null;
    name: string;
    num_doc: string | null;
    /** Con código de país, solo dígitos. */
    telefono: string | null;
    whatsapp_conectado_at: string | null;
    email: string;
    email_verified_at: string | null;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    // Relaciones
    role?: Role;
    empresas?: Empresa[];
    sucursales?: Sucursal[];
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}
