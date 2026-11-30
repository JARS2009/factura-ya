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
