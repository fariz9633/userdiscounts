<?php

namespace UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountAudit extends Model
{
    const UPDATED_AT = null; // Only created_at, no updated_at

    protected $fillable = [
        'user_id',
        'discount_id',
        'action',
        'original_amount',
        'discount_amount',
        'final_amount',
        'metadata',
    ];

    protected $casts = [
        'original_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'final_amount' => 'decimal:2',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Get the user
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model', 'App\Models\User'));
    }

    /**
     * Get the discount
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * Scope to filter by action
     */
    public function scopeAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    /**
     * Scope to get assigned actions
     */
    public function scopeAssigned($query)
    {
        return $query->where('action', 'assigned');
    }

    /**
     * Scope to get revoked actions
     */
    public function scopeRevoked($query)
    {
        return $query->where('action', 'revoked');
    }

    /**
     * Scope to get applied actions
     */
    public function scopeApplied($query)
    {
        return $query->where('action', 'applied');
    }
}

