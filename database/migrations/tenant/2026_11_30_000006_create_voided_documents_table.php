<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voided_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('identifier', 30);
            $table->date('reference_date');
            $table->string('correlativo', 10);
            $table->string('entorno', 20)->default('beta')->comment('beta | produccion');
            $table->string('metodo_emision', 20)->default('certificado')->comment('certificado | pse');
            $table->string('status', 20)->default('pending')->comment('pending | processing | accepted | error');
            $table->string('ticket_sunat', 100)->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->string('cdr_code', 20)->nullable();
            $table->text('cdr_description')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('total_comprobantes')->default(1);
            $table->unsignedInteger('attempts')->default(0);
            $table->string('facturalo_documento_id', 36)->nullable()->index();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['empresa_id', 'entorno', 'identifier'], 'voided_identifier_unico');
            $table->index(['empresa_id', 'status']);
        });

        Schema::create('voided_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('voided_document_id')->constrained('voided_documents')->cascadeOnDelete();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete();
            $table->string('tipo_doc', 2);
            $table->string('serie', 4);
            $table->unsignedInteger('correlativo');
            $table->string('motivo_baja', 255);
            $table->timestampsTz();

            $table->index('comprobante_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voided_details');
        Schema::dropIfExists('voided_documents');
    }
};
