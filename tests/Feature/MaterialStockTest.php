<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockLog;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialStockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Unit $piece;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        $this->piece = Unit::create(['name' => 'piece', 'symbol' => 'pc', 'allow_decimal' => false]);
    }

    private function material(float $stock): Material
    {
        return Material::create([
            'name' => 'Bolt',
            'unit_id' => $this->piece->id,
            'stock' => $stock,
            'threshold' => 5,
            'is_composite' => false,
        ]);
    }

    private function updatePayload(Material $material, array $overrides = []): array
    {
        return array_merge([
            'name' => $material->name,
            'unit_id' => $material->unit_id,
            'stock' => (float) $material->stock,
            'threshold' => (float) $material->threshold,
            'original_stock' => (float) $material->stock,
        ], $overrides);
    }

    public function test_editing_stock_is_logged_as_an_adjustment(): void
    {
        $material = $this->material(40);

        $this->actingAs($this->admin)
            ->put("/materials/{$material->id}", $this->updatePayload($material, ['stock' => 35]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(35.0, (float) $material->fresh()->stock, 0.0001);

        $log = StockLog::sole();
        $this->assertSame('adjust', $log->type);
        $this->assertEqualsWithDelta(5.0, (float) $log->qty, 0.0001);
        $this->assertEqualsWithDelta(40.0, (float) $log->before_stock, 0.0001);
    }

    public function test_an_edit_does_not_overwrite_stock_changed_after_the_form_was_opened(): void
    {
        $material = $this->material(40);
        $payload = $this->updatePayload($material, ['stock' => 50]);

        // An order deducts stock while the edit form is open
        $material->update(['stock' => 30]);

        $this->actingAs($this->admin)
            ->put("/materials/{$material->id}", $payload)
            ->assertSessionHasErrors('stock');

        $this->assertEqualsWithDelta(30.0, (float) $material->fresh()->stock, 0.0001);
        $this->assertSame(0, StockLog::count());
    }

    public function test_editing_other_fields_keeps_stock_changed_by_an_order(): void
    {
        $material = $this->material(40);
        $payload = $this->updatePayload($material, ['threshold' => 8]);

        $material->update(['stock' => 30]);

        $this->actingAs($this->admin)
            ->put("/materials/{$material->id}", $payload)
            ->assertSessionHasNoErrors();

        $fresh = $material->fresh();
        $this->assertEqualsWithDelta(30.0, (float) $fresh->stock, 0.0001);
        $this->assertEqualsWithDelta(8.0, (float) $fresh->threshold, 0.0001);
    }

    public function test_adding_stock_logs_the_change(): void
    {
        $material = $this->material(10);

        $this->actingAs($this->admin)
            ->post("/materials/{$material->id}/stock/add", ['qty' => 15, 'reason' => 'Delivery'])
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(25.0, (float) $material->fresh()->stock, 0.0001);
        $this->assertSame('Delivery', StockLog::sole()->reason);
    }

    public function test_whole_number_units_reject_fractional_stock_additions(): void
    {
        $material = $this->material(10);

        $this->actingAs($this->admin)
            ->post("/materials/{$material->id}/stock/add", ['qty' => 1.5])
            ->assertSessionHasErrors('qty');

        $this->assertEqualsWithDelta(10.0, (float) $material->fresh()->stock, 0.0001);
    }

    public function test_stock_additions_cannot_overflow_the_stock_column(): void
    {
        $material = $this->material(999999000);

        $this->actingAs($this->admin)
            ->post("/materials/{$material->id}/stock/add", ['qty' => 5000])
            ->assertSessionHasErrors('qty');

        $this->assertEqualsWithDelta(999999000.0, (float) $material->fresh()->stock, 0.0001);
    }

    public function test_deleting_a_product_used_by_orders_keeps_its_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/rack.png', 'image');

        $product = Product::create(['name' => 'Rack', 'image_path' => 'products/rack.png']);
        $order = Order::create(['order_no' => 'ORD-TEST-1', 'placed_by' => $this->admin->id, 'status' => 'Received', 'placed_at' => now()]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1]);

        $this->actingAs($this->admin)
            ->delete("/products/{$product->id}")
            ->assertSessionHas('error');

        $this->assertNotNull($product->fresh());
        Storage::disk('public')->assertExists('products/rack.png');
    }

    public function test_composite_materials_are_not_counted_as_low_stock(): void
    {
        $this->material(2); // raw, below its threshold of 5
        Material::create(['name' => 'Tray', 'unit_id' => $this->piece->id, 'stock' => 0, 'threshold' => 0, 'is_composite' => true]);

        $this->assertSame(['Bolt'], Material::lowStock()->pluck('name')->all());

        $this->actingAs($this->admin)
            ->get('/materials?filter=low')
            ->assertOk()
            ->assertSee('Bolt')
            ->assertDontSee('Tray');
    }
}
