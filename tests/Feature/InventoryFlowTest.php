<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_page_returns_200(): void
    {
        $response = $this->get(route('inventory.products'));

        $response->assertStatus(200);
        $response->assertSee('المنتجات');
    }

    public function test_create_product_via_post_works(): void
    {
        $response = $this->post(route('inventory.products.store'), [
            'sku' => 'PRD-100',
            'name' => 'شاشة سامسونج 24',
            'category' => 'أجهزة',
            'unit' => 'قطعة',
            'cost_price' => 450,
            'sale_price' => 649,
            'vat_rate' => 15,
            'reorder_level' => 5,
            'is_active' => 1,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('products', [
            'sku' => 'PRD-100',
            'name' => 'شاشة سامسونج 24',
            'cost_price' => 450,
            'sale_price' => 649,
        ]);

        $product = Product::where('sku', 'PRD-100')->firstOrFail();
        $this->get(route('inventory.products.show', $product))->assertStatus(200);
        $this->get(route('inventory.warehouses'))->assertStatus(200);
        $this->get(route('inventory.movements'))->assertStatus(200);
    }

    public function test_create_product_without_sku_generates_one(): void
    {
        $response = $this->post(route('inventory.products.store'), [
            'name' => 'كرسي مكتب',
            'cost_price' => 300,
            'sale_price' => 450,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('products', ['name' => 'كرسي مكتب']);
        $this->assertNotNull(Product::where('name', 'كرسي مكتب')->firstOrFail()->sku);
    }

    public function test_edit_product_via_put_works(): void
    {
        $product = Product::create([
            'sku' => 'PRD-200',
            'name' => 'ماوس لاسلكي',
            'cost_price' => 45,
            'sale_price' => 79,
        ]);

        $response = $this->put(route('inventory.products.update', $product), [
            'sku' => 'PRD-200',
            'name' => 'ماوس لاسلكي برو',
            'cost_price' => 50,
            'sale_price' => 89,
            'is_active' => 1,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'ماوس لاسلكي برو',
            'cost_price' => 50,
        ]);
    }
}
