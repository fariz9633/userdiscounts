<?php

namespace UserDiscounts\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use UserDiscounts\Tests\TestCase;
use UserDiscounts\Tests\Fixtures\User;
use UserDiscounts\Models\Discount;
use UserDiscounts\Models\UserDiscount;
use UserDiscounts\Models\DiscountAudit;
use UserDiscounts\Services\DiscountService;
use UserDiscounts\Events\DiscountAssigned;
use UserDiscounts\Events\DiscountRevoked;
use UserDiscounts\Events\DiscountApplied;
use Illuminate\Support\Facades\Event;

class DiscountServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $service;
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Create users table migration
        $this->loadLaravelMigrations(['--database' => 'testing']);

        $this->service = new DiscountService();

        // Create a test user
        $this->user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);
    }

    /** @test */
    public function it_can_assign_discount_to_user()
    {
        Event::fake();

        $discount = Discount::create([
            'code' => 'TEST10',
            'name' => '10% Off',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
        ]);

        $userDiscount = $this->service->assign($this->user->id, $discount->id);

        $this->assertInstanceOf(UserDiscount::class, $userDiscount);
        $this->assertEquals($this->user->id, $userDiscount->user_id);
        $this->assertEquals($discount->id, $userDiscount->discount_id);
        $this->assertEquals(0, $userDiscount->usage_count);
        $this->assertNull($userDiscount->revoked_at);

        // Check audit
        $this->assertDatabaseHas('discount_audits', [
            'user_id' => $this->user->id,
            'discount_id' => $discount->id,
            'action' => 'assigned',
        ]);

        Event::assertDispatched(DiscountAssigned::class);
    }

    /** @test */
    public function it_can_revoke_discount_from_user()
    {
        Event::fake();

        $discount = Discount::create([
            'code' => 'TEST10',
            'name' => '10% Off',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
        ]);

        $this->service->assign($this->user->id, $discount->id);
        $result = $this->service->revoke($this->user->id, $discount->id);

        $this->assertTrue($result);

        $userDiscount = UserDiscount::where('user_id', $this->user->id)
            ->where('discount_id', $discount->id)
            ->first();

        $this->assertNotNull($userDiscount->revoked_at);

        // Check audit
        $this->assertDatabaseHas('discount_audits', [
            'user_id' => $this->user->id,
            'discount_id' => $discount->id,
            'action' => 'revoked',
        ]);

        Event::assertDispatched(DiscountRevoked::class);
    }

    /** @test */
    public function it_returns_eligible_discounts_for_user()
    {
        $activeDiscount = Discount::create([
            'code' => 'ACTIVE10',
            'name' => '10% Off',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
            'priority' => 10,
        ]);

        $inactiveDiscount = Discount::create([
            'code' => 'INACTIVE20',
            'name' => '20% Off',
            'type' => 'percentage',
            'value' => 20,
            'is_active' => false,
            'priority' => 5,
        ]);

        $this->service->assign($this->user->id, $activeDiscount->id);
        $this->service->assign($this->user->id, $inactiveDiscount->id);

        $eligible = $this->service->eligibleFor($this->user->id);

        $this->assertCount(1, $eligible);
        $this->assertEquals($activeDiscount->id, $eligible->first()->id);
    }

    /** @test */
    public function it_excludes_expired_discounts_from_eligible()
    {
        $expiredDiscount = Discount::create([
            'code' => 'EXPIRED10',
            'name' => '10% Off',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
            'expires_at' => now()->subDay(),
        ]);

        $this->service->assign($this->user->id, $expiredDiscount->id);

        $eligible = $this->service->eligibleFor($this->user->id);

        $this->assertCount(0, $eligible);
    }

    /** @test */
    public function it_enforces_usage_cap()
    {
        $discount = Discount::create([
            'code' => 'LIMITED',
            'name' => 'Limited Use',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
            'max_usage_per_user' => 2,
        ]);

        $this->service->assign($this->user->id, $discount->id);

        // Apply twice (should work)
        $this->service->apply($this->user->id, 100);
        $this->service->apply($this->user->id, 100);

        // Check usage count
        $userDiscount = UserDiscount::where('user_id', $this->user->id)
            ->where('discount_id', $discount->id)
            ->first();

        $this->assertEquals(2, $userDiscount->usage_count);

        // Should not be eligible anymore
        $eligible = $this->service->eligibleFor($this->user->id);
        $this->assertCount(0, $eligible);
    }

    /** @test */
    public function it_applies_percentage_discount_correctly()
    {
        Event::fake();

        $discount = Discount::create([
            'code' => 'PERCENT20',
            'name' => '20% Off',
            'type' => 'percentage',
            'value' => 20,
            'is_active' => true,
        ]);

        $this->service->assign($this->user->id, $discount->id);

        $result = $this->service->apply($this->user->id, 100);

        $this->assertEquals(100, $result['original_amount']);
        $this->assertEquals(80, $result['final_amount']);
        $this->assertEquals(20, $result['discount_amount']);
        $this->assertCount(1, $result['applied_discounts']);

        Event::assertDispatched(DiscountApplied::class);
    }

    /** @test */
    public function it_applies_fixed_discount_correctly()
    {
        $discount = Discount::create([
            'code' => 'FIXED15',
            'name' => '$15 Off',
            'type' => 'fixed',
            'value' => 15,
            'is_active' => true,
        ]);

        $this->service->assign($this->user->id, $discount->id);

        $result = $this->service->apply($this->user->id, 100);

        $this->assertEquals(100, $result['original_amount']);
        $this->assertEquals(85, $result['final_amount']);
        $this->assertEquals(15, $result['discount_amount']);
    }

    /** @test */
    public function it_stacks_multiple_discounts_multiplicatively()
    {
        config(['discounts.stacking_strategy' => 'multiplicative']);

        $discount1 = Discount::create([
            'code' => 'FIRST10',
            'name' => '10% Off',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
            'priority' => 10,
        ]);

        $discount2 = Discount::create([
            'code' => 'SECOND20',
            'name' => '20% Off',
            'type' => 'percentage',
            'value' => 20,
            'is_active' => true,
            'priority' => 5,
        ]);

        $this->service->assign($this->user->id, $discount1->id);
        $this->service->assign($this->user->id, $discount2->id);

        $result = $this->service->apply($this->user->id, 100);

        // First: 100 - 10% = 90
        // Second: 90 - 20% = 72
        $this->assertEquals(100, $result['original_amount']);
        $this->assertEquals(72, $result['final_amount']);
        $this->assertCount(2, $result['applied_discounts']);
    }

    /** @test */
    public function it_respects_priority_order()
    {
        config(['discounts.stacking_order' => 'priority']);

        $lowPriority = Discount::create([
            'code' => 'LOW',
            'name' => 'Low Priority',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
            'priority' => 1,
        ]);

        $highPriority = Discount::create([
            'code' => 'HIGH',
            'name' => 'High Priority',
            'type' => 'percentage',
            'value' => 20,
            'is_active' => true,
            'priority' => 10,
        ]);

        $this->service->assign($this->user->id, $lowPriority->id);
        $this->service->assign($this->user->id, $highPriority->id);

        $result = $this->service->apply($this->user->id, 100);

        // High priority should be applied first
        $this->assertEquals($highPriority->id, $result['applied_discounts'][0]['discount_id']);
        $this->assertEquals($lowPriority->id, $result['applied_discounts'][1]['discount_id']);
    }

    /** @test */
    public function it_does_not_apply_revoked_discounts()
    {
        $discount = Discount::create([
            'code' => 'REVOKED',
            'name' => 'Revoked Discount',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
        ]);

        $this->service->assign($this->user->id, $discount->id);
        $this->service->revoke($this->user->id, $discount->id);

        $result = $this->service->apply($this->user->id, 100);

        $this->assertEquals(100, $result['final_amount']);
        $this->assertCount(0, $result['applied_discounts']);
    }

    /** @test */
    public function it_creates_audit_records_on_apply()
    {
        $discount = Discount::create([
            'code' => 'AUDIT',
            'name' => 'Audit Test',
            'type' => 'percentage',
            'value' => 10,
            'is_active' => true,
        ]);

        $this->service->assign($this->user->id, $discount->id);
        $this->service->apply($this->user->id, 100);

        $this->assertDatabaseHas('discount_audits', [
            'user_id' => $this->user->id,
            'discount_id' => $discount->id,
            'action' => 'applied',
            'original_amount' => 100,
            'discount_amount' => 10,
            'final_amount' => 90,
        ]);
    }

    /** @test */
    public function it_prevents_negative_final_amount()
    {
        $discount = Discount::create([
            'code' => 'HUGE',
            'name' => 'Huge Discount',
            'type' => 'fixed',
            'value' => 200,
            'is_active' => true,
        ]);

        $this->service->assign($this->user->id, $discount->id);
        $result = $this->service->apply($this->user->id, 50);

        $this->assertEquals(0, $result['final_amount']);
        $this->assertGreaterThanOrEqual(0, $result['final_amount']);
    }
}
