<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Además de boletas y facturas, las solicitudes pueden ser notas y guías.
        Schema::table('whatsapp_solicitudes', function (Blueprint $table): void {
            $table->string('tipo', 20)->default('comprobante')->after('sucursal_id')->comment('comprobante | nota | guia');
            $table->foreignId('guia_remision_id')->nullable()->after('comprobante_id')->constrained('guias_remision')->nullOnDelete();
        });

        // Lo que se dijo por WhatsApp: le da a la IA el contexto de la conversación («esa factura»).
        Schema::create('whatsapp_mensajes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('rol', 10)->comment('usuario | asistente');
            $table->text('texto');
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_mensajes');

        Schema::table('whatsapp_solicitudes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('guia_remision_id');
            $table->dropColumn('tipo');
        });
    }
};
