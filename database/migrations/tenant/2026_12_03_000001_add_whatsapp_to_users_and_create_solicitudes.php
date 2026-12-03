<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('telefono', 20)->nullable()->after('num_doc')->comment('Con código de país, solo dígitos');
            $table->timestamp('whatsapp_conectado_at')->nullable()->after('telefono');
        });

        // Lo que la IA entendió de un mensaje y espera la confirmación del usuario.
        Schema::create('whatsapp_solicitudes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('sucursal_id')->constrained('sucursales');
            $table->string('estado', 20)->default('pendiente')->comment('pendiente | emitida | cancelada | fallida');
            $table->json('datos')->comment('Lo que se emitirá, con su clave de emisión');
            $table->text('resumen');
            $table->foreignId('comprobante_id')->nullable()->constrained('comprobantes')->nullOnDelete();
            $table->timestamp('expira_at');
            $table->timestamps();

            $table->index(['user_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_solicitudes');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['telefono', 'whatsapp_conectado_at']);
        });
    }
};
