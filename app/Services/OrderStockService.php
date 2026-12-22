<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Material;
use App\Models\Product;
use App\Models\StockLog;

class OrderStockService
{
    /**
     * Expand BOM into RAW material requirements per product quantity.
     * Current implementation supports composite -> raw children (1 level).
     *
     * Returns:
     * [
     *   material_id => ['material' => Material, 'required' => float]
     * ]
     */
    public function computeRequirements(Product $product, float $orderQty): array
    {
        $product->loadMissing(['materials.unit', 'materials.components.childMaterial.unit']);

        $req = [];

        foreach ($product->materials as $bomMaterial) {
            $qtyPerProduct = (float) $bomMaterial->pivot->qty_per_product;
            $neededForOrder = $qtyPerProduct * $orderQty;

            if (! $bomMaterial->is_composite) {
                $this->accumulate($req, $bomMaterial, $neededForOrder);

                continue;
            }

            // Composite expands into children
            foreach ($bomMaterial->components as $comp) {
                $child = $comp->childMaterial;
                if (! $child) {
                    continue;
                }

                $childNeeded = $neededForOrder * (float) $comp->qty_per_parent;
                $this->accumulate($req, $child, $childNeeded);
            }
        }

        return $req;
    }

    /**
     * Names of composite materials in the product BOM that have no components.
     *
     * A composite without components expands to nothing, so an order for the
     * product would deduct no stock for that line. Orders are refused until
     * the composite is configured.
     *
     * @return array<int, string>
     */
    public function incompleteComposites(Product $product): array
    {
        $product->loadMissing(['materials.components']);

        return $product->materials
            ->filter(fn (Material $m) => $m->is_composite && $m->components->isEmpty())
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * Requirements that are not whole numbers for materials whose unit does
     * not allow decimals, formatted as "name: qty symbol".
     *
     * @return array<int, string>
     */
    public function fractionalRequirements(array $requirements): array
    {
        $out = [];

        foreach ($requirements as $row) {
            $unit = $row['material']->unit;

            if ($unit && ! $unit->accepts((float) $row['required'])) {
                $out[] = "{$row['material']->name}: {$row['required']} {$unit->symbol}";
            }
        }

        return $out;
    }

    private function accumulate(array &$req, Material $material, float $qty): void
    {
        if (! isset($req[$material->id])) {
            $req[$material->id] = [
                'material' => $material,
                'required' => 0.0,
            ];
        }

        $req[$material->id]['required'] = round(((float) $req[$material->id]['required']) + $qty, 3);
    }

    /**
     * Check stock based on rules:
     * - block if any insufficient (stock < required)
     * - warn if sufficient but afterStock <= threshold for any item
     * - success if all afterStock > threshold
     *
     * When $lock is true the material rows are read with a row lock. This must
     * be used inside a database transaction so the stock that was checked cannot
     * change before it is deducted.
     *
     * Returns:
     * [
     *   'status' => 'success'|'warning'|'blocked',
     *   'insufficient' => [ ... ],
     *   'low_after' => [ ... ],
     *   'after_map' => [material_id => afterStock]
     * ]
     */
    public function checkStock(array $requirements, bool $lock = false): array
    {
        $insufficient = [];
        $lowAfter = [];
        $afterMap = [];

        // Read the latest stock from the database (locked when requested)
        $materialIds = array_keys($requirements);
        $query = Material::with('unit')->whereIn('id', $materialIds);

        if ($lock) {
            $query->lockForUpdate();
        }

        $materials = $query->get()->keyBy('id');

        foreach ($requirements as $materialId => $row) {
            /** @var Material $m */
            $m = $materials[$materialId] ?? null;
            if (! $m) {
                continue;
            }

            $required = (float) $row['required'];
            $stock = (float) $m->stock;
            $threshold = (float) $m->threshold;

            if ($stock < $required) {
                $insufficient[] = [
                    'material_id' => $m->id,
                    'name' => $m->name,
                    'unit' => $m->unit?->symbol ?? '',
                    'required' => round($required, 3),
                    'stock' => round($stock, 3),
                    'short_by' => round($required - $stock, 3),
                ];

                continue;
            }

            $after = round($stock - $required, 3);
            $afterMap[$m->id] = $after;

            if ($after <= $threshold) {
                $lowAfter[] = [
                    'material_id' => $m->id,
                    'name' => $m->name,
                    'unit' => $m->unit?->symbol ?? '',
                    'after_stock' => $after,
                    'threshold' => round($threshold, 3),
                ];
            }
        }

        if (count($insufficient) > 0) {
            return [
                'status' => 'blocked',
                'insufficient' => $insufficient,
                'low_after' => $lowAfter,
                'after_map' => $afterMap,
            ];
        }

        if (count($lowAfter) > 0) {
            return [
                'status' => 'warning',
                'insufficient' => $insufficient,
                'low_after' => $lowAfter,
                'after_map' => $afterMap,
            ];
        }

        return [
            'status' => 'success',
            'insufficient' => $insufficient,
            'low_after' => $lowAfter,
            'after_map' => $afterMap,
        ];
    }

    /**
     * Deduct stock and create stock logs (transaction handled outside).
     *
     * @throws InsufficientStockException when a material cannot cover the requirement
     */
    public function deductStock(array $requirements, int $userId, ?int $orderId = null, string $reason = 'Order placed'): void
    {
        $materialIds = array_keys($requirements);

        // Lock rows for update to avoid race conditions
        $materials = Material::with('unit')->whereIn('id', $materialIds)->lockForUpdate()->get()->keyBy('id');

        foreach ($requirements as $materialId => $row) {
            /** @var Material $m */
            $m = $materials[$materialId] ?? null;
            if (! $m) {
                continue;
            }

            $required = (float) $row['required'];
            $before = (float) $m->stock;
            $after = round($before - $required, 3);

            if ($after < 0) {
                throw new InsufficientStockException([[
                    'material_id' => $m->id,
                    'name' => $m->name,
                    'unit' => $m->unit?->symbol ?? '',
                    'required' => round($required, 3),
                    'stock' => round($before, 3),
                    'short_by' => round($required - $before, 3),
                ]]);
            }

            $m->stock = $after;
            $m->save();

            StockLog::create([
                'material_id' => $m->id,
                'user_id' => $userId,
                'type' => 'deduct',
                'qty' => round($required, 3),
                'before_stock' => round($before, 3),
                'after_stock' => round($after, 3),
                'order_id' => $orderId,
                'reason' => $reason,
            ]);
        }
    }
}
