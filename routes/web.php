<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

use App\Http\Controllers\UnitController;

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
});
