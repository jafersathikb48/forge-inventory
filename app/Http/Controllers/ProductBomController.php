<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\Product;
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
            'incomplete' => $stockService->incompleteComposites($product),
        ]);
    }

    public function store(Request $request, Product $product)
    {
        $data = $request->validate([
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'qty_per_product' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:999999'],
        ]);

        $material = Material::with('unit')->findOrFail((int) $data['material_id']);

        if ($material->unit && ! $material->unit->accepts((float) $data['qty_per_product'])) {
            return back()->withInput()->withErrors([
                'qty_per_product' => "The quantity must be a whole number for unit {$material->unit->symbol}.",
            ]);
        }

        DB::transaction(function () use ($product, $data) {
            // Upsert pivot row
            $product->materials()->syncWithoutDetaching([
                (int) $data['material_id'] => ['qty_per_product' => $data['qty_per_product']],
            ]);
        });

        return redirect()->route('products.bom.index', $product)->with('success', 'BOM material saved successfully.');
    }

    public function destroy(Product $product, $materialId)
    {
        $product->materials()->detach((int) $materialId);

        return redirect()->route('products.bom.index', $product)->with('success', 'BOM material removed successfully.');
    }
}
