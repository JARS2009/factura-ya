import type { Sucursal } from './sucursal';

export interface Serie {
    id: number;
    sucursal_id: number;
    tipo_documento: string; // 'BOLETA' | 'FACTURA' | 'NOTA_VENTA'
    codigo_serie: string; // 'B001' | 'F001' | 'NV01'
    numero_actual: number;
    estado: 'activo' | 'inactivo';
    imprimir_automatico: boolean;
    created_at: string;
    updated_at: string;
    // Relación
    sucursal?: Sucursal;
}
