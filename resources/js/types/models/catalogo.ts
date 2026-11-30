export interface MetodoPago {
    id: number;
    nombre: string;
    tipo: string;
    requiere_referencia: boolean;
    requiere_comprobante_electronico: boolean;
    is_active: boolean;
}

export interface Producto {
    id: number;
    codigo: string | null;
    nombre: string;
    descripcion: string | null;
    categoria: string | null;
    unidad_medida: string;
    tipo_afectacion_igv: string;
    precio_venta: string;
    impuesto_bolsa: boolean;
    codigo_detraccion: string | null;
    is_active: boolean;
}

export interface Cliente {
    id: number;
    tipo_documento: string;
    numero_documento: string | null;
    nombre: string;
    direccion: string | null;
    telefono: string | null;
    email: string | null;
    is_active: boolean;
}
