<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     */
    public function up(): void
    {
        // El broker de Laravel guarda el token cifrado y lo borra al usarlo; la vigencia
        // de 15 minutos se define en config/auth.php.
        Schema::rename('password_reset_tokens', 'tokens_recuperacion');
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::rename('tokens_recuperacion', 'password_reset_tokens');
    }
};
