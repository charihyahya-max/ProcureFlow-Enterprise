<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'request_for_quotation_id', 'supplier_id',
        'reference', 'status', 'total_amount', 'currency',
        'payment_terms', 'delivery_days', 'valid_until',
        'submitted_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:4',
            'valid_until' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(RequestForQuotation::class, 'request_for_quotation_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }
}