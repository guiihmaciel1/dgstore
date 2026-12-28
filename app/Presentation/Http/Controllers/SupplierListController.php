<?php

declare(strict_types=1);

namespace App\Presentation\Http\Controllers;

use App\Domain\Supplier\Exceptions\StaleSupplierListException;
use App\Domain\Supplier\Models\Supplier;
use App\Domain\Supplier\Models\SupplierList;
use App\Domain\Supplier\Services\SupplierListAiParser;
use App\Domain\Supplier\Services\SupplierListService;
use App\Domain\Supplier\Services\SupplierListTextParser;
use App\Domain\Supplier\Services\SupplierPriceSearch;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aba "Lista Fornecedores" do Marketing.
 */
class SupplierListController extends Controller
{
    private const HISTORY_LIMIT = 15;

    public function __construct(
        private readonly SupplierListService $lists,
        private readonly SupplierListAiParser $parser,
        private readonly SupplierListTextParser $textParser,
    ) {}

    public function suppliers(): JsonResponse
    {
        $suppliers = Supplier::active()
            ->withMax('supplierLists', 'created_at')
            ->orderBy('name')
            ->get();

        return response()->json($suppliers->map(fn (Supplier $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'origin' => $s->origin?->value,
            'last_list_at' => $s->supplier_lists_max_created_at,
        ]));
    }

    /**
     * Onde o produto está mais barato, entre as listas atuais.
     */
    public function search(Request $request, SupplierPriceSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:150']]);

        return response()->json($search->search($data['q']));
    }

    public function show(Supplier $supplier): JsonResponse
    {
        $latest = $this->lists->latest($supplier);

        $history = $supplier->supplierLists()
            ->select(['id', 'supplier_id', 'user_id', 'is_partial', 'counts', 'created_at'])
            ->with('user:id,name')
            ->latest()->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        return response()->json([
            'latest' => $latest ? $this->listPayload($latest) : null,
            'history' => $history->map(fn (SupplierList $list) => $this->listSummary($list)),
        ]);
    }

    public function showList(SupplierList $list): JsonResponse
    {
        return response()->json($this->listPayload($list->load(['items', 'user'])));
    }

    /**
     * Lê o texto com a IA e compara com a última lista, sem gravar.
     */
    public function preview(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $request->validate([
            'raw_text' => ['required', 'string', 'min:10', 'max:60000'],
            'is_partial' => ['required', 'boolean'],
        ], [
            'raw_text.required' => 'Cole a lista do fornecedor.',
            'raw_text.min' => 'O texto é curto demais para ser uma lista.',
            'raw_text.max' => 'O texto é longo demais. Divida em partes e marque "lista parcial".',
        ]);

        // A leitura pode levar mais que o limite padrão do PHP
        set_time_limit(120);

        $latest = $this->lists->latest($supplier);
        $notice = null;
        $parsed = $this->parser->isAvailable()
            ? $this->parser->parse($supplier, $data['raw_text'], $latest?->items ?? collect())
            : null;

        // Gemini fora do ar ou sem cota: tenta os leitores de formato fixo
        if ($parsed === null) {
            $error = $this->parser->getLastError();
            $parsed = $this->textParser->parse($supplier, $data['raw_text']);

            if ($parsed === []) {
                return response()->json(['message' => $error], 502);
            }

            $notice = 'O Gemini não respondeu, então a lista foi lida sem IA. Confira se não faltou nenhum item.';
        }

        if ($parsed === []) {
            return response()->json(['message' => 'Nenhum produto encontrado no texto.'], 422);
        }

        $parsed = $this->lists->adoptKnownNames($latest, $parsed);

        return $this->comparison($latest, $parsed, (bool) $data['is_partial'], $notice);
    }

    /**
     * Refaz a comparação depois de uma correção na conferência (sem IA).
     */
    public function compare(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $this->validateItems($request);
        $latest = $this->lists->latest($supplier);

        if ($latest?->id !== ($data['base_list_id'] ?? null)) {
            return response()->json(['message' => (new StaleSupplierListException())->getMessage()], 409);
        }

        return $this->comparison($latest, $data['items'], (bool) $data['is_partial']);
    }

    public function store(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $this->validateItems($request, [
            'raw_text' => ['required', 'string', 'max:60000'],
        ]);

        try {
            $this->lists->save(
                $supplier,
                $data['base_list_id'] ?? null,
                $data['items'],
                (bool) $data['is_partial'],
                $data['raw_text'],
                (string) $request->user()->id,
            );
        } catch (StaleSupplierListException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return $this->show($supplier);
    }

    public function destroy(SupplierList $list): JsonResponse
    {
        $supplier = $list->supplier;

        try {
            $this->lists->undoLast($supplier, $list->id);
        } catch (StaleSupplierListException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return $this->show($supplier);
    }

    private function validateItems(Request $request, array $extraRules = []): array
    {
        return $request->validate([
            'base_list_id' => ['nullable', 'string'],
            'is_partial' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:1500'],
            'items.*.previous_id' => ['nullable', 'string'],
            'items.*.read_as' => ['nullable', 'string', 'max:200'],
            'items.*.name' => ['required', 'string', 'max:200'],
            'items.*.category' => ['nullable', 'string', 'max:100'],
            'items.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'items.*.currency' => ['required', 'in:BRL,USD'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'items.*.available' => ['required', 'boolean'],
            ...$extraRules,
        ], [
            'items.required' => 'A lista precisa ter pelo menos um item.',
            'items.*.name.required' => 'Há um item sem nome.',
            'items.*.price.*' => 'Há um item com preço inválido.',
        ]);
    }

    private function comparison(?SupplierList $latest, array $parsed, bool $isPartial, ?string $notice = null): JsonResponse
    {
        $rows = $this->lists->compare($latest, $parsed, $isPartial);

        return response()->json([
            'base_list_id' => $latest?->id,
            'notice' => $notice,
            'rows' => $rows,
            'counts' => $this->lists->counts($rows),
            'previous_available' => $latest ? $latest->items->where('available', true)->count() : 0,
        ]);
    }

    private function listPayload(SupplierList $list): array
    {
        return [
            ...$this->listSummary($list),
            'raw_text' => $list->raw_text,
            'rows' => $list->items->map(fn ($item) => [
                'id' => $item->id,
                'category' => $item->category,
                'name' => $item->name,
                'price' => $item->price !== null ? (float) $item->price : null,
                'currency' => $item->currency,
                'quantity' => $item->quantity,
                'available' => $item->available,
                'status' => $item->status->value,
                'previous_price' => $item->previous_price !== null ? (float) $item->previous_price : null,
                'last_seen_at' => $item->last_seen_at,
            ])->values(),
        ];
    }

    private function listSummary(SupplierList $list): array
    {
        return [
            'id' => $list->id,
            'created_at' => $list->created_at,
            'user' => $list->user?->name,
            'is_partial' => $list->is_partial,
            'counts' => $list->counts,
        ];
    }
}
