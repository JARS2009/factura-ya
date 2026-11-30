<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contador de comprobantes que descuentan de la bolsa. Una sola fila, en la base del cliente
     * para que se revierta junto con la emisión si esta falla.
     */
    public function up(): void
    {
        Schema::create('document_usage', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('used')->default(0);
        });

        DB::table('document_usage')->insert(['used' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('document_usage');
    }
};
