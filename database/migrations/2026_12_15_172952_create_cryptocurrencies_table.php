<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo local de monedas, sincronizado desde /v1/cryptocurrency/map.
     */
    public function up(): void
    {
        Schema::create('cryptocurrencies', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('cmc_id')->unique()->comment('Id de CoinMarketCap (el símbolo no es único)');
            $table->string('name', 150)->index();
            $table->string('symbol', 30)->index();
            $table->string('slug', 150);
            $table->unsignedInteger('cmc_rank')->nullable()->index();
            $table->string('logo_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cryptocurrencies');
    }
};
