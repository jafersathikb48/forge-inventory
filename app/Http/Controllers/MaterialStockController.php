<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\StockLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaterialStockController extends Controller
{
    /** Largest value the decimal(12,3) stock column can hold. */
    private const MAX_STOCK = 999999999.999;

    /**
     * Admin/Super Admin can increase stock.
     * Logs into stock_logs.
     */
    public function add(Request $request, Material $material)
    {
        $data = $request->validate([
            'qty' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:999999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $material->loadMissing('unit');

        if ($material->unit && ! $material->unit->accepts((float) $data['qty'])) {
            return back()->withInput()->withErrors([
                'qty' => "The quantity must be a whole number for unit {$material->unit->symbol}.",
            ]);
        }

        $tooLarge = DB::transaction(function () use ($material, $user, $data) {
            $locked = Material::whereKey($material->id)->lockForUpdate()->firstOrFail();

            $before = (float) $locked->stock;
            $qty = round((float) $data['qty'], 3);
            $after = round($before + $qty, 3);

            if ($after > self::MAX_STOCK) {
                return true;
            }

            $locked->stock = $after;
            $locked->save();

            StockLog::create([
                'material_id' => $locked->id,
                'user_id' => $user->id,
                'type' => 'add',
                'qty' => $qty,
                'before_stock' => $before,
                'after_stock' => $after,
                'order_id' => null,
                'reason' => ($data['reason'] ?? null) ?: 'Manual stock add',
            ]);

            return false;
        });

        if ($tooLarge) {
            return back()->withInput()->withErrors([
                'qty' => 'Stock cannot exceed '.number_format(self::MAX_STOCK, 3).'.',
            ]);
        }

        return redirect()->route('materials.show', $material)->with('success', 'Stock added successfully.');
    }
}
