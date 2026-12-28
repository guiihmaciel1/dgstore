<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Models;

use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lista de produtos colada de um fornecedor. A mais recente é a situação atual dele.
 */
class SupplierList extends Model
{
    use HasUlids;

    protected $fillable = [
        'supplier_id',
        'user_id',
        'raw_text',
        'is_partial',
        'exchange_rate',
        'counts',
    ];

    protected function casts(): array
    {
        return [
            'is_partial' => 'boolean',
            'exchange_rate' => 'decimal:4',
            'counts' => 'array',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierListItem::class)->orderBy('id');
    }
}
