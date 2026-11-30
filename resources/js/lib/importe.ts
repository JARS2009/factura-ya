import { numero } from '@/lib/facturacion';

const formato = new Intl.NumberFormat('es-PE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** Importe con separador de miles, para cifras de resumen: «S/ 26,387.00». */
export function importe(valor: number, moneda = 'PEN'): string {
    const signo = valor < 0 ? '-' : '';
    const simbolo = moneda === 'USD' ? 'US$' : 'S/';

    return `${signo}${simbolo} ${formato.format(Math.abs(numero(valor)))}`;
}
