<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 200);
            $table->string('razon_social', 200)->nullable();
            $table->string('ruc', 20)->unique();
            $table->text('direccion')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('logo')->nullable();
            $table->string('moneda_principal', 3)->default('PEN');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletes();
        });

        Schema::create('configuracion_empresa', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('sol_usuario', 100)->nullable()->comment('Usuario SOL de SUNAT');
            $table->text('sol_clave')->nullable()->comment('Clave SOL de SUNAT (cifrada)');
            $table->text('client_id')->nullable()->comment('Client ID para API SUNAT / SIRE');
            $table->text('client_secret')->nullable()->comment('Client Secret para API SUNAT / SIRE (cifrado)');
            $table->text('client_id_gre')->nullable()->comment('Client ID para API Guía de Remisión Electrónica');
            $table->text('client_secret_gre')->nullable()->comment('Client Secret GRE (cifrado)');
            $table->text('certificado_path')->nullable()->comment('Ruta del certificado digital');
            $table->text('certificado_password')->nullable()->comment('Contraseña del certificado (cifrada)');
            $table->string('tipo_envio', 20)->default('beta')->comment('beta | produccion');
            $table->boolean('fe_activo')->default(true);
            $table->boolean('guia_activo')->default(false);
            $table->string('igv', 10)->default('18.00');
            $table->string('tipo_documento_emisor', 5)->default('6');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracion_empresa');
        Schema::dropIfExists('empresas');
    }
};
