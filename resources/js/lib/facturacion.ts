import type { LineaComprobante } from '@/types/models/comprobante';

/*
 * Vista previa de los importes. Replica `App\Traits\SunatTrait`; el servidor
 * recalcula todo y es el único que manda.
 */

export function redondear(valor: number): number {
    return Math.round(Number((valor * 100).toPrecision(15))) / 100;
}

export function numero(valor: number | string | null | undefined): number {
    const convertido = Number(valor);

    return Number.isFinite(convertido) ? convertido : 0;
}

export function dinero(valor: number | string, moneda = 'PEN'): string {
    return `${moneda === 'USD' ? 'US$' : 'S/'} ${numero(valor).toFixed(2)}`;
}

export function importeLinea(
    linea: LineaComprobante,
    igv: number,
    icbperPorBolsa: number,
) {
    const cantidad = numero(linea.cantidad);
    const gravado = linea.tipo_afectacion_igv === '10';
    const descuento = linea.gratuito ? 0 : numero(linea.descuento);
    const bruto = redondear(
        cantidad * numero(linea.precio_unitario) - descuento,
    );
    const base = redondear(bruto / (gravado ? 1 + igv / 100 : 1));
    const impuesto = gravado ? redondear(bruto - base) : 0;
    const icbper = linea.impuesto_bolsa
        ? redondear(cantidad * icbperPorBolsa)
        : 0;

    return {
        bruto,
        base,
        igv: impuesto,
        icbper,
        // Un ítem gratuito no se cobra, pero la bolsa sí paga su impuesto.
        importe: linea.gratuito ? icbper : redondear(bruto + icbper),
    };
}

export function calcularTotales(
    lineas: LineaComprobante[],
    descuentoGlobal: number,
    igv: number,
    icbperPorBolsa: number,
) {
    const totales = {
        gravadas: 0,
        exoneradas: 0,
        inafectas: 0,
        gratuitas: 0,
        igv: 0,
        icbper: 0,
        total: 0,
    };

    for (const linea of lineas) {
        const calculo = importeLinea(linea, igv, icbperPorBolsa);
        totales.icbper += calculo.icbper;

        if (linea.gratuito) {
            totales.gratuitas += calculo.base;
        } else if (linea.tipo_afectacion_igv === '10') {
            totales.gravadas += calculo.base;
            totales.igv += calculo.igv;
        } else if (linea.tipo_afectacion_igv === '20') {
            totales.exoneradas += calculo.base;
        } else {
            totales.inafectas += calculo.base;
        }
    }

    if (descuentoGlobal > 0 && totales.gravadas > 0) {
        const base = redondear(descuentoGlobal / (1 + igv / 100));
        totales.gravadas -= base;
        totales.igv -= redondear(descuentoGlobal - base);
    }

    for (const clave of Object.keys(totales) as (keyof typeof totales)[]) {
        totales[clave] = redondear(totales[clave]);
    }

    totales.total = redondear(
        totales.gravadas +
            totales.exoneradas +
            totales.inafectas +
            totales.igv +
            totales.icbper,
    );

    return totales;
}

/** `crypto.randomUUID` no existe fuera de HTTPS o localhost. */
export function nuevaClave(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0'));

    return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10).join('')}`;
}

export async function consultarJson<T>(url: string): Promise<T> {
    const respuesta = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!respuesta.ok) {
        throw new Error(`HTTP ${respuesta.status}`);
    }

    return (await respuesta.json()) as T;
}

/**
 * POST con el token CSRF vigente: la cookie XSRF-TOKEN se renueva al iniciar sesión,
 * la etiqueta meta de la página no.
 */
export async function enviarJson<T>(
    url: string,
    cuerpo: Record<string, unknown> = {},
): Promise<{ ok: boolean; datos: T | null }> {
    const cookie = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='));
    const respuesta = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
        },
        body: JSON.stringify(cuerpo),
    });

    return {
        ok: respuesta.ok,
        datos: (await respuesta.json().catch(() => null)) as T | null,
    };
}

export const estadosGuia = {
    aceptado: { texto: 'Aceptada', clase: 'text-emerald-600' },
    pendiente: { texto: 'Pendiente', clase: 'text-amber-600' },
    rechazado: { texto: 'Rechazada', clase: 'text-destructive' },
};

/** Unidades del catálogo 03 de SUNAT; espejo de `Producto::UNIDADES_MEDIDA`. */
export const unidadesMedida = [
    { value: 'NIU', label: 'Unidad (NIU)' },
    { value: 'ZZ', label: 'Servicio (ZZ)' },
    { value: 'KGM', label: 'Kilogramo (KGM)' },
    { value: 'GRM', label: 'Gramo (GRM)' },
    { value: 'LTR', label: 'Litro (LTR)' },
    { value: 'MLT', label: 'Mililitro (MLT)' },
    { value: 'MTR', label: 'Metro (MTR)' },
    { value: 'MTK', label: 'Metro cuadrado (MTK)' },
    { value: 'MTQ', label: 'Metro cúbico (MTQ)' },
    { value: 'BX', label: 'Caja (BX)' },
    { value: 'PK', label: 'Paquete (PK)' },
    { value: 'DZN', label: 'Docena (DZN)' },
    { value: 'GLL', label: 'Galón (GLL)' },
    { value: 'BO', label: 'Botella (BO)' },
    { value: 'HUR', label: 'Hora (HUR)' },
];

export const esServicio = (unidad: string): boolean =>
    unidad === 'ZZ' || unidad === 'HUR';

/** Las unidades que corresponden a un producto o a un servicio. */
export const unidadesDe = (servicio: boolean) =>
    unidadesMedida.filter((u) => esServicio(u.value) === servicio);
