<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Domain\ConsignmentStock\Models\ConsignmentStockItem;
use App\Domain\ConsignmentStock\Services\ConsignmentStockService;
use App\Domain\Fragrance\Models\FragranceProduct;
use App\Domain\Product\Models\Product;
use App\Domain\Sale\DTOs\SaleData;
use App\Domain\Sale\Enums\PaymentStatus;
use App\Domain\Sale\Enums\TradeInStatus;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleItem;
use App\Domain\Sale\Models\TradeIn;
use App\Domain\Sale\Repositories\SaleRepositoryInterface;
use App\Domain\Sale\Services\TradeInProcessingService;
use App\Domain\Stock\Enums\StockMovementType;
use App\Domain\Stock\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentSaleRepository implements SaleRepositoryInterface
{
    public function __construct(
        private readonly TradeInProcessingService $tradeInProcessingService,
        private readonly ConsignmentStockService $consignmentStockService,
    ) {}

    public function find(string $id): ?Sale
    {
        return Sale::with(['items.product', 'customer', 'user', 'seller'])->find($id);
    }

    public function findBySaleNumber(string $saleNumber): ?Sale
    {
        return Sale::with(['items.product', 'customer', 'user', 'seller'])
            ->where('sale_number', $saleNumber)
            ->first();
    }

    public function all(): Collection
    {
        return Sale::with(['customer', 'user', 'seller'])
            ->orderBy('sold_at', 'desc')
            ->get();
    }

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        $query = Sale::with(['customer', 'user', 'seller', 'items.product', 'items.consignmentItem', 'commissions', 'receiptSender:id,name']);

        $this->applyFilters($query, $filters);

        $sortField = $filters['sort'] ?? 'sold_at';
        $sortDirection = $filters['direction'] ?? 'desc';
        $query->orderBy($sortField, $sortDirection);

        return $query->paginate($perPage);
    }

    public function create(SaleData $data): Sale
    {
        return DB::transaction(function () use ($data) {
            // Calcula os totais
            $subtotal = $data->calculateSubtotal();
            $total = $data->calculateTotal();

            // Cria a venda
            $sale = Sale::create([
                'customer_id' => $data->customerId,
                'sale_type' => $data->saleType,
                'user_id' => $data->userId,
                'seller_name' => $data->sellerName,
                'seller_id' => $data->sellerId,
                'subtotal' => $subtotal,
                'discount' => $data->discount,
                'trade_in_value' => $data->tradeInValue,
                'cash_payment' => $data->cashPayment,
                'pix_payment' => $data->pixPayment,
                'card_payment' => $data->cardPayment,
                'cash_payment_method' => $data->cashPaymentMethod,
                'deposit_paid' => $data->depositPaid,
                'total' => $total,
                'payment_method' => $data->paymentMethod,
                'payment_status' => $data->paymentStatus,
                'installments' => $data->installments,
                'notes' => $data->notes,
                'delivery_type' => $data->deliveryType,
                'delivery_method' => $data->deliveryMethod,
                'sold_at' => $data->soldAt ?? now(),
            ]);

            // Cria os itens da venda
            foreach ($data->items as $itemData) {
                $freightAmount = $itemData->calculateFreightAmount();
                $totalCost = $itemData->calculateTotalCost();

                if ($itemData->isConsignment()) {
                    $consignmentItem = ConsignmentStockItem::with('exchanges')
                        ->findOrFail($itemData->consignmentItemId);

                    // Snapshot enriquecido: dados basicos + historico de IMEIs/trocas
                    // (preserva trilha mesmo se o item original for alterado depois)
                    $snapshot = array_merge(
                        [
                            'id' => $consignmentItem->id,
                            'name' => $consignmentItem->name,
                            'sku' => $consignmentItem->imei ?? $consignmentItem->serial_number ?? '-',
                            'category' => 'smartphone',
                            'model' => $consignmentItem->model,
                            'storage' => $consignmentItem->storage,
                            'color' => $consignmentItem->color,
                            'condition' => $consignmentItem->condition?->value ?? 'new',
                            'cost_price' => $consignmentItem->supplier_cost,
                        ],
                        $consignmentItem->toSaleSnapshot(),
                    );

                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => null,
                        'product_snapshot' => $snapshot,
                        'quantity' => $itemData->quantity,
                        'unit_price' => $itemData->unitPrice,
                        'cost_price' => $itemData->costPrice,
                        'financial_cost' => $itemData->financialCost,
                        'commission_cost' => $itemData->commissionCost,
                        'supplier_origin' => $itemData->supplierOrigin,
                        'freight_type' => $itemData->freightType,
                        'freight_value' => $itemData->freightValue,
                        'freight_amount' => $freightAmount,
                        'total_cost' => $totalCost,
                        'subtotal' => $itemData->subtotal(),
                        'consignment_item_id' => $consignmentItem->id,
                    ]);

                    $this->consignmentStockService->registerSaleExit(
                        $consignmentItem,
                        $sale->id,
                        $data->userId,
                        $itemData->quantity,
                    );
                } elseif ($itemData->isFragrance()) {
                    $fragrance = FragranceProduct::findOrFail($itemData->fragranceId);

                    $snapshot = [
                        'id' => $fragrance->id,
                        'name' => ($fragrance->brand ? $fragrance->brand . ' - ' : '') . $fragrance->name,
                        'sku' => 'PRF-' . $fragrance->fragrantica_id,
                        'category' => 'perfume',
                        'condition' => 'new',
                        'cost_price' => $fragrance->cost_price,
                        'brand' => $fragrance->brand,
                        'size_ml' => $fragrance->size_ml,
                        'inspired_by' => $fragrance->inspired_by,
                        'is_fragrance' => true,
                        'fragrance_id' => $fragrance->id,
                    ];

                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => null,
                        'product_snapshot' => $snapshot,
                        'quantity' => $itemData->quantity,
                        'unit_price' => $itemData->unitPrice,
                        'cost_price' => $itemData->costPrice,
                        'financial_cost' => $itemData->financialCost,
                        'commission_cost' => $itemData->commissionCost,
                        'supplier_origin' => $itemData->supplierOrigin,
                        'freight_type' => $itemData->freightType,
                        'freight_value' => $itemData->freightValue,
                        'freight_amount' => $freightAmount,
                        'total_cost' => $totalCost,
                        'subtotal' => $itemData->subtotal(),
                    ]);

                    $fragrance->decrement('stock_quantity', $itemData->quantity);
                } elseif ($itemData->productId) {
                    $product = Product::findOrFail($itemData->productId);

                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'product_snapshot' => $product->toSnapshot(),
                        'quantity' => $itemData->quantity,
                        'unit_price' => $itemData->unitPrice,
                        'cost_price' => $itemData->costPrice,
                        'financial_cost' => $itemData->financialCost,
                        'commission_cost' => $itemData->commissionCost,
                        'supplier_origin' => $itemData->supplierOrigin,
                        'freight_type' => $itemData->freightType,
                        'freight_value' => $itemData->freightValue,
                        'freight_amount' => $freightAmount,
                        'total_cost' => $totalCost,
                        'subtotal' => $itemData->subtotal(),
                    ]);

                    StockMovement::create([
                        'product_id' => $product->id,
                        'user_id' => $data->userId,
                        'type' => StockMovementType::Out,
                        'quantity' => $itemData->quantity,
                        'reason' => "Venda #{$sale->sale_number}",
                        'reference_id' => $sale->id,
                    ]);

                    $product->decrement('stock_quantity', $itemData->quantity);
                } else {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => null,
                        'product_snapshot' => [
                            'name' => $itemData->productName ?? 'Item avulso',
                            'cost_price' => $itemData->costPrice,
                        ],
                        'quantity' => $itemData->quantity,
                        'unit_price' => $itemData->unitPrice,
                        'cost_price' => $itemData->costPrice,
                        'financial_cost' => $itemData->financialCost,
                        'commission_cost' => $itemData->commissionCost,
                        'supplier_origin' => $itemData->supplierOrigin,
                        'freight_type' => $itemData->freightType,
                        'freight_value' => $itemData->freightValue,
                        'freight_amount' => $freightAmount,
                        'total_cost' => $totalCost,
                        'subtotal' => $itemData->subtotal(),
                    ]);
                }
            }

            // Cria os trade-ins e já processa automaticamente (cria produto + entrada no estoque)
            if ($data->hasTradeIn()) {
                foreach ($data->tradeIns as $tradeInData) {
                    $tradeIn = TradeIn::create([
                        'sale_id' => $sale->id,
                        'device_name' => $tradeInData->deviceName,
                        'device_model' => $tradeInData->deviceModel,
                        'category' => $tradeInData->category,
                        'storage' => $tradeInData->storage,
                        'color' => $tradeInData->color,
                        'imei' => $tradeInData->imei,
                        'estimated_value' => $tradeInData->estimatedValue,
                        'cost_price' => $tradeInData->costPrice,
                        'sale_price' => $tradeInData->salePrice,
                        'resale_price' => $tradeInData->resalePrice,
                        'condition' => $tradeInData->condition,
                        'battery_health' => $tradeInData->batteryHealth,
                        'has_box' => $tradeInData->hasBox,
                        'has_cable' => $tradeInData->hasCable,
                        'notes' => $tradeInData->notes,
                        'checklist_id' => $tradeInData->checklistId,
                        'status' => TradeInStatus::Pending,
                    ]);

                    $this->tradeInProcessingService->createProductFromTradeIn($tradeIn, $data->userId);
                }
            }

            return $sale->load(['items.product', 'customer', 'user', 'seller', 'tradeIns']);
        });
    }

    public function updateStatus(Sale $sale, PaymentStatus $status): Sale
    {
        $sale->update(['payment_status' => $status]);
        return $sale->fresh();
    }

    public function cancel(Sale $sale): Sale
    {
        return DB::transaction(function () use ($sale) {
            $sale->update(['payment_status' => PaymentStatus::Cancelled]);

            foreach ($sale->items as $item) {
                if ($item->consignment_item_id) {
                    $consignmentItem = ConsignmentStockItem::find($item->consignment_item_id);
                    if ($consignmentItem) {
                        $this->consignmentStockService->reverseSaleExit(
                            $consignmentItem,
                            auth()->id(),
                            $item->quantity,
                        );
                    }
                } elseif ($this->isFragranceSaleItem($item)) {
                    $fragranceId = $item->product_snapshot['fragrance_id'] ?? null;
                    if ($fragranceId) {
                        $fragrance = FragranceProduct::find($fragranceId);
                        if ($fragrance) {
                            $fragrance->increment('stock_quantity', $item->quantity);
                        }
                    }
                } elseif ($item->product_id && $item->product) {
                    StockMovement::create([
                        'product_id' => $item->product_id,
                        'user_id' => auth()->id(),
                        'type' => StockMovementType::Return,
                        'quantity' => $item->quantity,
                        'reason' => "Cancelamento da venda #{$sale->sale_number}",
                        'reference_id' => $sale->id,
                    ]);

                    $item->product->increment('stock_quantity', $item->quantity);
                }
            }

            return $sale->fresh();
        });
    }

    public function delete(Sale $sale): bool
    {
        return (bool) $sale->delete();
    }

    public function getByCustomer(string $customerId): Collection
    {
        return Sale::with(['items.product', 'user', 'seller'])
            ->where('customer_id', $customerId)
            ->orderBy('sold_at', 'desc')
            ->get();
    }

    public function getByUser(string $userId): Collection
    {
        return Sale::with(['items.product', 'customer'])
            ->where('user_id', $userId)
            ->orderBy('sold_at', 'desc')
            ->get();
    }

    public function getByDateRange(Carbon $startDate, Carbon $endDate): Collection
    {
        return Sale::with(['customer', 'user', 'seller'])
            ->whereBetween('sold_at', [$startDate, $endDate])
            ->where('payment_status', '!=', PaymentStatus::Cancelled)
            ->orderBy('sold_at', 'desc')
            ->get();
    }

    public function getTodaySales(): Collection
    {
        return $this->getByDateRange(
            Carbon::today(),
            Carbon::today()->endOfDay()
        );
    }

    public function getMonthSales(): Collection
    {
        return $this->getByDateRange(
            Carbon::now()->startOfMonth(),
            Carbon::now()->endOfMonth()
        );
    }

    public function getTotalByDateRange(Carbon $startDate, Carbon $endDate): float
    {
        return (float) Sale::whereBetween('sold_at', [$startDate, $endDate])
            ->where('payment_status', '!=', PaymentStatus::Cancelled)
            ->sum('total');
    }

    public function getCountByDateRange(Carbon $startDate, Carbon $endDate): int
    {
        return Sale::whereBetween('sold_at', [$startDate, $endDate])
            ->where('payment_status', '!=', PaymentStatus::Cancelled)
            ->count();
    }

    public function getTopSellingProducts(int $limit = 10, ?Carbon $startDate = null, ?Carbon $endDate = null): Collection
    {
        $query = SaleItem::select('product_id', DB::raw('SUM(quantity) as total_sold'))
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.payment_status', '!=', PaymentStatus::Cancelled);

        if ($startDate && $endDate) {
            $query->whereBetween('sales.sold_at', [$startDate, $endDate]);
        }

        $grouped = $query->groupBy('product_id')
            ->orderBy('total_sold', 'desc')
            ->limit($limit + 5)
            ->with('product')
            ->get();

        $snapshotLookup = [];
        if ($grouped->contains(fn ($item) => $item->product_id === null)) {
            $nullItems = SaleItem::whereNull('product_id')
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->where('sales.payment_status', '!=', PaymentStatus::Cancelled)
                ->when($startDate && $endDate, fn ($q) => $q->whereBetween('sales.sold_at', [$startDate, $endDate]))
                ->select('sale_items.*')
                ->get();

            foreach ($nullItems as $ni) {
                $snapshot = $ni->product_snapshot ?? [];
                $key = $snapshot['name'] ?? 'unknown';
                if (! isset($snapshotLookup[$key])) {
                    $snapshotLookup[$key] = ['snapshot' => $snapshot, 'total_sold' => 0];
                }
                $snapshotLookup[$key]['total_sold'] += $ni->quantity;
            }
        }

        $results = $grouped
            ->filter(fn ($item) => $item->product_id !== null)
            ->map(function ($item) {
                $snapshot = [];
                if (! $item->product) {
                    $first = SaleItem::where('product_id', $item->product_id)->first();
                    $snapshot = $first?->product_snapshot ?? [];
                }
                return [
                    'product' => $item->product,
                    'name' => $item->product?->name ?? $snapshot['name'] ?? 'Produto removido',
                    'sku' => $item->product?->sku ?? $snapshot['sku'] ?? null,
                    'total_sold' => (int) $item->total_sold,
                ];
            });

        foreach ($snapshotLookup as $key => $data) {
            $results->push([
                'product' => null,
                'name' => $data['snapshot']['name'] ?? 'Produto removido',
                'sku' => $data['snapshot']['sku'] ?? null,
                'total_sold' => $data['total_sold'],
            ]);
        }

        return $results->sortByDesc('total_sold')->take($limit)->values();
    }

    public function getTotals(array $filters = []): array
    {
        $query = Sale::query();
        $this->applyFilters($query, $filters);

        $aggregates = (clone $query)->selectRaw('
            COUNT(*) as count,
            COALESCE(SUM(total), 0) as total_revenue
        ')->first();

        $saleIds = (clone $query)->pluck('id');

        $totalCost = (float) DB::table('sale_items')
            ->whereIn('sale_id', $saleIds)
            ->selectRaw('COALESCE(SUM(total_cost * quantity), 0) as cost')
            ->value('cost');

        $totalCommissions = (float) DB::table('commissions')
            ->whereIn('sale_id', $saleIds)
            ->selectRaw('COALESCE(SUM(commission_amount), 0) as total')
            ->value('total');

        $totalRevenue = (float) $aggregates->total_revenue;
        $totalProfit = $totalRevenue - $totalCost;

        return [
            'count' => (int) $aggregates->count,
            'total_revenue' => $totalRevenue,
            'total_cost' => $totalCost,
            'total_profit' => $totalProfit,
            'total_commissions' => $totalCommissions,
            'total_net_profit' => $totalProfit - $totalCommissions,
        ];
    }

    private function isFragranceSaleItem(SaleItem $item): bool
    {
        $snapshot = $item->product_snapshot ?? [];

        return !empty($snapshot['is_fragrance']) || !empty($snapshot['fragrance_id']);
    }

    private function applyFilters($query, array $filters): void
    {
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('sale_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['payment_status'])) {
            $query->where('payment_status', $filters['payment_status']);
        }

        if (!empty($filters['payment_method'])) {
            $query->where('payment_method', $filters['payment_method']);
        }

        if (!empty($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['sale_type'])) {
            $query->where('sale_type', $filters['sale_type']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('sold_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('sold_at', '<=', $filters['date_to']);
        }
    }

    public function getSalesByDay(int $days = 30, ?Carbon $fromDate = null): Collection
    {
        $startDate = $fromDate ?? Carbon::now()->subDays($days - 1)->startOfDay();
        $endDate = $fromDate ? $fromDate->copy()->addDays($days - 1)->endOfDay() : null;

        $query = Sale::select(
            DB::raw('DATE(sold_at) as date'),
            DB::raw('SUM(total) as total')
        )
            ->where('sold_at', '>=', $startDate)
            ->where('payment_status', '!=', PaymentStatus::Cancelled);

        if ($endDate) {
            $query->where('sold_at', '<=', $endDate);
        }

        return $query->groupBy('date')->get()->pluck('total', 'date');
    }
}
