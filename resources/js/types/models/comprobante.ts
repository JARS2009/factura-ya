export type TipoDocumentoComprobante = '01' | '03';

export interface DatosEmision {
    metodo: 'certificado' | 'pse';
    entorno: 'beta' | 'produccion';
    url: string;
    igv: number;
    icbper: number;
    cuenta_detraccion: string | null;
    impedimentos: string[];
    hoy: string;
    fecha_minima: string;
    maximo_sin_documento: number;
    detraccion_referencia: number;
}

export interface SerieEmision {
    id: number;
    tipo_documento: 'BOLETA' | 'FACTURA';
    codigo_serie: string;
    numero_actual: number;
}

export interface MetodoPagoEmision {
    id: number;
    nombre: string;
    requiere_referencia: boolean;
}

export interface CatalogoDetraccion {
    bienes: { codigo: string; nombre: string; porcentaje: number }[];
    medios_pago: { codigo: string; nombre: string }[];
}

export interface ComprobanteResumen {
    id: number;
    numero: string;
    tipo_documento: TipoDocumentoComprobante;
    cliente: string;
    moneda: 'PEN' | 'USD';
    total: string;
    estado: 'pendiente' | 'aceptado' | 'rechazado';
    entorno: 'beta' | 'produccion';
    metodo: 'certificado' | 'pse';
    codigo: string | null;
    mensaje: string | null;
    notas: string[];
    pdf_url: string;
    ticket_url: string;
    xml_url: string | null;
    cdr_url: string | null;
    reintentar_url: string | null;
}

export interface LineaComprobante {
    clave: number;
    producto_id: number | null;
    codigo: string;
    descripcion: string;
    unidad_medida: string;
    cantidad: number | string;
    precio_unitario: number | string;
    descuento: number | string;
    tipo_afectacion_igv: string;
    gratuito: boolean;
    impuesto_bolsa: boolean;
    codigo_detraccion: string | null;
}

export interface ProductoEmision {
    id: number;
    codigo: string | null;
    nombre: string;
    unidad_medida: string;
    tipo_afectacion_igv: string;
    precio_venta: string;
    impuesto_bolsa: boolean;
    codigo_detraccion: string | null;
}

export interface ClienteEmision {
    tipo_documento: string;
    numero_documento: string;
    nombre: string;
    direccion: string;
}
