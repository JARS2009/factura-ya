export interface GuiaResumen {
    id: number;
    numero: string;
    fecha: string;
    destinatario: string;
    motivo: string;
    estado: 'aceptado' | 'pendiente' | 'rechazado';
    entorno: string;
    codigo: string | null;
    mensaje: string | null;
    notas: string[];
    pdf_url: string;
    xml_url: string | null;
    cdr_url: string | null;
    reintentar_url: string | null;
}

export interface PuntoGuia {
    ubigeo: string;
    direccion: string;
    cod_local: string;
}

export interface Establecimiento {
    codigo: string;
    tipo: string;
    direccion: string;
    ubigeo: string;
}

export interface ConsultaEstablecimientos {
    razon_social: string | null;
    direcciones: Establecimiento[];
    aviso: string | null;
    error: string | null;
}

export interface ConsultaContribuyente {
    razon_social: string | null;
    aviso: string | null;
    error: string | null;
}

export interface ConsultaVehiculo {
    descripcion: string | null;
    categoria: string | null;
    liviano: boolean;
    error: string | null;
}

export interface ConsultaLicencia {
    tipo_documento: string | null;
    numero_documento: string | null;
    nombres: string | null;
    apellidos: string | null;
    error: string | null;
}
