<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HistoryController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\ProductionController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\StockCountController;
use App\Http\Controllers\Api\SupermarketController;
use App\Http\Controllers\Api\SupplyController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/home', [HomeController::class, 'index']);
    Route::get('/categories', [ProductController::class, 'categories']);
    Route::get('/supplies/{type}', [SupplyController::class, 'index'])
        ->whereIn('type', array_keys(SupplyController::TYPES));

    Route::get('/history', [HistoryController::class, 'index']);
    Route::get('/history/types', [HistoryController::class, 'types']);
    Route::get('/supermarkets', [SupermarketController::class, 'index']);
    Route::get('/supermarkets/{client}/orders', [SupermarketController::class, 'orders'])->whereNumber('client');

    Route::get('/production/summary', [ProductionController::class, 'summary']);
    Route::get('/production/products', [ProductionController::class, 'products']);
    Route::get('/production/products/{product}', [ProductionController::class, 'history'])->whereNumber('product');
    Route::get('/production/calendar', [ProductionController::class, 'calendar']);
    Route::get('/production/options', [ProductionController::class, 'options']);
    Route::post('/production', [ProductionController::class, 'store']);
    Route::post('/production/{order}/finish', [ProductionController::class, 'finish'])->whereNumber('order');

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');

    Route::get('/products', [ProductController::class, 'index']);

    Route::get('/counts', [StockCountController::class, 'index']);
    Route::post('/counts', [StockCountController::class, 'store']);
    Route::get('/counts/{count}/items', [StockCountController::class, 'items'])->whereNumber('count');
    Route::put('/counts/{count}/items/{item}', [StockCountController::class, 'update'])->whereNumber(['count', 'item']);
    Route::post('/counts/{count}/finish', [StockCountController::class, 'finish'])->whereNumber('count');
});
