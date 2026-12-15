<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial de precios construido por el propio sistema.
     */
    public function up(): void
    {
        Schema::create('price_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cryptocurrency_id')->constrained()->cascadeOnDelete();
            $table->decimal('price_usd', 30, 12);
            $table->decimal('percent_change_1h', 16, 6)->nullable();
            $table->decimal('percent_change_24h', 16, 6)->nullable();
            $table->decimal('percent_change_7d', 16, 6)->nullable();
            $table->decimal('volume_24h', 32, 2)->nullable();
            $table->decimal('market_cap', 32, 2)->nullable();
            $table->dateTime('quoted_at')->comment('last_updated de CoinMarketCap, en UTC');
            $table->string('source', 10)->default('snapshot');
            $table->timestamp('created_at')->nullable();

            // Idempotencia (upsert) y consulta por rango: WHERE cryptocurrency_id = ? AND quoted_at BETWEEN ? AND ?
            $table->unique(['cryptocurrency_id', 'quoted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_snapshots');
    }
};
