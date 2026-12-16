<?php

declare(strict_types=1);

namespace App\Domain\Product\Models;

use App\Domain\Checklist\Models\DeviceChecklist;
use App\Domain\Product\Enums\ProductCategory;
use App\Domain\Product\Enums\ProductCondition;
use App\Domain\Sale\Models\SaleItem;
use App\Domain\Sale\Models\TradeIn;
use App\Domain\Stock\Models\StockMovement;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;

class Product extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'name',
        'sku',
        'category',
        'model',
        'storage',
        'color',
        'condition',
        'imei',
        'imei2',
        'serial_number',
        'model_number',
        'part_number',
        'cost_price',
        'sale_price',
        'resale_price',
        'stock_quantity',
        'min_stock_alert',
        'supplier',
        'notes',
        'has_box',
        'has_cable',
        'battery_health',
        'device_details',
        'active',
        'reserved',
        'reserved_by',
        'checklist_id',
    ];

    protected function casts(): array
    {
        return [
            'category' => ProductCategory::class,
            'condition' => ProductCondition::class,
            'has_box' => 'boolean',
            'has_cable' => 'boolean',
            'battery_health' => 'integer',
            'device_details' => 'array',
            'cost_price' => 'decimal:2',
            'repair_cost' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'resale_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'min_stock_alert' => 'integer',
            'active' => 'boolean',
            'reserved' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    // Relacionamentos

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(DeviceChecklist::class, 'checklist_id');
    }

    /**
     * Trade-in que originou este produto (se aplicável).
     */
    public function tradeIn(): HasOne
    {
        return $this->hasOne(TradeIn::class, 'product_id');
    }

    public function repairs(): HasMany
    {
        return $this->hasMany(ProductRepair::class)->latest('sent_at');
    }

    public function openRepair(): HasOne
    {
        return $this->hasOne(ProductRepair::class)->whereNull('returned_at');
    }

    // Scopes

    public function scopeInRepair(Builder $query): Builder
    {
        return $query->whereHas('openRepair');
    }

    public function scopeNotInRepair(Builder $query): Builder
    {
        return $query->whereDoesntHave('openRepair');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeIphones(Builder $query): Builder
    {
        return $query->where('category', ProductCategory::Smartphone);
    }

    public function scopeAccessories(Builder $query): Builder
    {
        return $query->where('category', ProductCategory::Accessory);
    }

    public function scopeServices(Builder $query): Builder
    {
        return $query->where('category', ProductCategory::Service);
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock_quantity', '<=', 'min_stock_alert');
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('stock_quantity', '>', 0);
    }

    // Métodos auxiliares

    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->min_stock_alert;
    }

    public function isOutOfStock(): bool
    {
        return $this->stock_quantity <= 0;
    }

    public function isIphone(): bool
    {
        return $this->category === ProductCategory::Smartphone;
    }

    /**
     * Verifica se o produto foi originado de um trade-in.
     */
    public function isFromTradeIn(): bool
    {
        return $this->tradeIn()->exists();
    }

    public function isInRepair(): bool
    {
        return $this->openRepair !== null;
    }

    public function canGoToRepair(): bool
    {
        return in_array($this->category->group(), ['Celulares', 'Eletrônicos'], true);
    }

    /**
     * Custo final = custo de compra + custos de assistência acumulados.
     * Base para lucro e comissão na venda.
     */
    public function getFinalCostAttribute(): ?float
    {
        if ($this->cost_price === null && (float) $this->repair_cost <= 0) {
            return null;
        }

        return round((float) $this->cost_price + (float) $this->repair_cost, 2);
    }

    public function getFormattedCostPriceAttribute(): string
    {
        if ($this->cost_price === null) {
            return '-';
        }

        return 'R$ ' . number_format((float) $this->cost_price, 2, ',', '.');
    }

    public function getFullNameAttribute(): string
    {
        $parts = [$this->name];

        if ($this->storage) {
            $parts[] = $this->storage;
        }

        if ($this->color) {
            $parts[] = $this->color;
        }

        return implode(' - ', $parts);
    }

    /**
     * Retorna um snapshot do produto para ser salvo na venda
     */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'category' => $this->category->value,
            'model' => $this->model,
            'storage' => $this->storage,
            'color' => $this->color,
            'condition' => $this->condition->value,
            'imei' => $this->imei,
            'serial_number' => $this->serial_number,
            'battery_health' => $this->battery_health,
            'cost_price' => $this->cost_price,
            'repair_cost' => $this->repair_cost,
            'final_cost' => $this->final_cost,
            'sale_price' => $this->sale_price,
            'resale_price' => $this->resale_price,
        ];
    }
}
