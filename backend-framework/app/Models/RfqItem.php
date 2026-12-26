<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqItem extends Model
{
    protected $fillable = [
        'request_for_quotation_id', 'description',
        'quantity', 'unit', 'specifications',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(RequestForQuotation::class, 'request_for_quotation_id');
    }

    public function quotationItems()
    {
        return $this->hasMany(QuotationItem::class);
    }
}