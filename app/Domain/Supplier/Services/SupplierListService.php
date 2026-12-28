<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Services;

use App\Domain\Supplier\Enums\SupplierListItemStatus as Status;
use App\Domain\Supplier\Exceptions\StaleSupplierListException;
use App\Domain\Supplier\Models\Quotation;
use App\Domain\Supplier\Models\Supplier;
use App\Domain\Supplier\Models\SupplierList;
use App\Domain\Supplier\Models\SupplierListItem;
use App\Domain\System\Models\SystemSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compara a lista colada com a última do mesmo fornecedor e guarda o resultado.
 */
class SupplierListService
{
    /** Marca as cotações desta origem; as do WhatsApp usam outro texto e não são tocadas. */
    public const QUOTATION_NOTES = 'Lista colada';

    /** Por quantos dias um item esgotado continua na lista (permite detectar que voltou). */
    private const KEEP_OUT_DAYS = 30;

    private const COLOR_SYNONYMS = [
        'black' => 'preto', 'white' => 'branco', 'blue' => 'azul', 'silver' => 'prata', 'prateado' => 'prata',
        'orange' => 'laranja', 'green' => 'verde', 'pink' => 'rosa', 'purple' => 'roxo', 'red' => 'vermelho',
        'yellow' => 'amarelo', 'gold' => 'dourado', 'gray' => 'cinza', 'grey' => 'cinza', 'midnight' => 'meianoite',
        'starlight' => 'estelar', 'lavender' => 'lavanda', 'desert' => 'deserto',
        'titanium' => 'titanio', 'burgundy' => 'bordo', 'serie' => 'series',
    ];

    private const IGNORED_WORDS = ['iphone', 'apple', 'lacrado', 'novo', 'geracao', 'gen', 'generation', 'com', 'de'];

    public function latest(Supplier $supplier): ?SupplierList
    {
        return $supplier->supplierLists()->with('items')->latest()->latest('id')->first();
    }

    /**
     * Usa o nome já conhecido nos itens reconhecidos, para o produto não mudar
     * de nome a cada lista. O nome lido agora fica em read_as.
     */
    public function adoptKnownNames(?SupplierList $previous, array $parsed): array
    {
        $parsed = array_values($parsed);

        foreach ($this->matchPrevious($previous, $parsed) as $i => $known) {
            $parsed[$i]['read_as'] = $parsed[$i]['name'];
            $parsed[$i]['name'] = $known->name;
            $parsed[$i]['previous_id'] = $known->id;
        }

        return $parsed;
    }

    /**
     * Compara os itens lidos com a última lista.
     *
     * @param  array<int, array>  $parsed  itens no formato de SupplierListAiParser::parse()
     * @return Collection<int, array>
     */
    public function compare(?SupplierList $previous, array $parsed, bool $isPartial): Collection
    {
        $parsed = array_values($parsed);
        $matches = $this->matchPrevious($previous, $parsed);
        $matchedIds = array_map(fn (SupplierListItem $item) => $item->id, $matches);
        $missing = $previous ? $previous->items->whereNotIn('id', $matchedIds) : collect();

        $rows = collect();

        foreach ($parsed as $i => $item) {
            $row = $this->buildRow($item, $matches[$i] ?? null, $previous !== null);
            $existing = $rows->get($row['match_key']);

            // Mesmo produto duas vezes na lista: fica o disponível mais barato
            if ($existing) {
                $row = $this->pickBetter($existing, $row);
                $row['duplicated'] = true;
            }

            $rows->put($row['match_key'], $row);
        }

        foreach ($missing as $item) {
            if ($rows->has($item->match_key)) {
                continue;
            }

            $row = $this->carryOver($item, $isPartial);

            if ($row) {
                $rows->put($item->match_key, $row);
            }
        }

        return $rows->values();
    }

    /**
     * Salva a lista. A comparação é refeita aqui, sem confiar no que veio da tela.
     *
     * @throws StaleSupplierListException se outra lista foi salva depois da conferência
     */
    public function save(
        Supplier $supplier,
        ?string $baseListId,
        array $parsed,
        bool $isPartial,
        string $rawText,
        ?string $userId,
    ): SupplierList {
        return DB::transaction(function () use ($supplier, $baseListId, $parsed, $isPartial, $rawText, $userId) {
            Supplier::whereKey($supplier->id)->lockForUpdate()->first();
            $previous = $this->latest($supplier);

            if ($previous?->id !== $baseListId) {
                throw new StaleSupplierListException();
            }

            $rows = $this->compare($previous, $parsed, $isPartial);

            $list = $supplier->supplierLists()->create([
                'user_id' => $userId,
                'raw_text' => $rawText,
                'is_partial' => $isPartial,
                'exchange_rate' => (float) SystemSetting::get('dollar_rate', '5.38'),
                'counts' => $this->counts($rows),
            ]);

            foreach ($rows as $row) {
                $list->items()->create($row);
            }

            $this->syncQuotations($supplier, $list->created_at);

            return $list;
        });
    }

    /**
     * Apaga a última lista; a anterior volta a ser a atual.
     *
     * @throws StaleSupplierListException se a lista informada não é mais a última
     */
    public function undoLast(Supplier $supplier, string $listId): void
    {
        DB::transaction(function () use ($supplier, $listId) {
            Supplier::whereKey($supplier->id)->lockForUpdate()->first();
            $last = $this->latest($supplier);

            if ($last?->id !== $listId) {
                throw new StaleSupplierListException();
            }

            $date = $last->created_at;
            $last->delete();
            $this->syncQuotations($supplier, $date);
        });
    }

    /**
     * @param  Collection<int, array>  $rows
     * @return array<string, int>
     */
    public function counts(Collection $rows): array
    {
        $counts = array_fill_keys(array_column(Status::cases(), 'value'), 0);

        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }

        $counts['available'] = $rows->where('available', true)->count();

        return $counts;
    }

    public function matchKey(string $name): string
    {
        $text = Str::lower(Str::ascii($name));
        $text = str_replace(['meia-noite', 'meia noite', '+'], ['meianoite', 'meianoite', ' plus '], $text);
        $text = preg_replace('/(\d+)\s*(gb|tb|mm)\b/', '$1$2', $text) ?? $text;
        $text = preg_replace('/[^a-z0-9.]+/', ' ', $text) ?? $text;
        // "S11" = "Series 11"; "2a geracao" / "2nd gen" = "2"
        $text = preg_replace('/\bs(\d{1,2})\b/', 'series $1', $text) ?? $text;
        $text = preg_replace('/\b(\d{1,2})(?:a|o|st|nd|rd|th)\b/', '$1', $text) ?? $text;

        $tokens = [];

        foreach (explode(' ', $text) as $token) {
            $token = trim($token, '.');

            if ($token !== '' && ! in_array($token, self::IGNORED_WORDS, true)) {
                $tokens[] = self::COLOR_SYNONYMS[$token] ?? $token;
            }
        }

        sort($tokens, SORT_STRING);
        $key = implode(' ', array_unique($tokens));

        // Nome sem letras/números aproveitáveis (ex.: só "iPhone")
        return $key !== '' ? mb_substr($key, 0, 255) : 'x' . md5($name);
    }

    /**
     * Trava contra associação errada da IA: capacidade, geração e linha têm que bater.
     */
    private function isSameModel(string $a, string $b): bool
    {
        return $this->modelSignature($a) === $this->modelSignature($b);
    }

    private function modelSignature(string $name): string
    {
        $tokens = explode(' ', $this->matchKey($name));

        $relevant = array_filter($tokens, fn (string $token) => preg_match('/^\d+(gb|tb|mm)$/', $token)
            || preg_match('/^\d{1,2}e?$/', $token)
            || in_array($token, ['pro', 'max', 'plus', 'air', 'mini', 'ultra', 'se', 'swap', 'cpo', 'usado', 'seminovo', 'vitrine'], true));

        return implode(' ', $relevant);
    }

    /**
     * @return array<int, SupplierListItem> índice do item lido => item da lista anterior
     */
    private function matchPrevious(?SupplierList $previous, array $parsed): array
    {
        /** @var Collection<string, SupplierListItem> $pending itens anteriores ainda não encontrados */
        $pending = $previous ? $previous->items->keyBy('id') : collect();
        $matches = [];

        // 1º pela indicação da IA, desde que seja mesmo o mesmo modelo e capacidade
        foreach ($parsed as $i => $item) {
            $candidate = $pending->get($item['previous_id'] ?? '');

            if ($candidate && $this->isSameModel($candidate->name, $item['name'])) {
                $matches[$i] = $candidate;
                $pending->forget($candidate->id);
            }
        }

        // 2º pelo nome normalizado
        foreach ($parsed as $i => $item) {
            if (isset($matches[$i])) {
                continue;
            }

            $key = $this->matchKey($item['name']);
            $candidate = $pending->first(fn (SupplierListItem $p) => $p->match_key === $key);

            if ($candidate) {
                $matches[$i] = $candidate;
                $pending->forget($candidate->id);
            }
        }

        return $matches;
    }

    private function buildRow(array $item, ?SupplierListItem $previous, bool $hasPreviousList): array
    {
        $available = (bool) $item['available'];
        $price = isset($item['price']) ? (float) $item['price'] : null;
        $currency = $item['currency'];
        $previousPrice = $previous?->price !== null ? (float) $previous->price : null;
        $currencyChanged = $previous !== null && $price !== null && $previousPrice !== null
            && $previous->currency !== $currency;

        // Esgotado costuma vir sem preço: mantém o último conhecido
        if ($price === null && $previousPrice !== null) {
            $price = $previousPrice;
            $currency = $previous->currency;
        }

        return [
            'previous_id' => $previous?->id,
            'match_key' => $this->matchKey($item['name']),
            'category' => $item['category'] ?? $previous?->category,
            'name' => $item['name'],
            'price' => $price,
            'currency' => $currency,
            'quantity' => $item['quantity'] ?? null,
            'available' => $available,
            'status' => $this->resolveStatus($available, $price, $previous, $previousPrice, $currencyChanged, $hasPreviousList)->value,
            'previous_price' => $currencyChanged ? null : $previousPrice,
            'last_seen_at' => $available || ! $previous ? now() : $previous->last_seen_at,
            'read_as' => $item['read_as'] ?? null,
            'currency_changed' => $currencyChanged,
            'in_text' => true,
        ];
    }

    private function resolveStatus(
        bool $available,
        ?float $price,
        ?SupplierListItem $previous,
        ?float $previousPrice,
        bool $currencyChanged,
        bool $hasPreviousList,
    ): Status {
        if (! $available) {
            return $previous?->available ? Status::Out : Status::StillOut;
        }

        if (! $previous) {
            return $hasPreviousList ? Status::New : Status::Base;
        }

        if (! $previous->available) {
            return Status::Restocked;
        }

        if ($currencyChanged || $price === null || $previousPrice === null) {
            return Status::Same;
        }

        return match ($price <=> $previousPrice) {
            1 => Status::Up,
            -1 => Status::Down,
            default => Status::Same,
        };
    }

    /**
     * Item da lista anterior que não apareceu no texto novo.
     */
    private function carryOver(SupplierListItem $item, bool $isPartial): ?array
    {
        if (! $item->available && $item->last_seen_at?->lt(now()->subDays(self::KEEP_OUT_DAYS))) {
            return null;
        }

        $available = $item->available && $isPartial;
        $price = $item->price !== null ? (float) $item->price : null;

        return [
            'previous_id' => $item->id,
            'match_key' => $item->match_key,
            'category' => $item->category,
            'name' => $item->name,
            'price' => $price,
            'currency' => $item->currency,
            'quantity' => $available ? $item->quantity : null,
            'available' => $available,
            'status' => match (true) {
                $available => Status::Same->value,
                $item->available => Status::Out->value,
                default => Status::StillOut->value,
            },
            'previous_price' => $price,
            'last_seen_at' => $item->last_seen_at,
            'read_as' => null,
            'currency_changed' => false,
            'in_text' => false,
        ];
    }

    private function pickBetter(array $a, array $b): array
    {
        if ($a['available'] !== $b['available']) {
            return $a['available'] ? $a : $b;
        }

        // Preserva o que está ligado à lista anterior quando os preços empatam
        return ($b['price'] ?? INF) < ($a['price'] ?? INF) ? $b : $a;
    }

    /**
     * Recria as cotações daquele dia a partir da última lista salva nele.
     */
    private function syncQuotations(Supplier $supplier, CarbonInterface $date): void
    {
        Quotation::where('supplier_id', $supplier->id)
            ->where('notes', self::QUOTATION_NOTES)
            ->whereDate('quoted_at', $date->toDateString())
            ->delete();

        $list = $this->latest($supplier);

        if (! $list || ! $list->created_at->isSameDay($date) || ! $list->user_id) {
            return;
        }

        $rate = (float) $list->exchange_rate;

        foreach ($list->items as $item) {
            // Em lista parcial, só entra o que o fornecedor confirmou no próprio dia
            if (! $item->available || $item->price === null || ! $item->last_seen_at?->isSameDay($date)) {
                continue;
            }

            $isUsd = $item->currency === 'USD';

            Quotation::create([
                'supplier_id' => $supplier->id,
                'user_id' => $list->user_id,
                'product_name' => $item->name,
                'unit_price' => $isUsd ? round((float) $item->price * $rate, 2) : $item->price,
                'price_usd' => $isUsd ? $item->price : null,
                'exchange_rate' => $isUsd ? $rate : null,
                'quantity' => $item->quantity ?? 1,
                'unit' => 'un',
                'quoted_at' => $date->toDateString(),
                'category' => $item->category,
                'notes' => self::QUOTATION_NOTES,
            ]);
        }
    }
}
