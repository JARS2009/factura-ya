import type { Empresa } from './empresa';
import type { Serie } from './serie';

export interface Sucursal {
    id: number;
    empresa_id: number | null;
    codigo: string;
    nombre: string;
    direccion: string | null;
    ubigeo: string | null;
    departamento: string | null;
    provincia: string | null;
    distrito: string | null;
    urbanizacion?: string | null;
    /** Código de establecimiento anexo en SUNAT (0000 = domicilio fiscal) */
    cod_local?: string | null;
    telefono: string | null;
    email: string | null;
    es_principal: boolean;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    // Relaciones
    empresa?: Empresa;
    series?: Serie[];
}

export interface Contexto {
    empresa_id: number | null;
    empresa_nombre: string | null;
    sucursal_id: number | null;
    sucursal_nombre: string | null;
    tiene_multiples_contextos: boolean;
}
