<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comprobantes', function (Blueprint $table): void {
            $table->id();
            // Un comprobante emitido es historial: sus referencias no se borran en cascada.
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('series')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('metodo_pago_id')->nullable()->constrained('metodos_pago')->nullOnDelete();
            // Lo genera el formulario: un doble envío no crea un segundo comprobante.
            $table->uuid('clave_emision')->unique();

            $table->string('tipo_documento', 2)->comment('01 factura, 03 boleta');
            $table->string('serie', 4);
            $table->unsignedInteger('correlativo');
            $table->dateTime('fecha_emision');
            $table->date('fecha_vencimiento')->nullable();
            $table->string('tipo_operacion', 4)->default('0101');
            $table->string('moneda', 3)->default('PEN');
            $table->decimal('tipo_cambio', 8, 3)->nullable();
            $table->string('forma_pago', 10)->default('contado');
            $table->string('referencia_pago', 100)->nullable();

            $table->string('cliente_tipo_documento', 2);
            $table->string('cliente_numero_documento', 20);
            $table->string('cliente_nombre', 250);
            $table->string('cliente_direccion', 500)->nullable();

            foreach ([
                'mto_oper_gravadas', 'mto_oper_exoneradas', 'mto_oper_inafectas', 'mto_oper_gratuitas',
                'mto_igv', 'mto_igv_gratuitas', 'mto_icbper', 'mto_descuento_global', 'valor_venta',
                'total_impuestos', 'mto_imp_venta', 'detraccion_monto',
            ] as $columna) {
                $table->decimal($columna, 12, 2)->default(0);
            }

            $table->string('detraccion_codigo', 3)->nullable();
            // Datos ya calculados que se enviaron: un reintento repite exactamente lo mismo.
            $table->json('datos_emision');

            $table->string('metodo_emision', 20)->comment('certificado | pse');
            $table->string('entorno', 20)->comment('beta | produccion');
            $table->string('estado', 20)->default('pendiente')->comment('pendiente | aceptado | rechazado');
            $table->string('nombre_archivo', 60);
            $table->string('sunat_codigo', 20)->nullable();
            $table->text('sunat_mensaje')->nullable();
            $table->json('sunat_notas')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->string('hash', 100)->nullable();
            $table->string('facturalo_documento_id', 36)->nullable()->index();
            $table->timestampTz('enviando_desde')->nullable();
            $table->timestampTz('respondido_at')->nullable();
            $table->timestampsTz();

            // Beta y producción numeran por separado ante SUNAT.
            $table->unique(['empresa_id', 'entorno', 'tipo_documento', 'serie', 'correlativo'], 'comprobante_numero_unico');
            $table->index(['empresa_id', 'estado']);
            $table->index(['sucursal_id', 'estado']);
        });

        Schema::create('comprobante_detalles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->cascadeOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
            $table->string('codigo', 30)->nullable();
            $table->string('descripcion', 250);
            $table->string('unidad_medida', 5);
            $table->decimal('cantidad', 12, 3);
            $table->decimal('precio_unitario', 12, 2)->comment('Con IGV si está gravado; valor referencial si es gratuito');
            $table->decimal('descuento', 12, 2)->default(0);
            $table->string('tipo_afectacion_igv', 2);
            $table->boolean('impuesto_bolsa')->default(false);
            $table->decimal('mto_valor_venta', 12, 2);
            $table->decimal('mto_igv', 12, 2)->default(0);
            $table->decimal('mto_icbper', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->comment('Importe cobrado de la línea; 0 si es gratuita');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobante_detalles');
        Schema::dropIfExists('comprobantes');
    }
};
