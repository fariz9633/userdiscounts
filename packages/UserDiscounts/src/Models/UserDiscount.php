<?php

namespace UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDiscount extends Model
{
    protected $fillable = [
        'user_id',
        'discount_id',
        'usage_count',
        'assigned_at',
        'revoked_at',
    ];

    protected $casts = [
        'usage_count' => 'integer',
        'assigned_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /**
     * Get the user that owns this discount assignment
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
     * Check if this discount assignment is active (not revoked)
     */
    public function isActive(): bool
    {
        return is_null($this->revoked_at);
    }

    /**
     * Check if usage cap has been reached
     */
    public function hasReachedUsageCap(): bool
    {
        $maxUsage = $this->discount->max_usage_per_user;
        
        // NULL means unlimited
        if (is_null($maxUsage)) {
            return false;
        }

        return $this->usage_count >= $maxUsage;
    }

    /**
     * Scope to get only active (not revoked) assignments
     */
    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }

    /**
     * Scope to get only revoked assignments
     */
    public function scopeRevoked($query)
    {
        return $query->whereNotNull('revoked_at');
    }
}

