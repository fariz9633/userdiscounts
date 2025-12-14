<?php

namespace UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use UserDiscounts\Models\Discount;

class DiscountAssigned
{
    use Dispatchable, SerializesModels;

    public $userId;
    public $discount;

    /**
     * Create a new event instance.
     *
     * @param int $userId
     * @param Discount $discount
     */
    public function __construct(int $userId, Discount $discount)
    {
        $this->userId = $userId;
        $this->discount = $discount;
    }
}

