<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->boolean('impuesto_bolsa')->default(false)->comment('Bolsa plástica: paga ICBPER');
            $table->string('codigo_detraccion', 3)->nullable()->comment('Catálogo 54 SUNAT');
        });

        Schema::table('configuracion_empresa', function (Blueprint $table): void {
            $table->string('cuenta_detraccion', 30)->nullable()->comment('Cuenta de detracciones del Banco de la Nación');
        });
    }

    public function down(): void
    {
        Schema::table('configuracion_empresa', function (Blueprint $table): void {
            $table->dropColumn('cuenta_detraccion');
        });

        Schema::table('productos', function (Blueprint $table): void {
            $table->dropColumn(['impuesto_bolsa', 'codigo_detraccion']);
        });
    }
};
