<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sucursales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 10);
            $table->string('nombre');
            $table->text('direccion')->nullable();
            $table->string('ubigeo', 6)->nullable();
            $table->string('departamento', 100)->nullable();
            $table->string('provincia', 100)->nullable();
            $table->string('distrito', 100)->nullable();
            $table->string('urbanizacion', 100)->nullable();
            $table->string('cod_local', 4)->default('0000');
            $table->string('telefono', 20)->nullable();
            $table->string('email', 100)->nullable();
            $table->boolean('es_principal')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletes();

            // El código de establecimiento SUNAT solo es único dentro de cada empresa.
            $table->unique(['empresa_id', 'codigo'], 'sucursales_empresa_codigo_unique');
        });

        Schema::create('empresa_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampsTz();

            $table->unique(['empresa_id', 'user_id']);
        });

        Schema::create('sucursal_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampsTz();

            $table->unique(['sucursal_id', 'user_id']);
        });

        Schema::create('series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->string('tipo_documento', 50)->comment('BOLETA, FACTURA, NOTA_VENTA');
            $table->string('codigo_serie', 10)->comment('Código de serie: B001, F001, NV01');
            $table->unsignedInteger('numero_actual')->default(1)->comment('Número correlativo actual');
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->boolean('imprimir_automatico')->default(true);
            $table->timestamps();

            $table->unique(['sucursal_id', 'tipo_documento', 'codigo_serie'], 'serie_unica');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
        Schema::dropIfExists('sucursal_user');
        Schema::dropIfExists('empresa_user');
        Schema::dropIfExists('sucursales');
    }
};
