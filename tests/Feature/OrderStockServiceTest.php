<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientStockException;
use App\Models\Material;
use App\Models\MaterialComponent;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLog;
use App\Models\Unit;
use App\Models\User;
use App\Services\OrderStockService;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStockServiceTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::create(['name' => 'piece', 'symbol' => 'pc', 'allow_decimal' => true]);
    }

    private function material(string $name, float $stock, float $threshold = 0, bool $composite = false): Material
    {
        return Material::create([
            'name' => $name,
            'unit_id' => $this->unit->id,
            'stock' => $stock,
            'threshold' => $threshold,
            'is_composite' => $composite,
        ]);
    }

    /**
     * Product "Cabinet" = 3 x Tray + 1 x Bolt, where Tray = 2 x Angle + 1 x Net.
     *
     * @return array{0: Product, 1: Material, 2: Material, 3: Material}
     */
    private function cabinet(float $angleStock = 100, float $netStock = 50, float $boltStock = 20): array
    {
        $angle = $this->material('Angle', $angleStock, 10);
        $net = $this->material('Net', $netStock, 5);
        $bolt = $this->material('Bolt', $boltStock, 2);
        $tray = $this->material('Tray', 0, 0, true);

        MaterialComponent::create([
            'parent_material_id' => $tray->id,
            'child_material_id' => $angle->id,
            'qty_per_parent' => 2,
        ]);
        MaterialComponent::create([
            'parent_material_id' => $tray->id,
            'child_material_id' => $net->id,
            'qty_per_parent' => 1,
        ]);

        $product = Product::create(['name' => 'Cabinet']);
        $product->materials()->attach($tray->id, ['qty_per_product' => 3]);
        $product->materials()->attach($bolt->id, ['qty_per_product' => 1]);

        return [$product, $angle, $net, $bolt];
    }

    public function test_composite_materials_expand_into_raw_requirements(): void
    {
        [$product, $angle, $net, $bolt] = $this->cabinet();

        $requirements = app(OrderStockService::class)->computeRequirements($product, 2);

        $this->assertCount(3, $requirements);
        $this->assertEqualsWithDelta(12.0, $requirements[$angle->id]['required'], 0.0001);
        $this->assertEqualsWithDelta(6.0, $requirements[$net->id]['required'], 0.0001);
        $this->assertEqualsWithDelta(2.0, $requirements[$bolt->id]['required'], 0.0001);
    }

    public function test_check_stock_is_blocked_when_a_material_is_short(): void
    {
        [$product, $angle] = $this->cabinet(angleStock: 5);

        $service = app(OrderStockService::class);
        $check = $service->checkStock($service->computeRequirements($product, 2));

        $this->assertSame('blocked', $check['status']);
        $this->assertSame($angle->id, $check['insufficient'][0]['material_id']);
        $this->assertEqualsWithDelta(7.0, $check['insufficient'][0]['short_by'], 0.0001);
    }

    public function test_check_stock_warns_when_a_material_ends_at_or_below_threshold(): void
    {
        [$product] = $this->cabinet(angleStock: 14);

        $service = app(OrderStockService::class);
        $check = $service->checkStock($service->computeRequirements($product, 2));

        $this->assertSame('warning', $check['status']);
    }

    public function test_deduct_stock_reduces_stock_and_writes_logs(): void
    {
        [$product, $angle, $net, $bolt] = $this->cabinet();
        $user = User::factory()->create();

        $service = app(OrderStockService::class);
        $service->deductStock($service->computeRequirements($product, 2), $user->id);

        $this->assertEqualsWithDelta(88.0, (float) $angle->fresh()->stock, 0.0001);
        $this->assertEqualsWithDelta(44.0, (float) $net->fresh()->stock, 0.0001);
        $this->assertEqualsWithDelta(18.0, (float) $bolt->fresh()->stock, 0.0001);
        $this->assertSame(3, StockLog::where('type', 'deduct')->count());
    }

    public function test_deduct_stock_refuses_to_go_negative(): void
    {
        [$product, $angle] = $this->cabinet(angleStock: 5);
        $user = User::factory()->create();

        $service = app(OrderStockService::class);
        $requirements = $service->computeRequirements($product, 2);

        try {
            $service->deductStock($requirements, $user->id);
            $this->fail('Expected InsufficientStockException was not thrown.');
        } catch (InsufficientStockException $e) {
            $this->assertNotEmpty($e->insufficient);
        }

        $this->assertEqualsWithDelta(5.0, (float) $angle->fresh()->stock, 0.0001);
    }

    public function test_demo_data_expands_assemblies_and_places_todays_orders(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->create()->assignRole('Operator');

        $this->seed(DemoDataSeeder::class);

        $product = Product::where('name', '2-Channel Wi-Fi Relay Controller')->firstOrFail();
        $required = collect(app(OrderStockService::class)->computeRequirements($product, 1))
            ->mapWithKeys(fn ($row) => [$row['material']->name => $row['required']]);

        // The relay PCB assembly expands into its parts; the enclosure, screws and wire are direct
        $this->assertEqualsWithDelta(2.0, $required['Songle SRD-05VDC-SL-C relay'], 0.0001);
        $this->assertEqualsWithDelta(3.0, $required['2-pin screw terminal, 5.08 mm pitch'], 0.0001);
        $this->assertEqualsWithDelta(4.0, $required['M3 × 8 mm pan head screw'], 0.0001);
        $this->assertEqualsWithDelta(0.5, $required['22 AWG stranded hook-up wire'], 0.0001);
        $this->assertFalse($required->has('Relay controller PCB assembly'));

        // Five orders today: 26 sensor nodes and 15 relay controllers
        $this->assertSame(5, Order::count());
        $this->assertEqualsWithDelta(79.0, (float) Material::where('name', 'ESP32-WROOM-32E Wi-Fi/BLE module')->value('stock'), 0.0001);
        $this->assertEqualsWithDelta(4.0, (float) Material::where('name', 'ABS enclosure 100 × 60 × 25 mm')->value('stock'), 0.0001);
        $this->assertSame(3, Material::lowStock()->count());

        // Running it again does not duplicate anything
        $this->seed(DemoDataSeeder::class);
        $this->assertSame(2, Product::count());
    }
}
