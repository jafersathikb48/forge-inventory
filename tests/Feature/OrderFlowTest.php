<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Material;
use App\Models\MaterialComponent;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLog;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->operator = User::factory()->create();
        $this->operator->assignRole('Operator');

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    private function material(string $name, float $stock, float $threshold = 0, bool $composite = false, bool $decimal = true): Material
    {
        $unit = Unit::firstOrCreate(
            ['symbol' => $decimal ? 'kg' : 'pc'],
            ['name' => $decimal ? 'kilogram' : 'piece', 'allow_decimal' => $decimal],
        );

        return Material::create([
            'name' => $name,
            'unit_id' => $unit->id,
            'stock' => $stock,
            'threshold' => $threshold,
            'is_composite' => $composite,
        ]);
    }

    public function test_placing_an_order_deducts_expanded_stock_and_numbers_the_order(): void
    {
        $steel = $this->material('Steel', 100, 10);
        $frame = $this->material('Frame', 0, 0, true);
        MaterialComponent::create(['parent_material_id' => $frame->id, 'child_material_id' => $steel->id, 'qty_per_parent' => 2.5]);

        $product = Product::create(['name' => 'Rack']);
        $product->materials()->attach($frame->id, ['qty_per_product' => 2]);

        $this->actingAs($this->operator)
            ->post('/orders', ['product_id' => $product->id, 'quantity' => 3])
            ->assertRedirect(route('orders.index'))
            ->assertSessionHas('success');

        // 3 racks x 2 frames x 2.5 steel = 15
        $this->assertEqualsWithDelta(85.0, (float) $steel->fresh()->stock, 0.0001);

        $order = Order::sole();
        $this->assertSame('ORD-'.now()->format('Y').'-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT), $order->order_no);
        $this->assertSame(1, StockLog::where('order_id', $order->id)->count());
    }

    public function test_an_order_is_refused_when_a_composite_in_the_bom_has_no_components(): void
    {
        $bolt = $this->material('Bolt', 50);
        $tray = $this->material('Tray', 0, 0, true);

        $product = Product::create(['name' => 'Cabinet']);
        $product->materials()->attach($tray->id, ['qty_per_product' => 1]);
        $product->materials()->attach($bolt->id, ['qty_per_product' => 4]);

        $this->actingAs($this->operator)
            ->from('/orders/create')
            ->post('/orders', ['product_id' => $product->id, 'quantity' => 1])
            ->assertRedirect('/orders/create')
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertEqualsWithDelta(50.0, (float) $bolt->fresh()->stock, 0.0001);
    }

    public function test_an_order_quantity_with_more_than_three_decimals_is_rejected(): void
    {
        $steel = $this->material('Steel', 100);
        $product = Product::create(['name' => 'Rack']);
        $product->materials()->attach($steel->id, ['qty_per_product' => 1]);

        $this->actingAs($this->operator)
            ->post('/orders', ['product_id' => $product->id, 'quantity' => '0.0001'])
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, Order::count());
    }

    public function test_an_order_needing_a_fraction_of_a_whole_number_unit_is_refused(): void
    {
        $bolt = $this->material('Bolt', 50, 0, false, decimal: false);
        $product = Product::create(['name' => 'Bracket']);
        $product->materials()->attach($bolt->id, ['qty_per_product' => 3]);

        $this->actingAs($this->operator)
            ->post('/orders', ['product_id' => $product->id, 'quantity' => 0.5])
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertEqualsWithDelta(50.0, (float) $bolt->fresh()->stock, 0.0001);
    }

    public function test_a_blocked_order_stores_a_plain_text_notification_for_admins(): void
    {
        $steel = $this->material('Steel & Iron', 1);
        $product = Product::create(['name' => 'Rack <XL>']);
        $product->materials()->attach($steel->id, ['qty_per_product' => 5]);

        $this->actingAs($this->operator)
            ->post('/orders', ['product_id' => $product->id, 'quantity' => 1])
            ->assertSessionHas('error');

        $notification = AppNotification::where('user_id', $this->admin->id)->sole();

        $this->assertSame('order_blocked', $notification->type);
        $this->assertStringContainsString('Product: Rack <XL>', $notification->message);
        $this->assertStringContainsString('Steel & Iron', $notification->message);
        $this->assertStringNotContainsString('<b>', $notification->message);
        $this->assertSame(0, AppNotification::where('user_id', $this->operator->id)->count());
    }

    public function test_operators_cannot_manage_materials_or_users(): void
    {
        $material = $this->material('Steel', 10);

        $this->actingAs($this->operator)->get('/materials/create')->assertForbidden();
        $this->actingAs($this->operator)->post("/materials/{$material->id}/stock/add", ['qty' => 5])->assertForbidden();
        $this->actingAs($this->operator)->get('/users')->assertForbidden();
        $this->actingAs($this->admin)->get('/users')->assertForbidden();

        $this->assertEqualsWithDelta(10.0, (float) $material->fresh()->stock, 0.0001);
    }
}
