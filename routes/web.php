<?php

use App\Http\Controllers\CompareController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CompareController::class, 'index'])->name('compare.index');
Route::post('/compare', [CompareController::class, 'compare'])->name('compare.submit');
