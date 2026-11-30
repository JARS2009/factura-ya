<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Impuesto al consumo de bolsas de plástico (ICBPER)
    |--------------------------------------------------------------------------
    |
    | Monto en soles por bolsa. Ley 30884: S/ 0.50 desde 2023.
    |
    */

    'icbper' => 0.50,

    /* Sobre este total (en soles) la boleta debe identificar al cliente. */
    'boleta_maximo_sin_documento' => 700,

    /* Días hacia atrás que se puede fechar un comprobante (plazo de envío a SUNAT). */
    'dias_emision_atrasada' => 3,

    'detraccion' => [
        /* A partir de este total (en soles) el formulario sugiere revisar la detracción. */
        'monto_referencia' => 700,

        /*
         | Catálogo 54 de SUNAT con el porcentaje sugerido, editable al emitir. SUNAT cambia las
         | tasas: confírmalas con tu contador. Quedan fuera 004, 027 y 028, que exigen los tipos de
         | operación 1002 a 1004 con datos adicionales.
         */
        'bienes' => [
            '001' => ['Azúcar y melaza de caña', 10],
            '003' => ['Alcohol etílico', 10],
            '005' => ['Maíz amarillo duro', 4],
            '007' => ['Caña de azúcar', 10],
            '008' => ['Madera', 4],
            '009' => ['Arena y piedra', 10],
            '010' => ['Residuos, subproductos, desechos y desperdicios', 15],
            '012' => ['Intermediación laboral y tercerización', 12],
            '014' => ['Carnes y despojos comestibles', 4],
            '016' => ['Aceite de pescado', 10],
            '017' => ['Harina, polvo y pellets de pescado', 4],
            '019' => ['Arrendamiento de bienes muebles', 10],
            '020' => ['Mantenimiento y reparación de bienes muebles', 12],
            '021' => ['Movimiento de carga', 10],
            '022' => ['Otros servicios empresariales', 12],
            '023' => ['Leche', 4],
            '024' => ['Comisión mercantil', 10],
            '025' => ['Fabricación de bienes por encargo', 10],
            '026' => ['Servicio de transporte de personas', 10],
            '030' => ['Contratos de construcción', 4],
            '031' => ['Oro gravado con el IGV', 10],
            '032' => ['Páprika y otros frutos del género capsicum', 10],
            '034' => ['Minerales metálicos no auríferos', 10],
            '035' => ['Bienes exonerados del IGV', 1.5],
            '036' => ['Oro y minerales metálicos exonerados del IGV', 1.5],
            '037' => ['Demás servicios gravados con el IGV', 12],
            '039' => ['Minerales no metálicos', 10],
            '040' => ['Bien inmueble gravado con IGV', 4],
            '041' => ['Plomo', 15],
        ],

        /* Catálogo 59 de SUNAT. */
        'medios_pago' => [
            '001' => 'Depósito en cuenta',
            '002' => 'Giro',
            '003' => 'Transferencia de fondos',
            '004' => 'Orden de pago',
            '005' => 'Tarjeta de débito',
        ],
    ],

    /* Segundos máximos de espera a SUNAT por conexión y respuesta. */
    'timeout_sunat' => 25,

];
