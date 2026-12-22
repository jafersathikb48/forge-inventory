<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\StockLog;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaterialController extends Controller
{
    public function index(Request $request)
    {
        $query = Material::with('unit')->orderBy('name');

        if ($request->get('filter') === 'low') {
            $query->lowStock();
        }

        $materials = $query->paginate(15)->withQueryString();

        $lowCount = Material::lowStock()->count();

        return view('materials.index', compact('materials', 'lowCount'));
    }

    public function create()
    {
        $units = Unit::orderBy('name')->get();

        return view('materials.create', compact('units'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:materials,name'],
            'unit_id' => ['required', 'exists:units,id'],
            'stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'threshold' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'is_composite' => ['nullable', 'boolean'],

            // Additional client requirement: images must be uploaded
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $data['is_composite'] = (bool) ($data['is_composite'] ?? false);

        if ($error = $this->wholeNumberError($data)) {
            return back()->withInput()->withErrors($error);
        }

        // Save image
        $path = $request->file('image')->store('materials', 'public');
        $data['image_path'] = $path;

        Material::create($data);

        return redirect()->route('materials.index')->with('success', 'Material created successfully.');
    }

    public function show(Material $material)
    {
        $material->load(['unit', 'components.childMaterial.unit']);

        return view('materials.show', compact('material'));
    }

    public function edit(Material $material)
    {
        $units = Unit::orderBy('name')->get();

        return view('materials.edit', compact('material', 'units'));
    }

    public function update(Request $request, Material $material)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:materials,name,'.$material->id],
            'unit_id' => ['required', 'exists:units,id'],
            'stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'threshold' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            // Stock shown when the form was opened, used to detect concurrent changes
            'original_stock' => ['required', 'numeric'],
            'is_composite' => ['nullable', 'boolean'],

            // update image optional
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $data['is_composite'] = (bool) ($data['is_composite'] ?? false);

        if ($error = $this->wholeNumberError($data)) {
            return back()->withInput()->withErrors($error);
        }

        // Keep the composite structure consistent (components are always raw materials)
        if ($data['is_composite'] && $material->usedInComposites()->exists()) {
            return back()->withInput()->withErrors([
                'is_composite' => 'This material is a component of another composite and cannot become composite itself.',
            ]);
        }

        if (! $data['is_composite'] && $material->components()->exists()) {
            return back()->withInput()->withErrors([
                'is_composite' => 'Remove this material\'s components before turning off Composite.',
            ]);
        }

        $newStock = round((float) $data['stock'], 3);
        $originalStock = round((float) $data['original_stock'], 3);
        unset($data['stock'], $data['original_stock']);

        // Stock is changed under a row lock and logged as an adjustment. If an
        // order or stock add changed it after the form was opened, the edit is
        // refused instead of silently overwriting that change.
        $conflict = DB::transaction(function () use ($material, $data, $newStock, $originalStock, $request) {
            $locked = Material::whereKey($material->id)->lockForUpdate()->firstOrFail();
            $currentStock = round((float) $locked->stock, 3);

            if ($newStock !== $originalStock) {
                if ($currentStock !== $originalStock) {
                    return $currentStock;
                }

                $locked->stock = $newStock;

                StockLog::create([
                    'material_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'type' => 'adjust',
                    'qty' => round(abs($newStock - $currentStock), 3),
                    'before_stock' => $currentStock,
                    'after_stock' => $newStock,
                    'order_id' => null,
                    'reason' => 'Manual stock adjustment',
                ]);
            }

            $locked->fill($data)->save();

            return null;
        });

        if ($conflict !== null) {
            return back()->withInput()->withErrors([
                'stock' => "Stock changed to {$conflict} while you were editing. Review the new value and try again.",
            ]);
        }

        // Replace the image only after the record was saved
        if ($request->hasFile('image')) {
            if ($material->image_path && Storage::disk('public')->exists($material->image_path)) {
                Storage::disk('public')->delete($material->image_path);
            }
            $material->forceFill(['image_path' => $request->file('image')->store('materials', 'public')])->save();
        }

        return redirect()->route('materials.show', $material)->with('success', 'Material updated successfully.');
    }

    public function destroy(Material $material)
    {
        try {
            // Delete the record first: if it is still referenced the delete fails and the image is kept
            $material->delete();

            if ($material->image_path && Storage::disk('public')->exists($material->image_path)) {
                Storage::disk('public')->delete($material->image_path);
            }

            return redirect()->route('materials.index')->with('success', 'Material deleted successfully.');
        } catch (\Throwable $e) {
            return redirect()->route('materials.index')->with('error', 'Cannot delete this material because it is referenced by products/composites/orders.');
        }
    }

    /**
     * Stock and threshold must be whole numbers when the unit does not allow decimals.
     *
     * @return array<string, string>|null
     */
    private function wholeNumberError(array $data): ?array
    {
        $unit = Unit::find($data['unit_id']);

        if (! $unit || $unit->allow_decimal) {
            return null;
        }

        foreach (['stock', 'threshold'] as $field) {
            if (! Unit::isWhole((float) $data[$field])) {
                return [$field => "The {$field} must be a whole number for unit {$unit->symbol}."];
            }
        }

        return null;
    }
}
