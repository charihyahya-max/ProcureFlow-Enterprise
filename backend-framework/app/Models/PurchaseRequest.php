<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequest extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'branch_id',
        'department_id',
        'reference',
        'title',
        'description',
        'requester_id',
        'amount',
        'currency',
        'status',
        'priority',
        'needed_by',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'needed_by' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(
            PurchaseRequestApproval::class,
            'purchase_request_id'
        )->orderBy('step_order');
    }
}
