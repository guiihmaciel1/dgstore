<?php

declare(strict_types=1);

namespace App\Domain\Reservation\Services;

use App\Domain\Finance\Services\FinanceService;
use App\Domain\Product\Models\Product;
use App\Domain\Reservation\Enums\ReservationStatus;
use App\Domain\Reservation\Models\Reservation;
use App\Domain\Reservation\Models\ReservationItem;
use App\Domain\Reservation\Models\ReservationPayment;
use App\Domain\Sale\Enums\PaymentMethod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ReservationService
{
    public function __construct(
        private readonly FinanceService $financeService,
    ) {}
    /**
     * Lista reservas com filtros
     */
    public function list(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        $query = Reservation::with(['customer', 'product', 'user', 'payments']);

        // Filtro de busca
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('reservation_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  })
                  ->orWhereHas('product', function ($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('sku', 'like', "%{$search}%");
                  });

                // product_description pode não existir se migração não rodou
                if (Schema::hasColumn('reservations', 'product_description')) {
                    $q->orWhere('product_description', 'like', "%{$search}%");
                }
            });
        }

        // Filtro de status
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // Filtro de origem
        if (!empty($filters['source'])) {
            $query->where('source', $filters['source']);
        }

        // Filtro de data (período de criação)
        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // Filtro apenas ativas
        if (!empty($filters['active_only'])) {
            $query->active();
        }

        // Filtro vencendo
        if (!empty($filters['expiring'])) {
            $query->expiringSoon($filters['expiring']);
        }

        // Ordenação
        $sortField = $filters['sort'] ?? 'created_at';
        $sortDirection = $filters['direction'] ?? 'desc';
        $query->orderBy($sortField, $sortDirection);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Cria nova reserva (suporta múltiplos produtos via items[])
     */
    public function create(array $data): Reservation
    {
        return DB::transaction(function () use ($data) {
            $items = $data['items'] ?? [];

            $totalCost = 0;
            $totalSale = 0;
            $descriptions = [];
            $firstProductId = null;

            foreach ($items as $item) {
                $product = Product::find($item['product_id']);
                if (!$product) {
                    throw new \Exception('Produto não encontrado.');
                }
                if ($product->reserved) {
                    throw new \Exception("O produto \"{$product->full_name}\" já está reservado.");
                }
                if ($product->isInRepair()) {
                    throw new \Exception("O produto \"{$product->full_name}\" está na assistência.");
                }
                $totalCost += (float) ($item['cost_price'] ?? $product->final_cost);
                $totalSale += (float) $item['sale_price'];
                $descriptions[] = $product->full_name;
                if (!$firstProductId) {
                    $firstProductId = $product->id;
                }
            }

            $reservation = Reservation::create([
                'customer_id' => $data['customer_id'],
                'product_id' => $firstProductId,
                'product_description' => implode(' + ', $descriptions),
                'source' => 'stock',
                'user_id' => $data['user_id'],
                'status' => ReservationStatus::Active,
                'product_price' => $totalSale,
                'cost_price' => $totalCost,
                'deposit_amount' => $data['deposit_amount'] ?? 0,
                'deposit_paid' => 0,
                'expires_at' => $data['expires_at'],
                'notes' => $data['notes'] ?? null,
                ...$this->simulationFields($data),
            ]);

            foreach ($items as $item) {
                $product = Product::find($item['product_id']);

                ReservationItem::create([
                    'reservation_id' => $reservation->id,
                    'product_id' => $product->id,
                    'cost_price' => $item['cost_price'] ?? $product->final_cost,
                    'sale_price' => $item['sale_price'],
                    'quantity' => 1,
                ]);

                $product->update([
                    'reserved' => true,
                    'reserved_by' => $reservation->id,
                ]);
            }

            $initialPayment = (float) ($data['initial_payment'] ?? 0);
            if ($initialPayment > 0) {
                $this->addPayment(
                    $reservation,
                    $data['user_id'],
                    $initialPayment,
                    PaymentMethod::from($data['payment_method'] ?? 'cash')
                );
            }

            return $reservation->load(['customer', 'product', 'items.product', 'payments']);
        });
    }

    /**
     * Adiciona pagamento à reserva
     */
    public function addPayment(
        Reservation $reservation,
        string $userId,
        float $amount,
        PaymentMethod $paymentMethod,
        ?string $notes = null
    ): ReservationPayment {
        if (!$reservation->canReceivePayment()) {
            throw new \Exception('Esta reserva não pode receber mais pagamentos.');
        }

        $payment = ReservationPayment::create([
            'reservation_id' => $reservation->id,
            'user_id' => $userId,
            'amount' => $amount,
            'payment_method' => $paymentMethod,
            'paid_at' => now(),
            'notes' => $notes,
        ]);

        // Atualiza total pago na reserva
        $reservation->addPayment($amount);

        // Registrar no financeiro
        try {
            $productName = $reservation->product_name ?? 'Reserva';
            $this->financeService->registerReservationPayment(
                userId: $userId,
                amount: $amount,
                description: "Sinal Reserva #{$reservation->reservation_number} — {$productName}",
                referenceId: $reservation->id,
                paymentMethod: $paymentMethod->value,
            );
        } catch (\Throwable $e) {
            Log::warning("Não foi possível registrar sinal no financeiro: {$e->getMessage()}");
        }

        return $payment;
    }

    /**
     * Atualiza uma reserva (ativa ou expirada)
     */
    public function update(Reservation $reservation, array $data): Reservation
    {
        if ($reservation->status === ReservationStatus::Converted) {
            throw new \Exception('Reservas já convertidas em venda não podem ser editadas.');
        }

        if ($reservation->status === ReservationStatus::Cancelled) {
            throw new \Exception('Reservas canceladas não podem ser editadas.');
        }

        // Validar que deposit_amount não pode ser menor que deposit_paid
        if (isset($data['deposit_amount']) && $data['deposit_amount'] < $reservation->deposit_paid) {
            throw new \Exception('O valor do sinal não pode ser menor que o já pago (R$ ' . number_format((float) $reservation->deposit_paid, 2, ',', '.') . ').');
        }

        return DB::transaction(function () use ($reservation, $data) {
            $updateData = [];

            // Campos obrigatórios (sempre presentes no form)
            foreach (['customer_id', 'product_description', 'product_price', 'deposit_amount', 'expires_at'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updateData[$field] = $data[$field];
                }
            }

            // Campos opcionais (podem ser null/vazio)
            if (array_key_exists('cost_price', $data)) {
                $updateData['cost_price'] = $data['cost_price'] ?? 0;
            }
            if (array_key_exists('notes', $data)) {
                $updateData['notes'] = $data['notes'];
            }

            // Simulação: o formulário sempre envia trade_in_model (vazio = sem trade-in)
            if (array_key_exists('trade_in_model', $data) || array_key_exists('payment_simulation', $data)) {
                $simulation = $this->simulationFields($data);
                if (! array_key_exists('negotiation_snapshot_id', $data)) {
                    unset($simulation['negotiation_snapshot_id']);
                }
                $updateData = array_merge($updateData, $simulation);
            }

            // Se a reserva está expirada e a nova data é futura, reativar
            if ($reservation->status === ReservationStatus::Expired && 
                isset($data['expires_at']) && 
                \Carbon\Carbon::parse($data['expires_at'])->isFuture()) {
                
                $updateData['status'] = ReservationStatus::Active;
                
                // Se tiver produto vinculado, reservar novamente
                if ($reservation->product_id) {
                    $product = Product::find($reservation->product_id);
                    if ($product && !$product->reserved) {
                        $product->update([
                            'reserved' => true,
                            'reserved_by' => $reservation->id,
                        ]);
                    }
                }
            }

            $reservation->update($updateData);

            return $reservation->fresh(['customer', 'product', 'payments']);
        });
    }

    /**
     * Campos da simulação feita para o cliente (trade-in e condição de pagamento).
     * Sem modelo de trade-in, os dados do aparelho são descartados.
     */
    private function simulationFields(array $data): array
    {
        $hasTradeIn = filled($data['trade_in_model'] ?? null);

        return [
            'negotiation_snapshot_id' => $data['negotiation_snapshot_id'] ?? null,
            'trade_in_model' => $hasTradeIn ? trim($data['trade_in_model']) : null,
            'trade_in_storage' => $hasTradeIn ? ($data['trade_in_storage'] ?? null) : null,
            'trade_in_color' => $hasTradeIn ? ($data['trade_in_color'] ?? null) : null,
            'trade_in_battery' => $hasTradeIn && filled($data['trade_in_battery'] ?? null) ? (int) $data['trade_in_battery'] : null,
            'trade_in_value' => $hasTradeIn && filled($data['trade_in_value'] ?? null) ? (float) $data['trade_in_value'] : null,
            'payment_simulation' => filled($data['payment_simulation'] ?? null) ? $data['payment_simulation'] : null,
        ];
    }

    /**
     * Estorna um pagamento de sinal
     */
    public function reversePayment(Reservation $reservation, ReservationPayment $payment): void
    {
        if (!$reservation->isActive()) {
            throw new \Exception('Apenas reservas ativas podem ter pagamentos estornados.');
        }

        if ($payment->reservation_id !== $reservation->id) {
            throw new \Exception('Este pagamento não pertence a esta reserva.');
        }

        DB::transaction(function () use ($reservation, $payment) {
            $amount = (float) $payment->amount;

            // Subtrair valor do deposit_paid na reserva
            $newDepositPaid = max(0, (float) $reservation->deposit_paid - $amount);
            $reservation->update(['deposit_paid' => $newDepositPaid]);

            // Cancelar transação financeira correspondente
            try {
                $this->financeService->cancelReservationTransactions($reservation->id);
                // Re-registrar os pagamentos restantes no financeiro
                $remainingPayments = $reservation->payments()->where('id', '!=', $payment->id)->get();
                foreach ($remainingPayments as $remainingPayment) {
                    $productName = $reservation->product_name ?? 'Reserva';
                    $this->financeService->registerReservationPayment(
                        userId: $remainingPayment->user_id,
                        amount: (float) $remainingPayment->amount,
                        description: "Sinal Reserva #{$reservation->reservation_number} — {$productName}",
                        referenceId: $reservation->id,
                        paymentMethod: $remainingPayment->payment_method->value,
                        date: $remainingPayment->paid_at,
                    );
                }
            } catch (\Throwable $e) {
                Log::warning("Não foi possível estornar transação financeira: {$e->getMessage()}");
            }

            // Deletar o pagamento
            $payment->delete();
        });
    }

    /**
     * Converte reserva em venda
     */
    public function convert(Reservation $reservation, string $saleId): Reservation
    {
        if (!$reservation->canConvert()) {
            throw new \Exception('Esta reserva não pode ser convertida.');
        }

        $reservation->markAsConverted($saleId);

        return $reservation->fresh();
    }

    /**
     * Cancela reserva
     */
    public function cancel(Reservation $reservation): Reservation
    {
        if (!$reservation->canCancel()) {
            throw new \Exception('Esta reserva não pode ser cancelada.');
        }

        $reservation->cancel();

        // Reverter depósitos registrados no financeiro
        try {
            $this->financeService->cancelReservationTransactions($reservation->id);
        } catch (\Throwable $e) {
            Log::warning("Não foi possível cancelar transações financeiras da reserva #{$reservation->reservation_number}: {$e->getMessage()}");
        }

        return $reservation->fresh();
    }

    /**
     * Processa reservas expiradas
     */
    public function processExpiredReservations(): int
    {
        $expired = Reservation::where('status', ReservationStatus::Active)
            ->where('expires_at', '<', now())
            ->get();

        foreach ($expired as $reservation) {
            $reservation->markAsExpired();
        }

        return $expired->count();
    }

    /**
     * Retorna reservas ativas
     */
    public function getActive(): Collection
    {
        return Reservation::with(['customer', 'product', 'user'])
            ->active()
            ->orderBy('expires_at')
            ->get();
    }

    /**
     * Retorna reservas vencendo em X dias
     */
    public function getExpiringSoon(int $days = 3): Collection
    {
        return Reservation::with(['customer', 'product'])
            ->expiringSoon($days)
            ->orderBy('expires_at')
            ->get();
    }

    /**
     * Conta reservas ativas
     */
    public function countActive(): int
    {
        return Reservation::active()->count();
    }

    /**
     * Conta reservas vencendo
     */
    public function countExpiringSoon(int $days = 3): int
    {
        return Reservation::expiringSoon($days)->count();
    }

    /**
     * Conta reservas vencidas que ainda estão ativas
     */
    public function countOverdue(): int
    {
        return Reservation::overdue()->count();
    }

    /**
     * Verifica se produto está reservado
     */
    public function isProductReserved(string $productId): bool
    {
        return Reservation::where('product_id', $productId)
            ->where('status', ReservationStatus::Active)
            ->exists();
    }

    /**
     * Retorna reserva ativa do produto
     */
    public function getActiveReservationForProduct(string $productId): ?Reservation
    {
        return Reservation::with(['customer'])
            ->where('product_id', $productId)
            ->where('status', ReservationStatus::Active)
            ->first();
    }
}
