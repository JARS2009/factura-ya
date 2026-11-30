import type { Sucursal } from './sucursal';

export interface Empresa {
    id: number;
    nombre: string;
    razon_social: string | null;
    ruc: string;
    direccion: string | null;
    telefono: string | null;
    email: string | null;
    logo: string | null;
    logo_url: string | null;
    moneda_principal: string;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    configuracion?: ConfiguracionEmpresa | null;
    sucursales?: Sucursal[];
    sucursales_count?: number;
}

export interface ConfiguracionEmpresa {
    id: number;
    empresa_id: number;
    sol_usuario: string | null;
    sol_clave: string | null;
    client_id: string | null;
    client_secret: string | null;
    client_id_gre: string | null;
    client_secret_gre: string | null;
    certificado_path: string | null;
    certificado_password: string | null;
    tipo_envio: string;
    fe_activo: boolean;
    guia_activo: boolean;
    igv: string;
    tipo_documento_emisor: string;
    has_sol_clave?: boolean;
    has_client_secret?: boolean;
    has_client_secret_gre?: boolean;
    has_certificado_password?: boolean;
    has_certificado?: boolean;
    created_at: string;
    updated_at: string;
}
