<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Vacío = sin límite: los clientes que ya existían siguen funcionando. */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->date('expires_at')->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_companies')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['expires_at', 'max_users', 'max_companies']);
        });
    }
};
