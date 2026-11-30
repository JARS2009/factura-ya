/**
 * Evita que un modal se cierre por error al arrastrar el mouse (por ejemplo, al seleccionar texto
 * dentro del modal y soltar fuera). El navegador dispara `click` sobre el ancestro común, que suele
 * ser el fondo oscuro del modal (`@click.self`), y eso cerraba el modal.
 *
 * Solo se descarta el click sobre elementos de posición `fixed` (fondos de modal) cuando el botón se
 * presionó o se soltó en un elemento distinto al del click.
 */
export function initializePreventDragClose(): void {
    let downTarget: EventTarget | null = null;
    let upTarget: EventTarget | null = null;

    document.addEventListener(
        'pointerdown',
        (e) => {
            downTarget = e.target;
            upTarget = null;
        },
        true,
    );

    document.addEventListener(
        'pointerup',
        (e) => {
            upTarget = e.target;
        },
        true,
    );

    document.addEventListener(
        'click',
        (e) => {
            const target = e.target;
            const arrastre =
                downTarget !== null &&
                (downTarget !== target ||
                    (upTarget !== null && upTarget !== target));

            if (
                arrastre &&
                target instanceof HTMLElement &&
                getComputedStyle(target).position === 'fixed'
            ) {
                e.stopImmediatePropagation();
                e.preventDefault();
            }

            downTarget = null;
            upTarget = null;
        },
        true,
    );
}
