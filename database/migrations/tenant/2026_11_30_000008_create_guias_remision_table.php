<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guias_remision', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('series')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('comprobante_id')->nullable()->constrained('comprobantes')->restrictOnDelete();
            $table->uuid('clave_emision')->unique();

            $table->string('serie', 4);
            $table->unsignedInteger('correlativo');
            $table->dateTime('fecha_emision');
            $table->date('fecha_traslado');
            $table->string('destinatario_tipo_documento', 2);
            $table->string('destinatario_numero_documento', 20);
            $table->string('destinatario_nombre', 250);
            $table->string('motivo_traslado', 2)->comment('Catálogo 20 SUNAT');
            $table->string('modalidad', 2)->comment('01 transporte público, 02 privado');
            $table->decimal('peso_total', 12, 3);
            $table->json('datos_emision');

            $table->string('metodo_emision', 20)->comment('certificado | pse');
            $table->string('entorno', 20)->comment('beta | produccion');
            $table->string('estado', 20)->default('pendiente')->comment('pendiente | aceptado | rechazado');
            $table->string('nombre_archivo', 60);
            $table->string('ticket', 100)->nullable();
            $table->string('sunat_codigo', 20)->nullable();
            $table->text('sunat_mensaje')->nullable();
            $table->json('sunat_notas')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->string('hash', 100)->nullable();
            $table->text('contenido_qr')->nullable();
            $table->string('facturalo_documento_id', 36)->nullable()->index();
            $table->timestampTz('enviando_desde')->nullable();
            $table->timestampTz('respondido_at')->nullable();
            $table->timestampsTz();

            $table->unique(['empresa_id', 'entorno', 'serie', 'correlativo'], 'guia_numero_unico');
            $table->index(['sucursal_id', 'estado']);
            $table->index(['empresa_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guias_remision');
    }
};
