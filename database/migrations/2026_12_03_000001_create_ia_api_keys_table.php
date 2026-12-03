<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Claves de IA de la plataforma (tabla central, se administran en el panel).
     * Se usan en orden de prioridad: si una se agota o falla, se pasa a la siguiente.
     */
    public function up(): void
    {
        Schema::create('ia_api_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 100);
            $table->string('proveedor', 30)->default('gemini')->comment('gemini | openai (compatible: Groq, Mistral, OpenRouter...)');
            $table->string('base_url', 255)->nullable()->comment('Solo proveedores compatibles con OpenAI');
            $table->string('modelo', 100);
            $table->text('api_key')->comment('Cifrada');
            $table->unsignedSmallInteger('prioridad')->default(1);
            $table->boolean('activo')->default(true);
            $table->timestamp('agotada_hasta')->nullable()->comment('Se salta hasta esta hora (límite alcanzado)');
            $table->date('uso_fecha')->nullable();
            $table->unsignedInteger('consultas_hoy')->default(0);
            $table->unsignedBigInteger('tokens_hoy')->default(0);
            $table->unsignedBigInteger('consultas_total')->default(0);
            $table->unsignedBigInteger('tokens_total')->default(0);
            $table->timestamp('ultimo_uso_at')->nullable();
            $table->text('ultimo_error')->nullable();
            $table->timestamp('ultimo_error_at')->nullable();
            $table->timestamps();

            $table->index(['activo', 'prioridad']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_api_keys');
    }
};
