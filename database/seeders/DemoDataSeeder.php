<?php

namespace Database\Seeders;

use App\Models\Material;
use App\Models\MaterialComponent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\OrderStockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo catalogue for an electronics assembly line: real-world components,
 * two PCB assemblies (composite materials) and two finished products, plus a
 * few of today's orders so the dashboard has data.
 *
 * Run with: php artisan db:seed --class=DemoDataSeeder
 * It does nothing if products already exist, so it never mixes with real data.
 * Materials and products are created without images.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::exists()) {
            $this->command?->warn('Products already exist; demo data was not seeded.');

            return;
        }

        $pcs = Unit::firstOrCreate(['symbol' => 'pcs'], ['name' => 'Piece', 'allow_decimal' => false]);
        $m = Unit::firstOrCreate(['symbol' => 'm'], ['name' => 'Metre', 'allow_decimal' => true]);

        // Raw materials: name, unit, stock, low-stock threshold
        $esp32 = $this->material('ESP32-WROOM-32E Wi-Fi/BLE module', $pcs, 120, 30);
        $bme280 = $this->material('Bosch BME280 environmental sensor', $pcs, 45, 25);
        $ldo = $this->material('AMS1117-3.3 voltage regulator (SOT-223)', $pcs, 400, 100);
        $cap = $this->material('10 µF 25 V X5R capacitor (0805)', $pcs, 2000, 500);
        $res = $this->material('10 kΩ 1% resistor (0603)', $pcs, 5000, 1000);
        $usbc = $this->material('USB Type-C receptacle, 16-pin SMD', $pcs, 150, 40);
        $relay = $this->material('Songle SRD-05VDC-SL-C relay', $pcs, 50, 30);
        $terminal = $this->material('2-pin screw terminal, 5.08 mm pitch', $pcs, 300, 60);
        $sensorPcb = $this->material('Sensor node PCB, 2-layer FR-4', $pcs, 80, 20);
        $relayPcb = $this->material('Relay controller PCB, 2-layer FR-4', $pcs, 40, 15);
        $enclosure = $this->material('ABS enclosure 100 × 60 × 25 mm', $pcs, 45, 20);
        $screw = $this->material('M3 × 8 mm pan head screw', $pcs, 1000, 200);
        $wire = $this->material('22 AWG stranded hook-up wire', $m, 150, 30);

        // PCB assemblies are composite materials built from the parts above
        $sensorBoard = $this->material('Sensor node PCB assembly', $pcs, 0, 0, composite: true);
        $this->components($sensorBoard, [
            [$sensorPcb, 1], [$esp32, 1], [$bme280, 1], [$ldo, 1], [$cap, 4], [$res, 6], [$usbc, 1],
        ]);

        $relayBoard = $this->material('Relay controller PCB assembly', $pcs, 0, 0, composite: true);
        $this->components($relayBoard, [
            [$relayPcb, 1], [$esp32, 1], [$ldo, 1], [$relay, 2], [$terminal, 3], [$cap, 3], [$res, 4], [$usbc, 1],
        ]);

        $sensorNode = Product::create(['name' => 'Environmental Sensor Node']);
        $sensorNode->materials()->attach([
            $sensorBoard->id => ['qty_per_product' => 1],
            $enclosure->id => ['qty_per_product' => 1],
            $screw->id => ['qty_per_product' => 4],
            $wire->id => ['qty_per_product' => 0.3],
        ]);

        $relayController = Product::create(['name' => '2-Channel Wi-Fi Relay Controller']);
        $relayController->materials()->attach([
            $relayBoard->id => ['qty_per_product' => 1],
            $enclosure->id => ['qty_per_product' => 1],
            $screw->id => ['qty_per_product' => 4],
            $wire->id => ['qty_per_product' => 0.5],
        ]);

        $placedBy = User::role('Operator')->first() ?? User::first();

        if (! $placedBy) {
            return;
        }

        // Today's orders, placed through the same BOM expansion and stock deduction as the app
        $this->placeOrder($sensorNode, 12, 'Completed', $placedBy, '08:15', 'Batch for greenhouse monitoring install');
        $this->placeOrder($relayController, 10, 'In Progress', $placedBy, '09:40', null);
        $this->placeOrder($sensorNode, 8, 'Dispatched', $placedBy, '10:05', 'Warehouse climate monitoring');
        $this->placeOrder($relayController, 5, 'In Progress', $placedBy, '11:30', null);
        $this->placeOrder($sensorNode, 6, 'Received', $placedBy, '13:10', null);
    }

    private function material(string $name, Unit $unit, float $stock, float $threshold, bool $composite = false): Material
    {
        return Material::create([
            'name' => $name,
            'unit_id' => $unit->id,
            'stock' => $stock,
            'threshold' => $threshold,
            'is_composite' => $composite,
        ]);
    }

    /**
     * @param  array<int, array{0: Material, 1: float}>  $parts
     */
    private function components(Material $parent, array $parts): void
    {
        foreach ($parts as [$child, $qty]) {
            MaterialComponent::create([
                'parent_material_id' => $parent->id,
                'child_material_id' => $child->id,
                'qty_per_parent' => $qty,
            ]);
        }
    }

    private function placeOrder(Product $product, float $qty, string $status, User $user, string $time, ?string $notes): void
    {
        $stock = app(OrderStockService::class);
        $requirements = $stock->computeRequirements($product, $qty);

        DB::transaction(function () use ($product, $qty, $status, $user, $time, $notes, $stock, $requirements) {
            $order = Order::create([
                'order_no' => 'TMP-'.$product->id.'-'.$time,
                'placed_by' => $user->id,
                'status' => $status,
                'placed_at' => today()->setTimeFromTimeString($time),
                'notes' => $notes,
            ]);

            $order->order_no = 'ORD-'.now()->format('Y').'-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
            $order->save();

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'bom_snapshot' => [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $qty,
                    'requirements' => array_map(fn ($row) => [
                        'material_id' => $row['material']->id,
                        'material_name' => $row['material']->name,
                        'required' => $row['required'],
                        'unit' => $row['material']->unit?->symbol ?? '',
                    ], $requirements),
                ],
            ]);

            $stock->deductStock($requirements, $user->id, $order->id, 'Order placed: '.$order->order_no);
        });
    }
}
