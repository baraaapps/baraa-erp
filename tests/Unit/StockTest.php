<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;
    private Product $product;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stock = app(StockService::class);

        $this->warehouse = Warehouse::create([
            'name' => 'المستودع الرئيسي — الرياض',
            'city' => 'الرياض',
        ]);

        $this->product = Product::create([
            'sku' => 'PRD-001',
            'name' => 'لابتوب HP 250',
            'cost_price' => 2200,
            'sale_price' => 2999,
            'reorder_level' => 5,
        ]);
    }

    public function test_in_and_out_movements_calculate_current_stock(): void
    {
        $this->assertSame(0, $this->stock->currentStock($this->product->id));

        $this->stock->move($this->product->id, $this->warehouse->id, 20, 'in', 'opening', 0, 2200.00);
        $this->assertSame(20, $this->stock->currentStock($this->product->id));
        $this->assertSame(20, $this->stock->currentStock($this->product->id, $this->warehouse->id));

        $this->stock->move($this->product->id, $this->warehouse->id, 7, 'out', 'sale', 1);
        $this->assertSame(13, $this->stock->currentStock($this->product->id));
        $this->assertSame(13, $this->product->fresh()->currentStock());

        // Stock is tracked per warehouse.
        $other = Warehouse::create(['name' => 'مستودع جدة', 'city' => 'جدة']);
        $this->assertSame(0, $this->stock->currentStock($this->product->id, $other->id));
    }

    public function test_out_below_zero_throws_invalid_argument_exception(): void
    {
        $this->stock->move($this->product->id, $this->warehouse->id, 5, 'in', 'opening', 0, 2200.00);

        $this->expectException(InvalidArgumentException::class);
        $this->stock->move($this->product->id, $this->warehouse->id, 6, 'out', 'sale', 1);
    }

    public function test_out_with_no_stock_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->stock->move($this->product->id, $this->warehouse->id, 1, 'out', 'sale', 1);
    }

    public function test_zero_or_negative_quantity_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->stock->move($this->product->id, $this->warehouse->id, 0, 'in', 'opening', 0);
    }

    public function test_invalid_type_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->stock->move($this->product->id, $this->warehouse->id, 1, 'adjust', 'opening', 0);
    }

    public function test_stock_value_uses_cost_price(): void
    {
        $this->stock->move($this->product->id, $this->warehouse->id, 20, 'in', 'opening', 0, 2200.00);

        $second = Product::create([
            'sku' => 'PRD-002',
            'name' => 'ماوس لاسلكي',
            'cost_price' => 45,
            'sale_price' => 79,
            'reorder_level' => 5,
        ]);
        $this->stock->move($second->id, $this->warehouse->id, 50, 'in', 'opening', 0, 45.00);

        // 20 * 2200 + 50 * 45 = 44000 + 2250 = 46250
        $this->assertSame(46250.0, $this->stock->stockValue());
        $this->assertSame(44000.0, $this->product->fresh()->stockValue());
    }

    public function test_low_stock_products(): void
    {
        // No stock yet: 0 <= reorder_level 5, so both products are low.
        $second = Product::create([
            'sku' => 'PRD-002',
            'name' => 'ماوس لاسلكي',
            'cost_price' => 45,
            'sale_price' => 79,
            'reorder_level' => 10,
        ]);

        $low = $this->stock->lowStockProducts();
        $this->assertTrue($low->contains('id', $this->product->id));
        $this->assertTrue($low->contains('id', $second->id));

        // Bring the first product above its reorder level; it drops out.
        $this->stock->move($this->product->id, $this->warehouse->id, 20, 'in', 'opening', 0, 2200.00);
        $low = $this->stock->lowStockProducts();
        $this->assertFalse($low->contains('id', $this->product->id));
        $this->assertTrue($low->contains('id', $second->id));

        // Exactly at the reorder level still counts as low (<=).
        $this->stock->move($second->id, $this->warehouse->id, 10, 'in', 'opening', 0, 45.00);
        $this->assertTrue($this->stock->lowStockProducts()->contains('id', $second->id));
    }
}
