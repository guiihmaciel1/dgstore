<?php

declare(strict_types=1);

namespace App\Presentation\Http\Controllers;

use App\Domain\ConsignmentStock\Config\StandardColors;
use App\Domain\ConsignmentStock\Enums\ConsignmentMovementType;
use App\Domain\ConsignmentStock\Enums\ConsignmentStatus;
use App\Domain\ConsignmentStock\Models\ConsignmentStockItem;
use App\Domain\ConsignmentStock\Models\ConsignmentStockMovement;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Services\ProductService;
use App\Domain\Stock\Services\StockService;
use Illuminate\Support\Facades\DB;
use App\Domain\ConsignmentStock\Services\ConsignmentExchangeService;
use App\Domain\ConsignmentStock\Services\ConsignmentStockService;
use App\Domain\ConsignmentStock\Services\ProductCatalogService;
use App\Domain\Supplier\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConsignmentStockController extends Controller
{
    public function __construct(
        private readonly ConsignmentStockService $service,
        private readonly ProductCatalogService $catalogService,
        private readonly ConsignmentExchangeService $exchangeService,
    ) {}

    public function index(Request $request): View
    {
        $viewMode = $request->get('view_mode', 'summary');
        $statusFilter = $request->get('status', 'available');
        $suppliers = Supplier::active()->orderBy('name')->get();

        if ($viewMode === 'summary') {
            $items = $this->buildSummaryQuery($request, $statusFilter);
        } else {
            $items = $this->buildDetailQuery($request, $statusFilter);
        }

        $soldMovements = ConsignmentStockMovement::where('type', ConsignmentMovementType::Out);

        $stats = [
            'available' => ConsignmentStockItem::available()->sum('available_quantity'),
            'available_value' => ConsignmentStockItem::available()->sum(DB::raw('available_quantity * supplier_cost')),
            'sold' => (clone $soldMovements)->sum('quantity'),
            'sold_value' => (float) (clone $soldMovements)
                ->join('consignment_stock_items', 'consignment_stock_movements.consignment_item_id', '=', 'consignment_stock_items.id')
                ->selectRaw('COALESCE(SUM(consignment_stock_movements.quantity * consignment_stock_items.supplier_cost), 0) as total')
                ->value('total'),
        ];

        return view('stock.consignment.index', [
            'items' => $items,
            'suppliers' => $suppliers,
            'stats' => $stats,
            'viewMode' => $viewMode,
            'filters' => array_merge($request->only(['supplier_id', 'search']), [
                'status' => $statusFilter,
                'view_mode' => $viewMode,
            ]),
        ]);
    }

    private function buildSummaryQuery(Request $request, string $statusFilter)
    {
        $query = ConsignmentStockItem::query()
            ->selectRaw('
                name, storage, color, `condition`, supplier_id,
                COUNT(*) as total_items,
                SUM(quantity) as total_quantity,
                SUM(available_quantity) as total_available,
                ROUND(SUM(supplier_cost * quantity) / SUM(quantity), 2) as avg_cost,
                MIN(supplier_cost) as min_cost,
                MAX(supplier_cost) as max_cost,
                MAX(received_at) as last_received
            ')
            ->groupBy('name', 'storage', 'color', 'condition', 'supplier_id');

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('color', 'like', "%{$search}%");
            });
        }

        $results = $query->orderByDesc('last_received')->paginate(30)->withQueryString();

        $supplierIds = $results->pluck('supplier_id')->unique()->filter();
        $supplierNames = Supplier::whereIn('id', $supplierIds)->pluck('name', 'id');

        $results->getCollection()->transform(function ($item) use ($supplierNames) {
            $item->supplier_name = $supplierNames[$item->supplier_id] ?? 'Desconhecido';
            return $item;
        });

        return $results;
    }

    private function buildDetailQuery(Request $request, string $statusFilter)
    {
        $query = ConsignmentStockItem::with('supplier', 'batch');

        if ($request->filled('supplier_id')) {
            $query->bySupplier($request->supplier_id);
        }

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('group_filter')) {
            $this->applyGroupFilter($query, $request->group_filter);
        }

        return $query->orderByDesc('received_at')->paginate(30)->withQueryString();
    }

    private function applyGroupFilter($query, string $groupFilter): void
    {
        $parts = json_decode(base64_decode($groupFilter), true);

        if (!$parts || !is_array($parts)) {
            return;
        }

        if (!empty($parts['name'])) {
            $query->where('name', $parts['name']);
        }

        if (array_key_exists('storage', $parts)) {
            $parts['storage']
                ? $query->where('storage', $parts['storage'])
                : $query->whereNull('storage');
        }

        if (array_key_exists('color', $parts)) {
            $parts['color']
                ? $query->where('color', $parts['color'])
                : $query->whereNull('color');
        }

        if (array_key_exists('condition', $parts)) {
            $query->where('condition', $parts['condition']);
        }
    }

    public function create(): View
    {
        $suppliers = Supplier::active()->orderBy('name')->get();

        return view('stock.consignment.create', [
            'suppliers' => $suppliers,
        ]);
    }

    public function store(Request $request): RedirectResponse|View
    {
        $validated = $this->validateEntryData($request);

        $divergentItems = $this->service->detectPriceDivergence($validated);

        if ($divergentItems->isNotEmpty()) {
            $suppliers = Supplier::active()->orderBy('name')->get();
            $selectedSupplier = Supplier::find($validated['supplier_id']);

            return view('stock.consignment.confirm-entry', [
                'formData' => $validated,
                'divergentItems' => $divergentItems,
                'suppliers' => $suppliers,
                'selectedSupplier' => $selectedSupplier,
            ]);
        }

        $this->service->registerEntry($validated, auth()->id());

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', 'Entrada de estoque consignado registrada com sucesso!');
    }

    public function storeConfirmed(Request $request): RedirectResponse
    {
        $validated = $this->validateEntryData($request);

        $updatePrices = $request->boolean('update_prices');
        $reason = $request->input('price_update_reason', '');

        $item = $this->service->registerEntry($validated, auth()->id());

        if ($updatePrices && $item->batch) {
            $divergentItems = $this->service->detectPriceDivergence(array_merge($validated, [
                'supplier_cost' => $validated['supplier_cost'],
            ]));

            $itemsToUpdate = $divergentItems->where('id', '!=', $item->id);

            if ($itemsToUpdate->isNotEmpty()) {
                $this->service->updatePricesFromBatch(
                    $item->batch,
                    $itemsToUpdate,
                    $reason ?: 'Atualização de preço por novo lote ' . $item->batch->batch_code,
                    auth()->id(),
                );
            }
        }

        $message = 'Entrada de estoque consignado registrada com sucesso!';
        if ($updatePrices) {
            $message .= ' Preços anteriores foram atualizados.';
        }

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', $message);
    }

    public function edit(ConsignmentStockItem $item): View
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $priceHistory = $this->service->getPriceHistoryForItem($item->id);

        return view('stock.consignment.edit', [
            'item' => $item->load('batch'),
            'suppliers' => $suppliers,
            'priceHistory' => $priceHistory,
        ]);
    }

    public function update(Request $request, ConsignmentStockItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', 'in:new,used'],
            'battery_health' => ['nullable', 'integer', 'min:0', 'max:100'],
            'has_box' => ['nullable'],
            'has_cable' => ['nullable'],
            'imei' => ['nullable', 'string', 'max:50', 'unique:consignment_stock_items,imei,' . $item->id],
            'imei2' => ['nullable', 'string', 'max:20'],
            'serial_number' => ['nullable', 'string', 'max:30'],
            'model_number' => ['nullable', 'string', 'max:20'],
            'part_number' => ['nullable', 'string', 'max:30'],
            'supplier_cost' => ['required', 'numeric', 'min:0'],
            'suggested_price' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'received_at' => ['nullable', 'date'],
        ]);

        $validated['has_box'] = $request->boolean('has_box');
        $validated['has_cable'] = $request->boolean('has_cable');

        if ($validated['condition'] === 'new') {
            $validated['battery_health'] = null;
            $validated['has_box'] = false;
            $validated['has_cable'] = false;
        }

        $oldQuantity = $item->quantity;
        $newQuantity = (int) $validated['quantity'];
        $quantityDiff = $newQuantity - $oldQuantity;

        $item->update(array_merge($validated, [
            'available_quantity' => max(0, $item->available_quantity + $quantityDiff),
        ]));

        if ($request->boolean('embed')) {
            return redirect()
                ->route('stock.consignment.edit', [$item, 'embed' => 1])
                ->with('embed_saved', [
                    'morph_type' => ConsignmentStockItem::class,
                    'id' => $item->id,
                    'name' => $item->name,
                    'model' => $item->model,
                    'storage' => $item->storage,
                    'color' => $item->color,
                    'condition' => $item->condition?->value ?? 'new',
                    'stock' => $item->available_quantity,
                ]);
        }

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', 'Item consignado atualizado com sucesso!');
    }

    public function returnItem(Request $request, ConsignmentStockItem $item): RedirectResponse
    {
        if (!$item->isAvailable()) {
            return redirect()->back()->with('error', 'Este item não está disponível para devolução.');
        }

        $this->service->registerReturn($item, auth()->id(), $request->input('reason'));

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', 'Item devolvido ao fornecedor com sucesso!');
    }

    public function search(Request $request): JsonResponse
    {
        $term = $request->get('q', '');

        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $items = $this->service->searchAvailable($term);

        return response()->json(
            $items->map(fn (ConsignmentStockItem $item) => [
                'id' => $item->id,
                'name' => $item->full_name,
                'imei' => $item->imei,
                'supplier_cost' => (float) $item->supplier_cost,
                'suggested_price' => $item->suggested_price ? (float) $item->suggested_price : null,
                'supplier_name' => $item->supplier->name,
                'available_quantity' => $item->available_quantity,
                'batch_code' => $item->batch?->batch_code,
                'is_consignment' => true,
                'consignment_item_id' => $item->id,
            ])
        );
    }

    public function report(Request $request): View
    {
        $supplierId = $request->get('supplier_id');
        $dateFrom = $request->get('date_from', now()->startOfMonth()->toDateString());
        $dateTo = $request->get('date_to', now()->toDateString());

        $suppliers = Supplier::active()->orderBy('name')->get();

        $available = $supplierId
            ? $this->service->getAvailableBySupplier($supplierId)
            : collect();

        $sold = $supplierId
            ? $this->service->getSoldBySupplier($supplierId, $dateFrom, $dateTo)
            : collect();

        $selectedSupplier = $supplierId ? Supplier::find($supplierId) : null;

        return view('stock.consignment.report', [
            'suppliers' => $suppliers,
            'available' => $available,
            'sold' => $sold,
            'selectedSupplier' => $selectedSupplier,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    private function validateEntryData(Request $request): array
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', 'in:new,used'],
            'battery_health' => ['nullable', 'integer', 'min:0', 'max:100'],
            'has_box' => ['nullable'],
            'has_cable' => ['nullable'],
            'imei' => ['nullable', 'string', 'max:50', 'unique:consignment_stock_items,imei'],
            'supplier_cost' => ['required', 'numeric', 'min:0'],
            'suggested_price' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'received_at' => ['nullable', 'date'],
        ]);

        $validated['has_box'] = $request->boolean('has_box');
        $validated['has_cable'] = $request->boolean('has_cable');

        if ($validated['condition'] === 'new') {
            $validated['battery_health'] = null;
            $validated['has_box'] = false;
            $validated['has_cable'] = false;
        }

        return $validated;
    }

    // ───────────────────────────────────────────────────────────
    //  Entrada Inteligente em Lote (multi-IMEI)
    // ───────────────────────────────────────────────────────────

    public function batchCreate(): View
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $defaultSupplierId = $suppliers->count() === 1 ? $suppliers->first()->id : null;

        return view('stock.consignment.batch-create', [
            'suppliers' => $suppliers,
            'defaultSupplierId' => $defaultSupplierId,
        ]);
    }

    public function batchStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:50'],
            'condition' => ['required', 'in:new,used'],
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'units' => ['required', 'array', 'min:1'],
            'units.*.color' => ['nullable', 'string', 'max:100'],
            'units.*.imei' => ['nullable', 'string', 'max:50'],
            'units.*.serial_number' => ['nullable', 'string', 'max:100'],
            'units.*.supplier_cost' => ['required', 'numeric', 'min:0'],
            'units.*.suggested_price' => ['nullable', 'numeric', 'min:0'],
            'units.*.battery_health' => ['nullable', 'integer', 'min:0', 'max:100'],
            'units.*.has_box' => ['nullable'],
            'units.*.has_cable' => ['nullable'],
            'units.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $units = $this->normalizeUnits($validated['units'], $validated['condition']);
        $this->ensureUniqueImeis($units);
        $this->validateStandardColors($units, $validated['name']);

        $batchData = collect($validated)->except('units')->toArray();
        $batch = $this->service->registerBatchEntry($batchData, $units, auth()->id());

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', "Lote {$batch->batch_code} cadastrado com sucesso! {$batch->items->count()} unidade(s).");
    }

    public function productCatalog(Request $request): JsonResponse
    {
        $term = (string) $request->get('q', '');
        $limit = (int) $request->get('limit', 20);

        $results = $this->catalogService->searchByTerm($term, $limit);

        return response()->json($results);
    }

    public function validateImei(Request $request): JsonResponse
    {
        $imei = $request->get('imei');
        $serialNumber = $request->get('serial_number');
        $excludeId = $request->get('exclude_id');

        $exists = $this->service->imeiOrSerialExists(
            imei: $imei ? trim($imei) : null,
            serialNumber: $serialNumber ? trim($serialNumber) : null,
            excludeItemId: $excludeId ? (string) $excludeId : null,
        );

        return response()->json([
            'available' => !$exists,
            'message' => $exists ? 'Este IMEI/Serial ja esta cadastrado no estoque consignado.' : 'Disponivel.',
        ]);
    }

    /**
     * Normaliza os booleans de cada unidade e zera bateria/caixa/cabo se for novo.
     */
    private function normalizeUnits(array $units, string $condition): array
    {
        $normalized = [];

        foreach ($units as $unit) {
            $imei = isset($unit['imei']) ? trim((string) $unit['imei']) : null;
            $serial = isset($unit['serial_number']) ? trim((string) $unit['serial_number']) : null;

            $normalized[] = [
                'color' => isset($unit['color']) ? trim((string) $unit['color']) : null,
                'imei' => $imei !== '' ? $imei : null,
                'serial_number' => $serial !== '' ? $serial : null,
                'supplier_cost' => isset($unit['supplier_cost']) ? (float) $unit['supplier_cost'] : 0,
                'suggested_price' => isset($unit['suggested_price']) ? (float) $unit['suggested_price'] : null,
                'battery_health' => $condition === 'used' ? ($unit['battery_health'] ?? null) : null,
                'has_box' => $condition === 'used' ? !empty($unit['has_box']) : false,
                'has_cable' => $condition === 'used' ? !empty($unit['has_cable']) : false,
                'notes' => isset($unit['notes']) ? trim((string) $unit['notes']) : null,
            ];
        }

        return $normalized;
    }

    /**
     * Garante que IMEIs/Seriais nao se repetem no lote nem no banco.
     *
     * @throws ValidationException
     */
    private function ensureUniqueImeis(array $units): void
    {
        $imeis = array_filter(array_column($units, 'imei'));
        $serials = array_filter(array_column($units, 'serial_number'));

        if (count($imeis) !== count(array_unique($imeis))) {
            throw ValidationException::withMessages([
                'units' => 'Existem IMEIs duplicados no lote.',
            ]);
        }

        if (count($serials) !== count(array_unique($serials))) {
            throw ValidationException::withMessages([
                'units' => 'Existem Seriais duplicados no lote.',
            ]);
        }

        foreach ($units as $idx => $unit) {
            if ($this->service->imeiOrSerialExists($unit['imei'], $unit['serial_number'])) {
                throw ValidationException::withMessages([
                    "units.{$idx}.imei" => 'Este IMEI/Serial ja existe no estoque consignado.',
                ]);
            }
        }
    }

    // ───────────────────────────────────────────────────────────
    //  Sistema de Troca com outros lojistas
    // ───────────────────────────────────────────────────────────

    public function exchangeForm(ConsignmentStockItem $item): View
    {
        if (!$item->isAvailable()) {
            abort(403, 'Apenas itens disponiveis podem ser trocados.');
        }

        $item->load('supplier', 'batch', 'exchanges.user');

        return view('stock.consignment.exchange', [
            'item' => $item,
        ]);
    }

    public function exchangeStore(Request $request, ConsignmentStockItem $item): RedirectResponse
    {
        if (!$item->isAvailable()) {
            return redirect()->back()->with('error', 'Apenas itens disponiveis podem ser trocados.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', 'in:new,used'],
            'imei' => ['nullable', 'string', 'max:50'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'partner_name' => ['required', 'string', 'max:255'],
            'cost_adjustment' => ['nullable', 'numeric'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $newData = [
            'imei' => $validated['imei'] ? trim($validated['imei']) : null,
            'serial_number' => $validated['serial_number'] ? trim($validated['serial_number']) : null,
            'name' => $validated['name'],
            'model' => $validated['model'] ?? null,
            'storage' => $validated['storage'] ?? null,
            'color' => $validated['color'] ?? null,
            'condition' => $validated['condition'],
        ];

        if (!$newData['imei'] && !$newData['serial_number']) {
            throw ValidationException::withMessages([
                'imei' => 'Informe ao menos um IMEI ou Serial Number do aparelho recebido.',
            ]);
        }

        try {
            $this->exchangeService->exchange(
                item: $item,
                newData: $newData,
                partnerName: trim($validated['partner_name']),
                costAdjustment: (float) ($validated['cost_adjustment'] ?? 0),
                reason: $validated['reason'] ?? null,
                userId: auth()->id(),
            );
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['imei' => $e->getMessage()]);
        }

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', 'Troca registrada com sucesso! Historico do IMEI preservado.');
    }

    public function history(ConsignmentStockItem $item): View
    {
        $item->load([
            'supplier',
            'batch',
            'exchanges' => fn ($q) => $q->orderByDesc('exchanged_at'),
            'exchanges.user',
            'movements' => fn ($q) => $q->orderByDesc('created_at'),
            'movements.user',
        ]);

        return view('stock.consignment.history', [
            'item' => $item,
        ]);
    }

    /**
     * Valida se as cores dos produtos estão dentro das cores padronizadas.
     * 
     * @param array $units
     * @param string $productName
     * @throws ValidationException
     */
    private function validateStandardColors(array $units, string $productName): void
    {
        $standardColors = StandardColors::getColorsForModel($productName);
        
        if ($standardColors === null) {
            return; // Não há cores padronizadas para este modelo
        }

        foreach ($units as $idx => $unit) {
            $color = $unit['color'] ?? '';
            
            if (empty($color)) {
                continue; // Cor não fornecida, será validado pelas regras principais
            }

            // Normaliza a cor fornecida e as cores padrão para comparação case-insensitive
            $normalizedColor = mb_strtolower(trim($color));
            $normalizedStandardColors = array_map(
                fn($c) => mb_strtolower(trim($c)),
                $standardColors
            );

            if (!in_array($normalizedColor, $normalizedStandardColors, true)) {
                $allowedColors = implode(', ', $standardColors);
                throw ValidationException::withMessages([
                    "units.{$idx}.color" => "Cor '{$color}' não é válida para {$productName}. Cores permitidas: {$allowedColors}"
                ]);
            }
        }
    }

    /**
     * Verifica se já existe item consolidado com mesma configuração.
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        $name = $request->get('name', '');
        $storage = $request->get('storage', '');
        $color = $request->get('color', '');
        $supplierId = $request->get('supplier_id', '');

        if (!$name || !$storage || !$color || !$supplierId) {
            return response()->json(['exists' => false]);
        }

        $item = ConsignmentStockItem::where([
            'supplier_id' => $supplierId,
            'name' => $name,
            'storage' => $storage,
            'color' => $color,
            'status' => 'available',
        ])
        ->whereNull('imei')
        ->first();

        if ($item) {
            return response()->json([
                'exists' => true,
                'item_name' => $item->full_name,
                'available_qty' => $item->available_quantity,
            ]);
        }

        return response()->json(['exists' => false]);
    }

    /**
     * Entrada inteligente: detecta duplicatas e incrementa estoque existente
     * ou cria novo item. Salva todos os identificadores do dispositivo.
     */
    public function smartStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'storage' => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'in:new,used'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'supplier_cost' => ['required', 'numeric', 'min:0'],
            'suggested_price' => ['nullable', 'numeric', 'min:0'],
            'imei' => ['nullable', 'string', 'max:20'],
            'imei2' => ['nullable', 'string', 'max:20'],
            'serial_number' => ['nullable', 'string', 'max:30'],
            'model_number' => ['nullable', 'string', 'max:20'],
            'part_number' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = $this->service->smartEntry($validated, auth()->id());

        $isNew = $item->wasRecentlyCreated;
        $qty = (int) $validated['quantity'];

        return response()->json([
            'success' => true,
            'message' => $isNew
                ? "{$item->full_name} cadastrado ({$qty} un.)"
                : "+{$qty} un. adicionada(s) a {$item->full_name} (total: {$item->available_quantity})",
            'item_id' => $item->id,
            'is_new' => $isNew,
        ]);
    }

    /**
     * Exibe o formulário de entrada rápida (apenas modelo + quantidade).
     */
    public function quickCreate(): View
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $recentProducts = $this->service->getRecentConsignmentProducts(limit: 20);

        return view('stock.consignment.quick-create', [
            'suppliers' => $suppliers,
            'recentProducts' => $recentProducts,
        ]);
    }

    /**
     * Processa a entrada rápida e consolida produtos iguais.
     */
    public function quickStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'in:new,used'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'supplier_cost' => ['required', 'numeric', 'min:0'],
            'suggested_price' => ['nullable', 'numeric', 'min:0'],
            'imei' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        // Busca item existente com mesma configuração ou cria novo
        $item = $this->service->findOrCreateConsolidated($validated, auth()->id());

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', "Entrada registrada! {$validated['quantity']} unidade(s) adicionada(s) ao item '{$item->full_name}'.");
    }

    public function buyForDG(Request $request, ConsignmentStockItem $item): RedirectResponse
    {
        $request->validate([
            'cost_price' => ['required', 'numeric', 'min:0.01'],
        ]);

        if (! $item->isAvailable()) {
            return redirect()
                ->route('stock.consignment.index')
                ->with('error', 'Este item não está disponível para compra.');
        }

        // IMEI é único em products, inclusive nos excluídos (soft delete).
        $existing = $item->imei
            ? Product::withTrashed()->where('imei', $item->imei)->first()
            : null;

        if ($existing && ! $existing->trashed()) {
            return redirect()
                ->route('stock.consignment.index')
                ->with('error', "Já existe um produto ativo no estoque DG com o IMEI {$item->imei} ({$existing->name}).");
        }

        DB::transaction(function () use ($item, $request, $existing) {
            $attributes = [
                'name' => $item->name,
                'model' => $item->model,
                'storage' => $item->storage,
                'color' => $item->color,
                'condition' => 'new',
                'battery_health' => $item->battery_health,
                'has_box' => $item->has_box,
                'has_cable' => $item->has_cable,
                'imei' => $item->imei,
                'imei2' => $item->imei2,
                'serial_number' => $item->serial_number,
                'model_number' => $item->model_number,
                'part_number' => $item->part_number,
                'cost_price' => $request->input('cost_price'),
                'stock_quantity' => 0,
                'category' => 'smartphone',
                'supplier' => $item->supplier?->name,
                'active' => true,
            ];

            if ($existing) {
                // Produto excluído antes com o mesmo IMEI: restaura e reaproveita o registro.
                $existing->restore();
                $existing->update($attributes);
                $product = $existing;
            } else {
                $product = Product::create($attributes + [
                    'sku' => app(ProductService::class)->generateSku('smartphone', $item->model ?? ''),
                ]);
            }

            app(StockService::class)->registerEntry(
                product: $product,
                quantity: 1,
                userId: auth()->id(),
                reason: 'Compra de item consignado para estoque DG'
            );

            $item->update([
                'status' => ConsignmentStatus::Sold,
                'available_quantity' => 0,
                'sold_at' => now(),
                'product_id' => $product->id,
            ]);

            ConsignmentStockMovement::create([
                'consignment_item_id' => $item->id,
                'type' => ConsignmentMovementType::Out,
                'quantity' => 1,
                'reason' => 'Compra para estoque DG Store',
                'user_id' => auth()->id(),
            ]);
        });

        return redirect()
            ->route('stock.consignment.index')
            ->with('success', "Item '{$item->name}' comprado e adicionado ao estoque DG com sucesso!");
    }
}
