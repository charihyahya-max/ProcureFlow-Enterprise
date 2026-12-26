<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RequestForQuotation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'purchase_request_id', 'branch_id',
        'created_by', 'reference', 'title', 'description',
        'status', 'issued_at', 'closing_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'closing_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RfqItem::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'rfq_supplier')
            ->withPivot(['status', 'invited_at', 'responded_at'])
            ->withTimestamps();
    }
}