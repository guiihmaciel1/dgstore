<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Services;

use App\Domain\Supplier\Models\Supplier;
use App\Domain\System\Models\SystemSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Procura um produto na lista atual de cada fornecedor, do mais barato ao mais caro.
 */
class SupplierPriceSearch
{
    /** Permite escrever como se fala: "quero 18 pro max bordo 256gb onde está mais barato". */
    private const FILLER_WORDS = [
        'quero', 'queria', 'preciso', 'procuro', 'buscar', 'busca', 'onde', 'esta', 'ta', 'tem', 'quem', 'qual', 'mais', 'menor',
        'barato', 'barata', 'melhor', 'preco', 'valor', 'comprar', 'fornecedor', 'o', 'a', 'os', 'as', 'um', 'uma', 'e',
        'do', 'da', 'no', 'na', 'em', 'para', 'pra', 'por', 'cor', 'mostrar', 'ordem',
    ];

    /** Mudam o modelo: "18 pro" não pode trazer o 18 Pro Max. */
    private const LINE_WORDS = ['pro', 'max', 'plus', 'air', 'mini', 'ultra'];

    private const USED_WORDS = ['seminovo', 'usado', 'swap', 'cpo', 'vitrine'];

    public function __construct(
        private readonly SupplierListService $lists
    ) {}

    /**
     * Novos antes de seminovos; item sem a capacidade informada vai depois dos exatos.
     *
     * @return Collection<int, array>
     */
    public function search(string $query): Collection
    {
        $terms = $this->queryTerms($query);

        if ($terms === []) {
            return collect();
        }

        $rate = (float) SystemSetting::get('dollar_rate', '5.38');
        $suppliers = Supplier::active()
            ->whereHas('supplierLists')
            ->with(['latestList.items' => fn ($q) => $q->where('available', true)->whereNotNull('price')])
            ->get();

        $found = collect();

        foreach ($suppliers as $supplier) {
            foreach ($supplier->latestList->items as $item) {
                $tokens = $this->itemTokens($item->name, (string) $item->category);
                $missing = array_filter($terms, fn (string $term) => ! $this->hasTerm($tokens, $term));
                $noCapacity = $missing !== [] && $this->onlyCapacityUnknown($missing, $tokens);

                if ($missing !== [] && ! $noCapacity) {
                    continue;
                }

                $isUsd = $item->currency === 'USD';
                $price = (float) $item->price;

                $found->push([
                    'id' => $item->id,
                    'supplier' => $supplier->name,
                    'name' => $item->name,
                    'price' => $isUsd ? round($price * $rate * (1 + $supplier->freight_percent), 2) : $price,
                    'price_usd' => $isUsd ? $price : null,
                    'freight_percent' => $isUsd ? round($supplier->freight_percent * 100, 1) : 0,
                    'quantity' => $item->quantity,
                    'used' => array_intersect(self::USED_WORDS, $tokens) !== [],
                    'no_capacity' => $noCapacity,
                    'seen_at' => $item->last_seen_at,
                    'other_line' => array_diff(array_intersect(self::LINE_WORDS, $tokens), $terms) !== [],
                ]);
            }
        }

        // Pediu a geração ("18 pro"): tira as outras linhas, a não ser que só existam elas
        $hasGeneration = array_filter($terms, fn (string $t) => preg_match('/^\d{1,2}e?$/', $t) === 1) !== [];

        if ($hasGeneration && $found->contains('other_line', false)) {
            $found = $found->where('other_line', false);
        }

        return $found
            ->map(fn (array $row) => array_diff_key($row, ['other_line' => true]))
            ->sortBy([['used', 'asc'], ['no_capacity', 'asc'], ['price', 'asc'], ['supplier', 'asc']])
            ->values();
    }

    /** @return array<int, string> */
    private function queryTerms(string $query): array
    {
        $text = Str::lower(Str::ascii($query));
        $text = preg_replace('/\bpro\s*max|\bpromax|\bpm\b/', ' pro max ', $text) ?? $text;
        // "18promax", "18pm", "256 gb"
        $text = preg_replace('/(\d)(pro|plus|air|mini|ultra|pm)/', '$1 $2', $text) ?? $text;
        $text = preg_replace(['/promax/', '/\bpm\b/'], 'pro max', $text) ?? $text;
        $words = array_diff(preg_split('/\s+/', trim($text)) ?: [], self::FILLER_WORDS);

        if ($words === []) {
            return [];
        }

        $text = implode(' ', $words);
        $terms = preg_match('/[a-z0-9]/', $text) ? $this->tokens($text) : [];

        // matchKey ignora "iphone"; aqui ele separa o iPhone 13 do MacBook 13"
        if (preg_match('/\biphones?\b/', $text)) {
            $terms = array_values(array_filter($terms, fn (string $t) => ! str_starts_with($t, 'iphone') && ! preg_match('/^x[0-9a-f]{32}$/', $t)));
            $terms[] = 'iphone';
        }

        return $terms;
    }

    /** @return array<int, string> */
    private function itemTokens(string $name, string $category): array
    {
        $tokens = $this->tokens($name);

        if (preg_match('/iphone/i', $name . ' ' . $category)) {
            $tokens[] = 'iphone';
        }

        return $tokens;
    }

    /** @return array<int, string> */
    private function tokens(string $text): array
    {
        return explode(' ', $this->lists->matchKey(preg_replace('/\bmac\s+book\b/i', 'macbook', $text) ?? $text));
    }

    private function hasTerm(array $tokens, string $term): bool
    {
        foreach ($tokens as $token) {
            if ($token === $term
                || (ctype_digit($term) && preg_match('/^' . $term . '(gb|tb|mm)$/', $token))
                // Palavra pela metade enquanto digita: "bord"
                || (strlen($term) >= 3 && ctype_alpha($term) && str_starts_with($token, $term))) {
                return true;
            }
        }

        return false;
    }

    /** O fornecedor não escreveu a capacidade: pode ser o produto, mas precisa confirmar. */
    private function onlyCapacityUnknown(array $missing, array $tokens): bool
    {
        $isCapacity = fn (string $t) => preg_match('/^(\d+(gb|tb)|64|128|256|512)$/', $t) === 1;

        return array_filter($missing, fn (string $t) => ! $isCapacity($t)) === []
            && array_filter($tokens, $isCapacity) === [];
    }
}
