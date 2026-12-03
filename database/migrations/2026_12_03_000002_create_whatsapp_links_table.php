<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Qué usuario de qué cliente escribe desde cada número de WhatsApp. Es central porque el
     * mensaje llega sin tenant: con el número se sabe a qué base de datos entrar.
     */
    public function up(): void
    {
        Schema::create('whatsapp_links', function (Blueprint $table): void {
            $table->id();
            $table->string('telefono', 20)->unique()->comment('Con código de país, solo dígitos');
            $table->string('tenant_id');
            $table->unsignedBigInteger('user_id')->comment('Usuario en la base del tenant');
            $table->timestamp('conectado_at')->nullable()->comment('Null: esperando que responda SI');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_links');
    }
};
