# User Discounts Package for Laravel 8

A reusable Laravel package for managing user-level discounts with deterministic stacking, usage caps, and comprehensive audit trails.

## Features

- ✅ **Assign & Revoke Discounts**: Easily assign or revoke discounts to/from users
- ✅ **Eligibility Checking**: Determine which discounts a user is eligible for
- ✅ **Discount Application**: Apply discounts to amounts with automatic calculation
- ✅ **Deterministic Stacking**: Configure how multiple discounts stack (priority-based or sequential)
- ✅ **Usage Caps**: Enforce per-user usage limits
- ✅ **Expiration Handling**: Automatic filtering of expired/inactive discounts
- ✅ **Audit Trail**: Complete history of all discount operations
- ✅ **Concurrency Safe**: Database locks prevent race conditions
- ✅ **Event System**: Events fired for all major operations
- ✅ **Configurable**: Flexible configuration for stacking, rounding, and caps
- ✅ **Fully Tested**: Comprehensive unit test suite included

## Requirements

- PHP ^7.3 or ^8.0
- Laravel ^8.0
- MySQL/MariaDB or compatible database

## Installation

### 1. Install via Composer

```bash
composer require userdiscounts/user-discounts
```

### 2. Publish Configuration (Optional)

```bash
php artisan vendor:publish --tag=discounts-config
```

### 3. Run Migrations

```bash
php artisan migrate
```

Or publish migrations first:

```bash
php artisan vendor:publish --tag=discounts-migrations
php artisan migrate
```

## Configuration

The package can be configured via `config/discounts.php`:

```php
return [
    // How to order discounts when stacking: 'priority' or 'sequential'
    'stacking_order' => 'priority',
    
    // Maximum total percentage discount (null = no cap)
    'max_percentage_cap' => 100,
    
    // Rounding configuration
    'rounding' => [
        'mode' => 'round',      // 'round', 'floor', or 'ceil'
        'precision' => 2,        // Decimal places
    ],
    
    // How to calculate stacked discounts
    // 'additive': 10% + 20% = 30%
    // 'multiplicative': 10% then 20% on remainder = 28%
    'stacking_strategy' => 'multiplicative',
    
    // Lock timeout for concurrent operations (seconds)
    'lock_timeout' => 10,
];
```

## Usage

### Basic Usage

```php
use UserDiscounts\Services\DiscountService;
use UserDiscounts\Models\Discount;

$discountService = app(DiscountService::class);
$userId = 1;

// Create a discount
$discount = Discount::create([
    'code' => 'SAVE20',
    'name' => '20% Off',
    'type' => 'percentage',
    'value' => 20,
    'is_active' => true,
    'priority' => 10,
]);

// Assign discount to user
$discountService->assign($userId, $discount->id);

// Check eligible discounts
$eligibleDiscounts = $discountService->eligibleFor($userId);

// Apply discounts to an amount
$result = $discountService->apply($userId, 100.00);
// Returns:
// [
//     'original_amount' => 100.00,
//     'final_amount' => 80.00,
//     'discount_amount' => 20.00,
//     'applied_discounts' => [...]
// ]

// Revoke discount
$discountService->revoke($userId, $discount->id);
```

### Creating Discounts

```php
// Percentage discount
$percentageDiscount = Discount::create([
    'code' => 'WELCOME10',
    'name' => 'Welcome Discount',
    'description' => '10% off for new users',
    'type' => 'percentage',
    'value' => 10,
    'priority' => 5,
    'is_active' => true,
]);

// Fixed amount discount
$fixedDiscount = Discount::create([
    'code' => 'FIXED15',
    'name' => '$15 Off',
    'type' => 'fixed',
    'value' => 15,
    'priority' => 3,
    'max_usage_per_user' => 3,  // Can only be used 3 times
    'is_active' => true,
]);

// Time-limited discount
$seasonalDiscount = Discount::create([
    'code' => 'SUMMER25',
    'name' => 'Summer Sale',
    'type' => 'percentage',
    'value' => 25,
    'priority' => 8,
    'is_active' => true,
    'starts_at' => '2024-06-01 00:00:00',
    'expires_at' => '2024-08-31 23:59:59',
]);
```

### Service Methods

#### `assign(int $userId, int $discountId): UserDiscount`

Assigns a discount to a user. If previously revoked, reactivates it.

```php
$userDiscount = $discountService->assign($userId, $discountId);
// Fires: DiscountAssigned event
// Creates: Audit record with action='assigned'
```

#### `revoke(int $userId, int $discountId): bool`

Revokes a discount from a user.

```php
$discountService->revoke($userId, $discountId);
// Fires: DiscountRevoked event
// Creates: Audit record with action='revoked'
```

#### `eligibleFor(int $userId): Collection`

Returns all discounts the user is eligible to use.

```php
$discounts = $discountService->eligibleFor($userId);
// Returns: Collection of Discount models
// Filters: Active, non-expired, non-revoked, under usage cap
// Sorted: By priority (descending)
```

#### `apply(int $userId, float $amount, array $discountIds = []): array`

Applies eligible discounts to an amount. Concurrency-safe.

```php
$result = $discountService->apply($userId, 100.00, [1, 2]);
// Returns:
// [
//     'original_amount' => 100.00,
//     'final_amount' => 72.00,
//     'discount_amount' => 28.00,
//     'applied_discounts' => [
//         ['id' => 1, 'code' => 'SAVE10', 'amount' => 10.00],
//         ['id' => 2, 'code' => 'SAVE20', 'amount' => 18.00]
//     ]
// ]
// Fires: DiscountApplied event for each discount
// Creates: Audit records with action='applied'
// Updates: usage_count for each discount
```

### Events

The package fires the following events:

#### `DiscountAssigned`
```php
Event::listen(DiscountAssigned::class, function ($event) {
    $event->userId;
    $event->discountId;
});
```

#### `DiscountRevoked`
```php
Event::listen(DiscountRevoked::class, function ($event) {
    $event->userId;
    $event->discountId;
});
```

#### `DiscountApplied`
```php
Event::listen(DiscountApplied::class, function ($event) {
    $event->userId;
    $event->discountId;
    $event->originalAmount;
    $event->discountAmount;
    $event->finalAmount;
});
```

### Audit Trail

All operations are logged in the `discount_audits` table:

```php
use UserDiscounts\Models\DiscountAudit;

// Get all audits for a user
$audits = DiscountAudit::where('user_id', $userId)->get();

// Get application history
$applications = DiscountAudit::applied()->get();

// Get assignment history
$assignments = DiscountAudit::assigned()->get();
```

## Database Schema

The package creates three tables:

- **discounts**: Discount definitions
- **user_discounts**: User-discount assignments with usage tracking
- **discount_audits**: Complete audit trail

See `database_schema.sql` for the full schema.

## Testing

Run the package tests:

```bash
cd packages/UserDiscounts
vendor/bin/phpunit
```

## Concurrency Safety

The package uses:
- **Cache locks** to prevent concurrent discount applications
- **Database row locks** (`lockForUpdate`) to prevent race conditions
- **Transactions** to ensure data consistency

## Stacking Strategies

### Multiplicative (Default)
Each discount applies to the remaining amount:
- 10% off $100 = $90
- Then 20% off $90 = $72
- Total discount: $28 (28%)

### Additive
Discounts are summed before applying:
- 10% + 20% = 30%
- 30% off $100 = $70
- Total discount: $30

## License

MIT License

## Support

For issues and questions, please open an issue on GitHub.


