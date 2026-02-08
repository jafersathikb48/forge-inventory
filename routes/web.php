<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

use App\Http\Controllers\UnitController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialStockController;
use App\Http\Controllers\MaterialComponentController;

/**
 * Public routes
 */
Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

require __DIR__.'/auth.php';

/**
 * Authenticated area
 */
Route::middleware(['auth'])->group(function () {

    /**
     * UNITS
     */
    Route::middleware(['permission:units.view'])->group(function () {
        Route::get('/units', [UnitController::class, 'index'])->name('units.index');
        Route::get('/units/create', [UnitController::class, 'create'])->name('units.create')->middleware('permission:units.create');
        Route::post('/units', [UnitController::class, 'store'])->name('units.store')->middleware('permission:units.create');
        Route::get('/units/{unit}/edit', [UnitController::class, 'edit'])->name('units.edit')->middleware('permission:units.update');
        Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update')->middleware('permission:units.update');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy')->middleware('permission:units.delete');
    });

    /**
     * MATERIALS
     */
    Route::middleware(['permission:materials.view'])->group(function () {
        Route::get('/materials', [MaterialController::class, 'index'])->name('materials.index');
        Route::get('/materials/create', [MaterialController::class, 'create'])->name('materials.create')->middleware('permission:materials.create');
        Route::post('/materials', [MaterialController::class, 'store'])->name('materials.store')->middleware('permission:materials.create');

        Route::get('/materials/{material}', [MaterialController::class, 'show'])->name('materials.show');

        Route::get('/materials/{material}/edit', [MaterialController::class, 'edit'])->name('materials.edit')->middleware('permission:materials.update');
        Route::put('/materials/{material}', [MaterialController::class, 'update'])->name('materials.update')->middleware('permission:materials.update');

        Route::delete('/materials/{material}', [MaterialController::class, 'destroy'])->name('materials.destroy')->middleware('permission:materials.delete');

        Route::post('/materials/{material}/stock/add', [MaterialStockController::class, 'add'])
            ->name('materials.stock.add')
            ->middleware('permission:materials.stock.add');

        Route::get('/materials/{material}/components', [MaterialComponentController::class, 'index'])
            ->name('materials.components.index')
            ->middleware('permission:materials.composite.manage');

        Route::post('/materials/{material}/components', [MaterialComponentController::class, 'store'])
            ->name('materials.components.store')
            ->middleware('permission:materials.composite.manage');

        Route::delete('/materials/{material}/components/{component}', [MaterialComponentController::class, 'destroy'])
            ->name('materials.components.destroy')
            ->middleware('permission:materials.composite.manage');
    });
});
