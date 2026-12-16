<?php

declare(strict_types=1);

namespace App\Domain\Sale\Models;

use App\Domain\ConsignmentStock\Models\ConsignmentStockItem;
use App\Domain\Product\Models\Product;
use App\Domain\Warranty\Models\Warranty;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SaleItem extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'sale_id',
        'product_id',
        'product_snapshot',
        'quantity',
        'unit_price',
        'cost_price',
        'financial_cost',
        'commission_cost',
        'supplier_origin',
        'freight_type',
        'freight_value',
        'freight_amount',
        'total_cost',
        'subtotal',
        'consignment_item_id',
    ];

    protected function casts(): array
    {
        return [
            'product_snapshot' => 'array',
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'financial_cost' => 'decimal:2',
            'commission_cost' => 'decimal:2',
            'freight_value' => 'decimal:2',
            'freight_amount' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (SaleItem $item) {
            $item->subtotal = $item->quantity * $item->unit_price;
        });

        static::updating(function (SaleItem $item) {
            $item->subtotal = $item->quantity * $item->unit_price;
        });
    }

    // Relacionamentos

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function consignmentItem(): BelongsTo
    {
        return $this->belongsTo(ConsignmentStockItem::class, 'consignment_item_id');
    }

    public function warranty(): HasOne
    {
        return $this->hasOne(Warranty::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(SaleItemImage::class)->orderBy('sort_order');
    }

    public function isConsignment(): bool
    {
        return $this->consignment_item_id !== null;
    }

    // Métodos auxiliares

    public function getFormattedUnitPriceAttribute(): string
    {
        return 'R$ ' . number_format((float) $this->unit_price, 2, ',', '.');
    }

    public function getFormattedSubtotalAttribute(): string
    {
        return 'R$ ' . number_format((float) $this->subtotal, 2, ',', '.');
    }

    /**
     * Retorna o nome do produto do snapshot
     */
    public function getProductNameAttribute(): string
    {
        return $this->product_snapshot['name'] ?? $this->product?->name ?? 'Produto removido';
    }

    /**
     * Dados do aparelho vendido para exibição (lista de vendas).
     * Usa o snapshot da venda e, na falta do campo, o produto ou o item consignado.
     * Retorna null quando o item não é um aparelho (acessório, perfume, serviço...).
     */
    public function deviceInfo(): ?array
    {
        $snapshot = $this->product_snapshot ?? [];
        $source = $this->product ?? $this->consignmentItem;

        $pick = function (string $key) use ($snapshot, $source) {
            $value = $snapshot[$key] ?? $source?->{$key} ?? null;

            return $value instanceof \BackedEnum ? $value->value : $value;
        };

        $category = $pick('category');
        $imei = $pick('imei');
        $serial = $pick('serial_number');
        $isDevice = in_array($category, ['smartphone', 'tablet', 'notebook', 'smartwatch'], true)
            || $imei || $this->consignment_item_id;

        if (! $isDevice) {
            return null;
        }

        $condition = $pick('condition');
        $battery = $pick('battery_health');
        $name = mb_strtolower($this->product_name);
        // Não repete armazenamento/cor quando o nome do produto já traz
        $notInName = fn (?string $v) => $v && ! str_contains($name, mb_strtolower($v)) ? $v : null;

        return [
            'storage' => $notInName($pick('storage')),
            'color' => $notInName($pick('color')),
            'is_used' => in_array($condition, ['used', 'refurbished'], true),
            'condition_label' => match ($condition) {
                'used' => 'Seminovo',
                'refurbished' => 'Recondicionado',
                default => null,
            },
            'battery' => $battery !== null && $battery !== '' ? (int) $battery : null,
            'imei' => $imei,
            'serial' => $imei ? null : $serial,
        ];
    }

    /**
     * Retorna o SKU do produto do snapshot
     */
    public function getProductSkuAttribute(): string
    {
        return $this->product_snapshot['sku'] ?? $this->product?->sku ?? '-';
    }

    /**
     * Custo unitário do produto no momento da venda.
     * Primeiro tenta o campo direto, depois faz fallback para o snapshot (vendas antigas).
     */
    public function getCostPriceValueAttribute(): float
    {
        if ($this->attributes['cost_price'] !== null) {
            return (float) $this->attributes['cost_price'];
        }

        return (float) ($this->product_snapshot['cost_price'] ?? 0);
    }

    /**
     * Custo financeiro: usado para cálculo de CMV e lucro.
     * Fallback para cost_price quando null (vendas antigas).
     */
    public function getFinancialCostValueAttribute(): float
    {
        if (isset($this->attributes['financial_cost']) && $this->attributes['financial_cost'] !== null) {
            return (float) $this->attributes['financial_cost'];
        }

        return $this->cost_price_value;
    }

    /**
     * Custo comissão: usado para cálculo de comissão do vendedor.
     * Fallback para cost_price quando null (vendas antigas).
     */
    public function getCommissionCostValueAttribute(): float
    {
        if (isset($this->attributes['commission_cost']) && $this->attributes['commission_cost'] !== null) {
            return (float) $this->attributes['commission_cost'];
        }

        return $this->cost_price_value;
    }

    public function getFormattedFinancialCostAttribute(): string
    {
        return 'R$ ' . number_format($this->financial_cost_value, 2, ',', '.');
    }

    public function getFormattedCommissionCostAttribute(): string
    {
        return 'R$ ' . number_format($this->commission_cost_value, 2, ',', '.');
    }

    /**
     * Retorna o label da origem do fornecedor
     */
    public function getSupplierOriginLabelAttribute(): string
    {
        return match ($this->supplier_origin) {
            'br' => 'Brasil',
            'py' => 'Paraguai',
            default => '-',
        };
    }

    /**
     * Calcula o valor do frete baseado no tipo
     */
    public function getFreightAmountCalculatedAttribute(): float
    {
        $costPrice = $this->cost_price_value;
        $freightValue = (float) ($this->attributes['freight_value'] ?? 0);

        return match ($this->freight_type) {
            'percentage' => $costPrice * ($freightValue / 100),
            'fixed' => $freightValue,
            default => 0,
        };
    }

    /**
     * Custo total real: financial_cost + frete.
     * Usa financial_cost (que faz fallback p/ cost_price em vendas antigas).
     */
    public function getTotalCostValueAttribute(): float
    {
        if ($this->attributes['total_cost'] !== null && (float) $this->attributes['total_cost'] > 0) {
            return (float) $this->attributes['total_cost'];
        }

        return $this->financial_cost_value + $this->freight_amount_calculated;
    }

    /**
     * Lucro do item: (preço venda - custo total financeiro) * quantidade
     */
    public function getItemProfitAttribute(): float
    {
        return ((float) $this->unit_price - $this->total_cost_value) * $this->quantity;
    }

    public function getFormattedCostPriceAttribute(): string
    {
        return 'R$ ' . number_format($this->cost_price_value, 2, ',', '.');
    }

    public function getFormattedFreightAmountAttribute(): string
    {
        return 'R$ ' . number_format((float) ($this->attributes['freight_amount'] ?? 0), 2, ',', '.');
    }

    public function getFormattedTotalCostAttribute(): string
    {
        return 'R$ ' . number_format($this->total_cost_value, 2, ',', '.');
    }

    public function getFormattedItemProfitAttribute(): string
    {
        return 'R$ ' . number_format($this->item_profit, 2, ',', '.');
    }
}
