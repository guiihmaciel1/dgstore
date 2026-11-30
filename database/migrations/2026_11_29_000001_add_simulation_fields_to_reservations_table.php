<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guarda na reserva a simulação feita para o cliente (trade-in e condição de
 * pagamento) e, opcionalmente, a simulação salva no Simulador que a originou.
 * Apenas adiciona colunas opcionais; não altera dados existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignUlid('negotiation_snapshot_id')->nullable()->after('notes')
                ->constrained('negotiation_snapshots')->nullOnDelete();
            $table->string('trade_in_model')->nullable()->after('negotiation_snapshot_id');
            $table->string('trade_in_storage', 50)->nullable()->after('trade_in_model');
            $table->string('trade_in_color', 100)->nullable()->after('trade_in_storage');
            $table->unsignedTinyInteger('trade_in_battery')->nullable()->after('trade_in_color');
            $table->decimal('trade_in_value', 10, 2)->nullable()->after('trade_in_battery');
            $table->text('payment_simulation')->nullable()->after('trade_in_value');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('negotiation_snapshot_id');
            $table->dropColumn([
                'trade_in_model',
                'trade_in_storage',
                'trade_in_color',
                'trade_in_battery',
                'trade_in_value',
                'payment_simulation',
            ]);
        });
    }
};
