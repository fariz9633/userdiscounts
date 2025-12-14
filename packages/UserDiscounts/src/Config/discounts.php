<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Discount Stacking Order
    |--------------------------------------------------------------------------
    |
    | Determines how multiple discounts are stacked when applied to an amount.
    | Options: 'priority' (use discount priority field), 'sequential' (apply in order given)
    |
    */
    'stacking_order' => env('DISCOUNT_STACKING_ORDER', 'priority'),

    /*
    |--------------------------------------------------------------------------
    | Maximum Percentage Cap
    |--------------------------------------------------------------------------
    |
    | The maximum total percentage discount that can be applied.
    | Set to null for no cap. Value should be between 0 and 100.
    |
    */
    'max_percentage_cap' => env('DISCOUNT_MAX_PERCENTAGE_CAP', 100),

    /*
    |--------------------------------------------------------------------------
    | Rounding Mode
    |--------------------------------------------------------------------------
    |
    | How to round the final discounted amount.
    | Options: 'round', 'floor', 'ceil'
    | Precision: number of decimal places (default: 2)
    |
    */
    'rounding' => [
        'mode' => env('DISCOUNT_ROUNDING_MODE', 'round'),
        'precision' => env('DISCOUNT_ROUNDING_PRECISION', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stacking Strategy
    |--------------------------------------------------------------------------
    |
    | How to calculate stacked discounts.
    | 'additive': Add all percentage discounts together (e.g., 10% + 20% = 30%)
    | 'multiplicative': Apply discounts sequentially (e.g., 10% then 20% on remainder)
    |
    */
    'stacking_strategy' => env('DISCOUNT_STACKING_STRATEGY', 'multiplicative'),

    /*
    |--------------------------------------------------------------------------
    | Concurrency Lock Timeout
    |--------------------------------------------------------------------------
    |
    | Timeout in seconds for acquiring locks during concurrent discount application.
    | This prevents race conditions when multiple requests try to apply discounts.
    |
    */
    'lock_timeout' => env('DISCOUNT_LOCK_TIMEOUT', 10),
];

