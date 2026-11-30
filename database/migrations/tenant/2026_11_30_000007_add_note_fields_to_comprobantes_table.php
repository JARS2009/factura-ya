<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comprobantes', function (Blueprint $table): void {
            // Solo en notas de crédito (07) y débito (08): la boleta o factura que modifican.
            $table->foreignId('comprobante_afectado_id')->nullable()->constrained('comprobantes')->restrictOnDelete();
            $table->string('motivo_codigo', 2)->nullable()->comment('Catálogo 09 (crédito) o 10 (débito)');
            $table->string('motivo_descripcion', 250)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('comprobante_afectado_id');
            $table->dropColumn(['motivo_codigo', 'motivo_descripcion']);
        });
    }
};
