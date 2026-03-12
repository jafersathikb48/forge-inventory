<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Material;
use App\Services\OrderStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductBomController extends Controller
{
    public function index(Product $product, OrderStockService $stockService)
    {
        $product->load(['materials.unit', 'materials.components.childMaterial.unit']);

        $allMaterials = Material::with('unit')
            ->orderBy('name')
            ->get();

        // Expanded requirements preview (composite children flattened into a raw list).
        // Uses the same expansion as order placement so the preview always matches.
        $expanded = collect($stockService->computeRequirements($product, 1.0))
            ->map(fn ($row) => [
                'id' => $row['material']->id,
                'name' => $row['material']->name,
                'unit' => $row['material']->unit?->symbol ?? '',
                'qty' => $row['required'],
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->all();

        return view('products.bom.index', [
            'product' => $product,
            'allMaterials' => $allMaterials,
            'expanded' => $expanded,
        ]);
    }

    public function store(Request $request, Product $product)
    {
        $data = $request->validate([
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'qty_per_product' => ['required', 'numeric', 'gt:0'],
        ]);

        DB::transaction(function () use ($product, $data) {
            // Upsert pivot row
            $product->materials()->syncWithoutDetaching([
                (int)$data['material_id'] => ['qty_per_product' => $data['qty_per_product']],
            ]);
        });

        return redirect()->route('products.bom.index', $product)->with('success', 'BOM material saved successfully.');
    }

    public function destroy(Product $product, $materialId)
    {
        $product->materials()->detach((int)$materialId);

        return redirect()->route('products.bom.index', $product)->with('success', 'BOM material removed successfully.');
    }
}
