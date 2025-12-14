<?php

namespace UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use UserDiscounts\Models\Discount;

class DiscountApplied
{
    use Dispatchable, SerializesModels;

    public $userId;
    public $discount;
    public $originalAmount;
    public $discountAmount;
    public $finalAmount;

    /**
     * Create a new event instance.
     *
     * @param int $userId
     * @param Discount $discount
     * @param float $originalAmount
     * @param float $discountAmount
     * @param float $finalAmount
     */
    public function __construct(
        int $userId,
        Discount $discount,
        float $originalAmount,
        float $discountAmount,
        float $finalAmount
    ) {
        $this->userId = $userId;
        $this->discount = $discount;
        $this->originalAmount = $originalAmount;
        $this->discountAmount = $discountAmount;
        $this->finalAmount = $finalAmount;
    }
}

