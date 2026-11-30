<?php

declare(strict_types=1);

namespace App\Presentation\Http\Controllers;

use App\Domain\ConsignmentStock\Models\ConsignmentStockItem;
use App\Domain\Fragrance\Models\FragranceProduct;
use App\Domain\Product\DTOs\ProductData;
use App\Domain\Product\Enums\ProductCategory;
use App\Domain\Product\Enums\ProductCondition;
use App\Domain\Product\Models\Product;
use App\Domain\AI\Services\GeminiService;
use App\Domain\Product\Services\ImeiLookupService;
use App\Domain\Product\Services\ProductService;
use App\Domain\Purchase\Models\PurchaseItem;
use App\Domain\Purchase\Services\PurchaseService;
use App\Http\Controllers\Controller;
use App\Presentation\Http\Requests\StoreProductRequest;
use App\Presentation\Http\Requests\UpdateProductRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->get('search'),
            'category' => $request->get('category'),
            'condition' => $request->get('condition'),
            'status' => $request->get('status'),
            'in_stock' => $request->has('in_stock') ? $request->boolean('in_stock') : !$request->hasAny(['search', 'category', 'condition', 'status', 'low_stock']),
            'low_stock' => $request->boolean('low_stock'),
            'sort' => $request->get('sort', 'created_at'),
            'direction' => $request->get('direction', 'desc'),
        ];

        if ($filters['status'] === 'active') {
            $filters['active'] = true;
        } elseif ($filters['status'] === 'inactive') {
            $filters['active'] = false;
        } elseif ($filters['status'] === 'in_repair') {
            $filters['in_repair'] = true;
        }

        $products = $this->productService->list(15, $filters);

        return view('products.index', [
            'products' => $products,
            'filters' => $filters,
            'categories' => ProductCategory::cases(),
            'conditions' => ProductCondition::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        // "Dar entrada" de um item de compra: formulário já preenchido com os dados da compra
        $purchaseItem = $this->pendingPurchaseItem($request, $request->query('purchase_item'));

        if ($purchaseItem && ! $request->session()->hasOldInput()) {
            $request->session()->now('_old_input', app(PurchaseService::class)->productPrefill($purchaseItem));
        }

        return view('products.create', [
            'categories' => ProductCategory::cases(),
            'conditions' => ProductCondition::cases(),
            'purchaseItem' => $purchaseItem,
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $purchaseItemId = $request->input('purchase_item_id');
        $purchaseItem = $purchaseItemId ? $this->pendingPurchaseItem($request, $purchaseItemId) : null;

        if ($purchaseItemId && ! $purchaseItem) {
            return back()->withInput()->with('error', 'Este item da compra já foi recebido ou cancelado.');
        }

        $product = DB::transaction(function () use ($request, $purchaseItem) {
            $data = ProductData::fromArray($request->validated());
            $product = $this->productService->create($data);

            if ($checklistId = $request->validated('checklist_id')) {
                $product->update(['checklist_id' => $checklistId]);
            }

            if ($purchaseItem) {
                app(PurchaseService::class)->markReceived($purchaseItem, $product);
            }

            return $product;
        });

        if ($purchaseItem) {
            return redirect()
                ->route('purchases.show', $purchaseItem->purchase_id)
                ->with('success', "{$product->name} entrou no estoque.");
        }

        return redirect()
            ->route('products.show', $product)
            ->with('success', 'Produto cadastrado com sucesso!');
    }

    /**
     * Item de compra ainda pendente, acessível só por admin geral.
     */
    private function pendingPurchaseItem(Request $request, ?string $itemId): ?PurchaseItem
    {
        if (! $itemId || ! $request->user()?->isAdminGeral()) {
            return null;
        }

        $item = PurchaseItem::with('purchase.supplier')->find($itemId);

        return $item?->isPending() ? $item : null;
    }

    public function show(Product $product): View
    {
        $product->load(['stockMovements.user', 'tradeIn.sale.customer', 'saleItems.sale.customer', 'repairs', 'openRepair']);

        return view('products.show', [
            'product' => $product,
        ]);
    }

    public function edit(Product $product): View
    {
        return view('products.edit', [
            'product' => $product,
            'categories' => ProductCategory::cases(),
            'conditions' => ProductCondition::cases(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = ProductData::fromArray($request->validated());
        $this->productService->update($product, $data);

        if ($request->boolean('embed')) {
            $product->refresh();

            return redirect()
                ->route('products.edit', [$product, 'embed' => 1])
                ->with('embed_saved', [
                    'morph_type' => Product::class,
                    'id' => $product->id,
                    'name' => $product->name,
                    'model' => $product->model,
                    'storage' => $product->storage,
                    'color' => $product->color,
                    'condition' => $product->condition->value,
                    'stock' => $product->stock_quantity,
                    'active' => (bool) $product->active,
                    'listing' => $this->embedListingPayload(Product::class, $product->id),
                ]);
        }

        return redirect()
            ->route('products.show', $product)
            ->with('success', 'Produto atualizado com sucesso!');
    }

    /**
     * Dados atuais do anúncio de seminovo, para a página de Marketing refletir
     * o que o salvamento do produto sincronizou (preços, bateria, caixa, cabo).
     */
    private function embedListingPayload(string $type, string $id): ?array
    {
        $listing = \App\Domain\Marketing\Models\MarketingUsedListing::where('listable_type', $type)
            ->where('listable_id', $id)
            ->first();

        if (! $listing) {
            return null;
        }

        $data = [
            'final_price' => $listing->final_price,
            'battery_health' => $listing->battery_health,
            'has_box' => (bool) $listing->has_box,
            'has_cable' => (bool) $listing->has_cable,
        ];

        if (auth()->user()->role->isAdminGeral()) {
            $data['cost_price'] = $listing->cost_price;
        }

        return $data;
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->productService->delete($product);

        return redirect()
            ->route('products.index')
            ->with('success', 'Produto excluído com sucesso!');
    }

    /**
     * Criação rápida de produto via AJAX (retorna JSON)
     */
    public function storeQuick(StoreProductRequest $request): JsonResponse
    {
        $data = ProductData::fromArray($request->validated());
        $product = $this->productService->create($data);

        if ($checklistId = $request->validated('checklist_id')) {
            $product->update(['checklist_id' => $checklistId]);
        }

        return response()->json([
            'id' => $product->id,
            'name' => $product->full_name,
            'sku' => $product->sku,
            'stock' => $product->stock_quantity,
        ]);
    }

    /**
     * Busca de produtos para autocomplete (API)
     */
    public function search(Request $request)
    {
        $term = $request->get('q', '');
        
        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $products = $this->productService->search($term);
        $products->load(['tradeIn:id,product_id,sale_id,estimated_value', 'openRepair']);
        $products = $products->reject(fn (Product $product) => $product->isInRepair());

        $canViewFinancials = auth()->user()->canViewFinancials();

        // Reservas ativas dos aparelhos reservados: a venda vincula a reserva e
        // traz o sinal já pago quando o aparelho é adicionado.
        $reservations = \App\Domain\Reservation\Models\Reservation::with(['customer', 'items'])
            ->whereIn('id', $products->where('reserved', true)->pluck('reserved_by')->filter()->all())
            ->get()
            ->filter(fn ($r) => $r->canConvert())
            ->keyBy('id');

        $reservationPayload = function (Product $product) use ($reservations): ?array {
            $reservation = $product->reserved ? $reservations->get($product->reserved_by) : null;
            if (! $reservation) {
                return null;
            }

            $item = $reservation->items->firstWhere('product_id', $product->id);

            return [
                'id' => $reservation->id,
                'number' => $reservation->reservation_number,
                'deposit_paid' => (float) $reservation->deposit_paid,
                'sale_price' => (float) ($item?->sale_price ?? $reservation->product_price),
                'customer' => $reservation->customer ? [
                    'id' => $reservation->customer->id,
                    'name' => $reservation->customer->name,
                    'phone' => $reservation->customer->formatted_phone ?? '',
                ] : null,
                'trade_in' => $reservation->trade_in_model ? [
                    'model' => $reservation->trade_in_model,
                    'storage' => $reservation->trade_in_storage,
                    'color' => $reservation->trade_in_color,
                    'battery' => $reservation->trade_in_battery,
                    'value' => (float) ($reservation->trade_in_value ?? 0),
                ] : null,
            ];
        };

        $results = $products->map(fn(Product $product) => [
            'id' => $product->id,
            'name' => $product->full_name,
            'sku' => $product->sku,
            'imei' => $product->imei,
            'category' => $product->category->value,
            'stock' => $product->stock_quantity,
            'cost_price' => $canViewFinancials ? $product->final_cost : null,
            'sale_price' => $product->sale_price ? (float) $product->sale_price : null,
            'condition' => $product->condition?->value,
            'from_trade_in' => $product->tradeIn !== null,
            'is_consignment' => false,
            'consignment_item_id' => null,
            'reservation' => $reservationPayload($product),
        ]);

        $consignmentItems = ConsignmentStockItem::with('supplier')
            ->available()
            ->where('available_quantity', '>', 0)
            ->search($term)
            ->limit(10)
            ->get();

        $consignmentResults = $consignmentItems->map(fn(ConsignmentStockItem $item) => [
            'id' => $item->id,
            'name' => $item->full_name . ' [' . $item->supplier->name . ']',
            'sku' => $item->imei ?? '-',
            'stock' => $item->available_quantity,
            'cost_price' => $canViewFinancials ? (float) $item->supplier_cost : null,
            'condition' => 'new',
            'from_trade_in' => false,
            'is_consignment' => true,
            'consignment_item_id' => $item->id,
            'suggested_price' => $item->suggested_price ? (float) $item->suggested_price : null,
        ]);

        $fragranceResults = FragranceProduct::where('active', true)
            ->where('stock_quantity', '>', 0)
            ->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('brand', 'like', "%{$term}%");
            })
            ->limit(10)
            ->get()
            ->map(fn(FragranceProduct $f) => [
                'id' => $f->id,
                'name' => '🧴 ' . ($f->brand ? $f->brand . ' - ' : '') . $f->name,
                'sku' => 'PRF-' . $f->fragrantica_id,
                'category' => 'perfume',
                'stock' => $f->stock_quantity,
                'cost_price' => $canViewFinancials && $f->cost_price ? (float) $f->cost_price : null,
                'sale_price' => $f->pix_price ? (float) $f->pix_price : null,
                'condition' => 'new',
                'from_trade_in' => false,
                'is_consignment' => false,
                'consignment_item_id' => null,
                'is_fragrance' => true,
                'fragrance_id' => $f->id,
            ]);

        return response()->json(
            $results->concat($fragranceResults)->concat($consignmentResults)->values()
        );
    }

    /**
     * Gera SKU automaticamente
     */
    public function generateSku(Request $request)
    {
        $category = $request->get('category', 'iphone') ?? 'iphone';
        $model = $request->get('model') ?? '';

        $sku = $this->productService->generateSku($category, $model);

        return response()->json(['sku' => $sku]);
    }

    /**
     * Consulta IMEI no banco TAC e retorna dados do dispositivo.
     */
    public function lookupImei(Request $request, ImeiLookupService $imeiLookup): JsonResponse
    {
        $imei = $request->get('imei', '');

        if (empty($imei)) {
            return response()->json(['found' => false, 'error' => 'IMEI não informado']);
        }

        $result = $imeiLookup->lookup($imei);

        return response()->json($result);
    }

    /**
     * Analisa foto da etiqueta da caixa via Gemini Vision e extrai IMEI + dados.
     */
    public function analyzeBoxLabel(Request $request, GeminiService $gemini, ImeiLookupService $imeiLookup): JsonResponse
    {
        $request->validate(['image' => 'required|string']);

        if (! $gemini->isAvailable()) {
            return response()->json(['success' => false, 'error' => 'Serviço de IA não disponível. Verifique a chave da API.']);
        }

        $imageData = $request->input('image');
        $mimeType = 'image/jpeg';

        if (preg_match('/^data:(image\/\w+);base64,(.+)$/', $imageData, $matches)) {
            $mimeType = $matches[1];
            $imageData = $matches[2];
        }

        $cacheKey = 'analyze_box:' . md5(substr($imageData, 0, 2000));
        $cached = Cache::get($cacheKey);

        if ($cached) {
            return response()->json($cached);
        }

        $prompt = <<<'PROMPT'
Extraia da etiqueta Apple: imei, imei2, serial, model_number, product_name, color, storage, part_number. JSON compacto, null se ausente, IMEI só dígitos.
PROMPT;

        $result = $gemini->analyzeImage($imageData, $mimeType, $prompt);

        if ($result === null) {
            $errorMsg = $gemini->getLastError() ?? 'Não foi possível analisar a imagem. Tente digitar o IMEI manualmente.';

            return response()->json(['success' => false, 'error' => $errorMsg]);
        }

        $imei = $result['imei'] ?? null;
        $tacResult = null;

        if ($imei) {
            $tacResult = $imeiLookup->lookup($imei);
        }

        $responseData = [
            'success' => true,
            'extracted' => $result,
            'tac_lookup' => $tacResult,
        ];

        Cache::put($cacheKey, $responseData, now()->addHours(24));

        return response()->json($responseData);
    }

    public function label(Product $product): Response
    {
        $pdf = Pdf::loadView('products.label', ['products' => collect([$product])])
            ->setPaper([0, 0, 198.43, 141.73]); // 7cm x 5cm

        return $pdf->stream("etiqueta-{$product->sku}.pdf");
    }

    public function labelBatch(Request $request): Response|RedirectResponse
    {
        $query = Product::where('active', true);

        if ($request->filled('ids')) {
            $query->whereIn('id', $request->input('ids'));
        } else {
            if ($request->filled('search')) {
                $search = $request->input('search');
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('sku', 'like', "%{$search}%")
                      ->orWhere('color', 'like', "%{$search}%");
                });
            }
            if ($request->filled('category')) {
                $query->where('category', $request->input('category'));
            }
            if ($request->filled('condition')) {
                $query->where('condition', $request->input('condition'));
            }
            $query->where('stock_quantity', '>', 0);
        }

        $products = $query->orderBy('name')->get();

        if ($products->isEmpty()) {
            return back()->with('error', 'Nenhum produto encontrado para gerar etiquetas.');
        }

        $pdf = Pdf::loadView('products.label', ['products' => $products])
            ->setPaper([0, 0, 198.43, 141.73]);

        return $pdf->stream('etiquetas-lote.pdf');
    }
}
