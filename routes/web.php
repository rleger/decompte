<?php

use App\Http\Controllers\CompareController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Redirect root to login or compare page
Route::get('/', function () {
    return auth()->check() ? redirect()->route('compare.index') : redirect()->route('login');
});

// Protected routes
Route::middleware('auth')->group(function () {
    // Compare routes
    Route::get('/compare', [CompareController::class, 'index'])->name('compare.index');
    Route::post('/compare', [CompareController::class, 'compare'])->name('compare.submit');

    // Profile routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
