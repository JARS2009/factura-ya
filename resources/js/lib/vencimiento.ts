/** Fechas de vencimiento como `YYYY-MM-DD`, siempre en hora local para no saltar de día. */

export function aFecha(texto: string): Date {
    const [anio, mes, dia] = texto.split('-').map(Number);

    return new Date(anio, mes - 1, dia);
}

export function aTexto(fecha: Date): string {
    const mes = String(fecha.getMonth() + 1).padStart(2, '0');
    const dia = String(fecha.getDate()).padStart(2, '0');

    return `${fecha.getFullYear()}-${mes}-${dia}`;
}

export function hoy(): string {
    return aTexto(new Date());
}

/** Suma meses sin desbordar: 31 de enero + 1 mes es el último día de febrero. */
export function sumarMeses(texto: string, meses: number): string {
    const base = aFecha(texto);
    const destino = new Date(base.getFullYear(), base.getMonth() + meses, 1);
    const ultimoDia = new Date(
        destino.getFullYear(),
        destino.getMonth() + 1,
        0,
    ).getDate();

    destino.setDate(Math.min(base.getDate(), ultimoDia));

    return aTexto(destino);
}

/** Negativo cuando ya venció; 0 el último día de acceso. */
export function diasRestantes(texto: string): number {
    return Math.round(
        (aFecha(texto).getTime() - aFecha(hoy()).getTime()) / 86_400_000,
    );
}
