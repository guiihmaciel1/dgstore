<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Services;

use App\Domain\Supplier\Models\Supplier;

/**
 * Lê a lista do fornecedor sem IA, com os mesmos leitores usados no WhatsApp.
 * Reserva para quando o Gemini falha: só entende os formatos já conhecidos.
 */
class SupplierListTextParser
{
    /**
     * @return array<int, array> mesmo formato de SupplierListAiParser::parse()
     */
    public function parse(Supplier $supplier, string $rawText): array
    {
        $isUsd = $supplier->isPy()
            || ($supplier->origin === null && ! str_contains($rawText, 'R$') && str_contains($rawText, '$'));

        $results = $isUsd
            ? [(new PyQuotationParser())->parse($rawText), (new PyBlockQuotationParser())->parse($rawText), (new QuotationImportParser())->parse($rawText)]
            : [(new BrQuotationParser())->parse($rawText), (new BrBlockQuotationParser())->parse($rawText)];

        // O leitor certo para o formato é o que reconhece mais itens
        usort($results, fn (array $a, array $b) => count($b) <=> count($a));
        $items = $results[0];

        return array_map(function (array $item) use ($isUsd) {
            $price = (float) ($isUsd ? $item['price_usd'] : $item['unit_price']);

            return [
                'previous_id' => null,
                'category' => ($item['category'] ?? '') !== '' ? mb_substr(mb_strtoupper($item['category']), 0, 100) : null,
                'name' => mb_substr(mb_strtoupper($item['product_name']), 0, 200),
                'price' => $price > 0 ? round($price, 2) : null,
                'currency' => $isUsd ? 'USD' : 'BRL',
                'quantity' => null,
                'available' => (bool) ($item['available'] ?? true),
            ];
        }, $items);
    }
}
