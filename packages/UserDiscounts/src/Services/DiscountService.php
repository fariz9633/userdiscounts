<?php

namespace UserDiscounts\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use UserDiscounts\Models\Discount;
use UserDiscounts\Models\UserDiscount;
use UserDiscounts\Models\DiscountAudit;
use UserDiscounts\Events\DiscountAssigned;
use UserDiscounts\Events\DiscountRevoked;
use UserDiscounts\Events\DiscountApplied;

class DiscountService
{
    /**
     * Assign a discount to a user
     *
     * @param int $userId
     * @param int $discountId
     * @return UserDiscount
     */
    public function assign(int $userId, int $discountId): UserDiscount
    {
        $discount = Discount::findOrFail($discountId);

        $userDiscount = UserDiscount::firstOrCreate(
            [
                'user_id' => $userId,
                'discount_id' => $discountId,
            ],
            [
                'usage_count' => 0,
                'assigned_at' => now(),
                'revoked_at' => null,
            ]
        );

        // If it was previously revoked, reactivate it
        if ($userDiscount->revoked_at) {
            $userDiscount->update([
                'revoked_at' => null,
                'assigned_at' => now(),
            ]);
        }

        // Create audit record
        DiscountAudit::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'action' => 'assigned',
            'created_at' => now(),
        ]);

        // Fire event
        event(new DiscountAssigned($userId, $discount));

        return $userDiscount->fresh();
    }

    /**
     * Revoke a discount from a user
     *
     * @param int $userId
     * @param int $discountId
     * @return bool
     */
    public function revoke(int $userId, int $discountId): bool
    {
        $discount = Discount::findOrFail($discountId);
        
        $userDiscount = UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discountId)
            ->first();

        if (!$userDiscount || $userDiscount->revoked_at) {
            return false;
        }

        $userDiscount->update([
            'revoked_at' => now(),
        ]);

        // Create audit record
        DiscountAudit::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'action' => 'revoked',
            'created_at' => now(),
        ]);

        // Fire event
        event(new DiscountRevoked($userId, $discount));

        return true;
    }

    /**
     * Get all discounts a user is eligible for
     *
     * @param int $userId
     * @return \Illuminate\Support\Collection
     */
    public function eligibleFor(int $userId)
    {
        return UserDiscount::with('discount')
            ->where('user_id', $userId)
            ->active()
            ->get()
            ->filter(function ($userDiscount) {
                // Check if discount is valid (active and within date range)
                if (!$userDiscount->discount->isValid()) {
                    return false;
                }

                // Check if usage cap has been reached
                if ($userDiscount->hasReachedUsageCap()) {
                    return false;
                }

                return true;
            })
            ->pluck('discount')
            ->sortByDesc('priority')
            ->values();
    }

    /**
     * Apply discounts to an amount for a user
     *
     * @param int $userId
     * @param float $amount
     * @param array $discountIds Optional specific discount IDs to apply
     * @return array ['original_amount', 'final_amount', 'discount_amount', 'applied_discounts']
     */
    public function apply(int $userId, float $amount, array $discountIds = []): array
    {
        // Use cache lock to prevent concurrent application
        $lockKey = "discount_apply_{$userId}";
        $lock = Cache::lock($lockKey, config('discounts.lock_timeout', 10));

        try {
            $lock->block(config('discounts.lock_timeout', 10));

            return $this->applyDiscounts($userId, $amount, $discountIds);
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Internal method to apply discounts (called within lock)
     */
    protected function applyDiscounts(int $userId, float $amount, array $discountIds = []): array
    {
        $originalAmount = $amount;
        $eligibleDiscounts = $this->eligibleFor($userId);

        // Filter by specific discount IDs if provided
        if (!empty($discountIds)) {
            $eligibleDiscounts = $eligibleDiscounts->whereIn('id', $discountIds);
        }

        // Sort by stacking order
        $eligibleDiscounts = $this->sortByStackingOrder($eligibleDiscounts);

        $appliedDiscounts = [];
        $totalDiscountAmount = 0;

        DB::beginTransaction();
        try {
            $strategy = config('discounts.stacking_strategy', 'multiplicative');

            foreach ($eligibleDiscounts as $discount) {
                $discountAmount = $this->calculateDiscountAmount($discount, $amount);

                if ($discountAmount > 0) {
                    // Apply discount
                    if ($strategy === 'multiplicative') {
                        $amount -= $discountAmount;
                    }

                    $totalDiscountAmount += $discountAmount;

                    // Increment usage count with row locking to prevent race conditions
                    $userDiscount = UserDiscount::where('user_id', $userId)
                        ->where('discount_id', $discount->id)
                        ->lockForUpdate()
                        ->first();

                    if ($userDiscount) {
                        $userDiscount->increment('usage_count');
                    }

                    // Create audit record
                    DiscountAudit::create([
                        'user_id' => $userId,
                        'discount_id' => $discount->id,
                        'action' => 'applied',
                        'original_amount' => $originalAmount,
                        'discount_amount' => $discountAmount,
                        'final_amount' => $amount,
                        'created_at' => now(),
                    ]);

                    // Fire event
                    event(new DiscountApplied($userId, $discount, $originalAmount, $discountAmount, $amount));

                    $appliedDiscounts[] = [
                        'discount_id' => $discount->id,
                        'code' => $discount->code,
                        'name' => $discount->name,
                        'type' => $discount->type,
                        'value' => $discount->value,
                        'discount_amount' => $discountAmount,
                    ];
                }
            }

            // For additive strategy, apply total discount at once
            if ($strategy === 'additive' && $totalDiscountAmount > 0) {
                $amount = $originalAmount - $totalDiscountAmount;
            }

            // Apply max percentage cap
            $maxCap = config('discounts.max_percentage_cap');
            if ($maxCap !== null) {
                $maxDiscountAmount = ($originalAmount * $maxCap) / 100;
                if ($totalDiscountAmount > $maxDiscountAmount) {
                    $totalDiscountAmount = $maxDiscountAmount;
                    $amount = $originalAmount - $totalDiscountAmount;
                }
            }

            // Apply rounding
            $amount = $this->roundAmount($amount);
            $totalDiscountAmount = $this->roundAmount($totalDiscountAmount);

            // Ensure amount doesn't go negative
            if ($amount < 0) {
                $amount = 0;
            }

            DB::commit();

            return [
                'original_amount' => $this->roundAmount($originalAmount),
                'final_amount' => $amount,
                'discount_amount' => $totalDiscountAmount,
                'applied_discounts' => $appliedDiscounts,
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Calculate discount amount for a single discount
     */
    protected function calculateDiscountAmount(Discount $discount, float $amount): float
    {
        if ($discount->type === 'percentage') {
            return ($amount * $discount->value) / 100;
        } elseif ($discount->type === 'fixed') {
            return min($discount->value, $amount);
        }

        return 0;
    }

    /**
     * Sort discounts by stacking order
     */
    protected function sortByStackingOrder($discounts)
    {
        $order = config('discounts.stacking_order', 'priority');

        if ($order === 'priority') {
            return $discounts->sortByDesc('priority')->values();
        }

        return $discounts;
    }

    /**
     * Round amount based on configuration
     */
    protected function roundAmount(float $amount): float
    {
        $mode = config('discounts.rounding.mode', 'round');
        $precision = config('discounts.rounding.precision', 2);

        switch ($mode) {
            case 'floor':
                return floor($amount * pow(10, $precision)) / pow(10, $precision);
            case 'ceil':
                return ceil($amount * pow(10, $precision)) / pow(10, $precision);
            case 'round':
            default:
                return round($amount, $precision);
        }
    }
}

