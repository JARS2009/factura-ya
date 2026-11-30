<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracion_empresa', function (Blueprint $table): void {
            // Por defecto las empresas emiten con su certificado propio.
            $table->string('metodo_emision', 20)->default('certificado');
            $table->string('facturalo_empresa_id', 36)->nullable();
            $table->text('facturalo_token_demo')->nullable();
            $table->text('facturalo_token_produccion')->nullable();
            $table->text('facturalo_webhook_secret_demo')->nullable();
            $table->text('facturalo_webhook_secret_produccion')->nullable();
            $table->string('facturalo_pse_estado', 30)->nullable();
            $table->string('facturalo_pse_mensaje', 500)->nullable();
            $table->date('facturalo_pse_fecha_inicio')->nullable();
            $table->timestamp('facturalo_pse_solicitado_at')->nullable();
        });

        Schema::table('sucursales', function (Blueprint $table): void {
            $table->string('facturalo_establecimiento_id', 36)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sucursales', function (Blueprint $table): void {
            $table->dropColumn('facturalo_establecimiento_id');
        });

        Schema::table('configuracion_empresa', function (Blueprint $table): void {
            $table->dropColumn([
                'metodo_emision',
                'facturalo_empresa_id',
                'facturalo_token_demo',
                'facturalo_token_produccion',
                'facturalo_webhook_secret_demo',
                'facturalo_webhook_secret_produccion',
                'facturalo_pse_estado',
                'facturalo_pse_mensaje',
                'facturalo_pse_fecha_inicio',
                'facturalo_pse_solicitado_at',
            ]);
        });
    }
};
