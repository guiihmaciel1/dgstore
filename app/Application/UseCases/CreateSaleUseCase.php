<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Commission\Models\Commission;
use App\Domain\ConsignmentStock\Models\ConsignmentStockItem;
use App\Domain\Finance\Services\FinanceService;
use App\Domain\Fragrance\Models\FragranceProduct;
use App\Domain\Product\Repositories\ProductRepositoryInterface;
use App\Domain\Sale\DTOs\SaleData;
use App\Domain\Sale\Enums\SaleType;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Repositories\SaleRepositoryInterface;
use App\Domain\Stock\Services\StockService;
use App\Domain\User\Enums\UserRole;
use App\Domain\Warranty\Services\WarrantyService;
use Exception;
use Illuminate\Support\Facades\Log;

class CreateSaleUseCase
{
    public function __construct(
        private readonly SaleRepositoryInterface $saleRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockService $stockService,
        private readonly FinanceService $financeService,
        private readonly WarrantyService $warrantyService,
    ) {}

    /**
     * Executa a criação de uma nova venda
     * 
     * @throws Exception se não houver estoque suficiente
     */
    public function execute(SaleData $data): Sale
    {
        $this->validateStockAvailability($data);

        $sale = $this->saleRepository->create($data);

        $this->registerWarranties($sale);
        $this->registerInFinance($sale);
        $this->registerCommission($sale);

        return $sale;
    }

    /**
     * Registra garantia de 3 meses (cliente) para itens seminovos (condition=used).
     * Não lança exceção para não bloquear a venda.
     * Não gera garantia para vendas tipo Repasse.
     */
    private function registerWarranties(Sale $sale): void
    {
        if ($sale->sale_type === SaleType::Repasse) {
            return;
        }

        try {
            foreach ($sale->items as $item) {
                $condition = $item->product_snapshot['condition'] ?? null;

                if ($condition === 'used') {
                    $this->warrantyService->createFromSaleItem(
                        saleItem: $item,
                        supplierMonths: 0,
                        customerMonths: 3,
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Não foi possível registrar garantias da venda #{$sale->sale_number}: {$e->getMessage()}");
        }
    }

    /**
     * Registra a venda no módulo financeiro.
     * Não lança exceção para não bloquear a venda.
     */
    private function registerInFinance(Sale $sale): void
    {
        try {
            $description = "Venda #{$sale->sale_number}";
            $saleDate = $sale->sold_at ?? now();

            // Registrar parcela em dinheiro
            if ((float) $sale->cash_payment > 0) {
                $this->financeService->registerSaleIncome(
                    userId: $sale->user_id,
                    amount: (float) $sale->cash_payment,
                    description: "{$description} (Dinheiro)",
                    referenceId: $sale->id,
                    paymentMethod: 'cash',
                    date: $saleDate,
                );
            }

            // Registrar parcela em PIX
            if ((float) $sale->pix_payment > 0) {
                $this->financeService->registerSaleIncome(
                    userId: $sale->user_id,
                    amount: (float) $sale->pix_payment,
                    description: "{$description} (PIX)",
                    referenceId: $sale->id,
                    paymentMethod: 'pix',
                    date: $saleDate,
                );
            }

            // Registrar parcela no cartão
            if ((float) $sale->card_payment > 0) {
                $methodLabel = $sale->payment_method?->label() ?? 'Cartão';
                $installmentInfo = $sale->installments > 1 ? " {$sale->installments}x" : '';
                $this->financeService->registerSaleIncome(
                    userId: $sale->user_id,
                    amount: (float) $sale->card_payment,
                    description: "{$description} ({$methodLabel}{$installmentInfo})",
                    referenceId: $sale->id,
                    paymentMethod: $sale->payment_method?->value,
                    date: $saleDate,
                );
            }

            // Se não for pagamento misto, registrar valor total com método principal.
            // O sinal da reserva (deposit_paid) já entrou no financeiro quando foi pago.
            $remainingTotal = max(0, (float) $sale->total - (float) $sale->deposit_paid);
            if ((float) $sale->cash_payment <= 0 && (float) $sale->pix_payment <= 0 && (float) $sale->card_payment <= 0
                && $remainingTotal > 0) {
                $this->financeService->registerSaleIncome(
                    userId: $sale->user_id,
                    amount: $remainingTotal,
                    description: $description,
                    referenceId: $sale->id,
                    paymentMethod: $sale->payment_method?->value,
                    date: $saleDate,
                );
            }

            // Registrar custo dos produtos (CMV) — contábil, não movimenta caixa
            $sale->load('items');
            $totalCost = $sale->total_cost;
            if ($totalCost > 0) {
                $this->financeService->registerSaleCost(
                    userId: $sale->user_id,
                    amount: $totalCost,
                    description: "{$description} (Custo)",
                    referenceId: $sale->id,
                    date: $saleDate,
                );
            }

            // Registrar trade-in — contábil, não movimenta caixa
            if ((float) $sale->trade_in_value > 0) {
                $this->financeService->registerTradeInExpense(
                    userId: $sale->user_id,
                    amount: (float) $sale->trade_in_value,
                    description: "{$description} (Trade-in)",
                    referenceId: $sale->id,
                    date: $saleDate,
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Não foi possível registrar venda #{$sale->sale_number} no financeiro: {$e->getMessage()}");
        }
    }

    private const COMMISSION_RATE = 0.10;
    private const FRAGRANCE_COMMISSION_RATE = 0.12;
    private const PROFIT_FLOOR_PERCENT = 0.0;
    private const ACCESSORY_MIN_PRICES = [
        'case' => 10.00,
        'charger' => 50.00,
        'cable' => 100.00,
    ];
    private const ACCESSORY_COMMISSION_RATES = [
        'case' => 0.50,
        'charger' => 0.50,
        'cable' => 0.20,
    ];

    private function registerCommission(Sale $sale): void
    {
        if ($sale->sale_type === SaleType::Repasse) {
            return;
        }

        try {
            $seller = $sale->seller;

            if (!$seller) {
                return;
            }

            if (!in_array($seller->role, [UserRole::Seller, UserRole::Intern])) {
                return;
            }

            $sale->load(['items', 'tradeIns', 'customer']);

            $profitCommission = $this->calculateProfitCommission($sale);
            $accessoryCommission = $this->calculateAccessoryCommission($sale);

            $totalCommission = round($profitCommission + $accessoryCommission, 2);

            if ($totalCommission <= 0) {
                return;
            }

            $saleProfit = $sale->items->sum(function ($item) {
                return ((float) $item->unit_price - $item->commission_cost_value) * $item->quantity;
            });

            $customerName = $sale->customer?->name;
            $productSummary = $sale->items
                ->take(3)
                ->map(fn ($item) => $item->product_snapshot['name'] ?? 'Item')
                ->implode(', ');

            if ($sale->items->count() > 3) {
                $productSummary .= ' +' . ($sale->items->count() - 3);
            }

            Commission::create([
                'user_id' => $seller->id,
                'sale_id' => $sale->id,
                'sale_number' => $sale->sale_number,
                'sale_total' => $sale->total,
                'commission_rate' => self::COMMISSION_RATE * 100,
                'commission_type' => 'dynamic',
                'commission_amount' => $totalCommission,
                'profit_commission' => $profitCommission,
                'tradein_commission' => 0,
                'accessory_commission' => $accessoryCommission,
                'sale_profit' => round($saleProfit, 2),
                'customer_name' => $customerName,
                'product_summary' => $productSummary,
                'status' => 'approved',
            ]);
        } catch (\Throwable $e) {
            Log::warning("Não foi possível registrar comissão da venda #{$sale->sale_number}: {$e->getMessage()}");
        }
    }

    private function calculateProfitCommission(Sale $sale): float
    {
        $commission = 0.0;

        foreach ($sale->items as $item) {
            $snapshot = $item->product_snapshot ?? [];
            $category = $snapshot['category'] ?? null;

            if (isset($snapshot['fragrance_id'])) {
                $commissionCost = $item->commission_cost_value;
                $profit = ((float) $item->unit_price - $commissionCost) * $item->quantity;

                if ($profit > 0) {
                    $commission += $profit * self::FRAGRANCE_COMMISSION_RATE;
                }

                continue;
            }

            if (!in_array($category, ['smartphone', 'tablet', 'notebook', 'smartwatch'])) {
                continue;
            }

            $commissionCost = $item->commission_cost_value;
            $profit = ((float) $item->unit_price - $commissionCost) * $item->quantity;

            $minProfit = $commissionCost * self::PROFIT_FLOOR_PERCENT * $item->quantity;
            if ($profit < $minProfit) {
                continue;
            }

            $commission += $profit * self::COMMISSION_RATE;
        }

        return round($commission, 2);
    }

    private function calculateAccessoryCommission(Sale $sale): float
    {
        $commission = 0.0;

        foreach ($sale->items as $item) {
            $snapshot = $item->product_snapshot ?? [];
            $category = $snapshot['category'] ?? null;

            if (!isset(self::ACCESSORY_MIN_PRICES[$category])) {
                continue;
            }

            $minPrice = self::ACCESSORY_MIN_PRICES[$category];
            $rate = self::ACCESSORY_COMMISSION_RATES[$category];
            $unitPrice = (float) $item->unit_price;

            $surplus = ($unitPrice - $minPrice) * $item->quantity;
            if ($surplus <= 0) {
                continue;
            }

            $commission += $surplus * $rate;
        }

        return round($commission, 2);
    }

    /**
     * Valida se há estoque disponível para todos os itens
     * 
     * @throws Exception
     */
    private function validateStockAvailability(SaleData $data): void
    {
        $unavailableItems = [];

        foreach ($data->items as $item) {
            if ($item->isConsignment()) {
                $consignmentItem = ConsignmentStockItem::find($item->consignmentItemId);

                if (!$consignmentItem) {
                    $unavailableItems[] = ['message' => 'Item consignado não encontrado'];
                    continue;
                }

                if (!$consignmentItem->isAvailable()) {
                    $unavailableItems[] = [
                        'message' => "Item consignado '{$consignmentItem->name}' não está disponível",
                    ];
                    continue;
                }

                if ($consignmentItem->available_quantity < $item->quantity) {
                    $unavailableItems[] = [
                        'message' => "Item consignado '{$consignmentItem->name}': estoque insuficiente. Disponível: {$consignmentItem->available_quantity}",
                    ];
                }

                continue;
            }

            if ($item->isFragrance()) {
                $fragrance = FragranceProduct::find($item->fragranceId);

                if (!$fragrance) {
                    $unavailableItems[] = ['message' => 'Perfume não encontrado'];
                    continue;
                }

                if (!$fragrance->active) {
                    $unavailableItems[] = [
                        'message' => "Perfume '{$fragrance->name}' está inativo",
                    ];
                    continue;
                }

                if ($fragrance->stock_quantity < $item->quantity) {
                    $unavailableItems[] = [
                        'message' => "Perfume '{$fragrance->name}': estoque insuficiente. Disponível: {$fragrance->stock_quantity}",
                    ];
                }

                continue;
            }

            if (!$item->productId) {
                continue;
            }

            $product = $this->productRepository->find($item->productId);

            if (!$product) {
                $unavailableItems[] = [
                    'product_id' => $item->productId,
                    'message' => 'Produto não encontrado',
                ];
                continue;
            }

            if (!$product->active) {
                $unavailableItems[] = [
                    'product_id' => $item->productId,
                    'product_name' => $product->name,
                    'message' => 'Produto inativo',
                ];
                continue;
            }

            if ($product->isInRepair()) {
                $unavailableItems[] = [
                    'product_id' => $item->productId,
                    'product_name' => $product->name,
                    'message' => "'{$product->name}' está na assistência",
                ];
                continue;
            }

            if ($product->stock_quantity < $item->quantity) {
                $unavailableItems[] = [
                    'product_id' => $item->productId,
                    'product_name' => $product->name,
                    'requested' => $item->quantity,
                    'available' => $product->stock_quantity,
                    'message' => "Estoque insuficiente. Disponível: {$product->stock_quantity}",
                ];
            }
        }

        if (!empty($unavailableItems)) {
            throw new Exception(
                'Não foi possível completar a venda. Verifique o estoque dos produtos: ' .
                collect($unavailableItems)->pluck('message')->implode('; ')
            );
        }
    }
}
