<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Models;

use App\Domain\Supplier\Enums\SupplierListItemStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierListItem extends Model
{
    use HasUlids;

    protected $fillable = [
        'supplier_list_id',
        'match_key',
        'category',
        'name',
        'price',
        'currency',
        'quantity',
        'available',
        'status',
        'previous_price',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'previous_price' => 'decimal:2',
            'quantity' => 'integer',
            'available' => 'boolean',
            'status' => SupplierListItemStatus::class,
            'last_seen_at' => 'datetime',
        ];
    }

    public function supplierList(): BelongsTo
    {
        return $this->belongsTo(SupplierList::class);
    }
}
