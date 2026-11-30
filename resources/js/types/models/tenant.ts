export interface Domain {
    id: number;
    domain: string;
    tenant_id: string;
    created_at: string;
    updated_at: string;
}

export interface Tenant {
    id: string;
    name: string | null;
    email: string | null;
    is_active: boolean;
    /** `YYYY-MM-DD`; null en clientes sin vencimiento. */
    expires_at: string | null;
    max_users: number | null;
    max_companies: number | null;
    /** Bolsa de boletas y facturas; null = ilimitado. */
    max_documents: number | null;
    data: Record<string, unknown> | null;
    created_at: string;
    updated_at: string;
    domains?: Domain[];
}

/** Usuario de la base del tenant, tal como lo muestra el panel central. */
export interface TenantUsuario {
    id: number;
    role_id: number | null;
    name: string;
    email: string;
    num_doc: string | null;
    rol: string | null;
    is_active: boolean;
}

export interface TenantRole {
    id: number;
    name: string;
    slug: string;
}

export interface TenantEmpresa {
    id: number;
    nombre: string;
    razon_social: string | null;
    ruc: string;
    sucursales_count: number;
    is_active: boolean;
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}
