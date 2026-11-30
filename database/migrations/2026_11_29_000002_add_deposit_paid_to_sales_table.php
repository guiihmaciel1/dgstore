<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal pago na reserva e abatido na venda como pagamento já recebido.
 * O valor já entrou no financeiro quando foi pago na reserva.
 * Apenas adiciona uma coluna com padrão 0; não altera dados existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('deposit_paid', 10, 2)->default(0)->after('card_payment');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('deposit_paid');
        });
    }
};
