<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_lists', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('raw_text');
            $table->boolean('is_partial')->default(false);
            $table->decimal('exchange_rate', 8, 4)->nullable();
            $table->json('counts')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'created_at']);
        });

        // Cada lista é uma foto completa do fornecedor, incluindo os itens esgotados.
        Schema::create('supplier_list_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_list_id')->constrained('supplier_lists')->cascadeOnDelete();
            $table->string('match_key');
            $table->string('category')->nullable();
            $table->string('name');
            $table->decimal('price', 10, 2)->nullable();
            $table->string('currency', 3)->default('BRL');
            $table->unsignedInteger('quantity')->nullable();
            $table->boolean('available')->default(true);
            $table->string('status', 20);
            $table->decimal('previous_price', 10, 2)->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['supplier_list_id', 'match_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_list_items');
        Schema::dropIfExists('supplier_lists');
    }
};
