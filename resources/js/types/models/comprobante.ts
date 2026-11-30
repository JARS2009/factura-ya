export type TipoDocumentoComprobante = '01' | '03' | '07' | '08';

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
    /** En una nota: descuento por unidad del documento original, para devoluciones parciales. */
    descuento_unitario?: number;
}

export interface ReferenciaNota {
    id: number;
    numero: string;
    serie: string;
    tipo_documento: '01' | '03';
    tipo: string;
    fecha_emision: string;
    entorno: string;
    cliente: { nombre: string; numero_documento: string };
    moneda: 'PEN' | 'USD';
    tipo_cambio: number | null;
    porcentaje_igv: number;
    forma_pago: string;
    saldo_credito: number | null;
    total: number;
    disponible: number;
    motivos: Record<'07' | '08', { codigo: string; nombre: string }[]>;
    lineas: Omit<LineaComprobante, 'clave' | 'codigo_detraccion'>[];
}

export interface DocumentoEncontrado {
    id: number;
    numero: string;
    tipo: string;
    cliente: string;
    fecha: string;
    moneda: string;
    total: string;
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
