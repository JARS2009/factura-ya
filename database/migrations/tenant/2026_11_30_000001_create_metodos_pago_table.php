<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metodos_pago', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 50);
            $table->string('tipo', 20)->comment('efectivo, tarjeta, billetera_digital, transferencia, otro');
            $table->boolean('requiere_referencia')->default(false);
            $table->boolean('requiere_comprobante_electronico')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletes();
        });

        // Métodos de arranque: cada cliente puede editarlos, desactivarlos o agregar otros.
        foreach ([
            ['Efectivo', 'efectivo', false],
            ['Tarjeta', 'tarjeta', true],
            ['Yape', 'billetera_digital', true],
            ['Plin', 'billetera_digital', true],
            ['Transferencia Bancaria', 'transferencia', true],
        ] as [$nombre, $tipo, $requiereReferencia]) {
            DB::table('metodos_pago')->insert([
                'nombre' => $nombre,
                'tipo' => $tipo,
                'requiere_referencia' => $requiereReferencia,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('metodos_pago');
    }
};
