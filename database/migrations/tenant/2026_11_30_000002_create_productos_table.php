<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 30)->nullable()->index();
            $table->string('nombre', 200)->index();
            $table->text('descripcion')->nullable();
            $table->string('categoria', 100)->nullable()->index();
            $table->string('unidad_medida', 5)->default('NIU')->comment('Catálogo 03 SUNAT');
            $table->string('tipo_afectacion_igv', 2)->default('10')->comment('Catálogo 07 SUNAT');
            $table->decimal('precio_venta', 12, 2)->default(0)->comment('Incluye IGV si está gravado');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
