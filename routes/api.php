<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Master\WarehouseController;
use App\Http\Controllers\Api\Master\UomController;
use App\Http\Controllers\Api\Master\ItemController;
use App\Http\Controllers\Api\Master\LocationController;
use App\Http\Controllers\Api\Master\KategoriItemController;
use App\Http\Controllers\Api\Master\BrandController;
use App\Http\Controllers\Api\Master\SupplierController;
use App\Http\Controllers\Api\Master\CustomerController;
use App\Http\Controllers\Api\Master\ShippingController;
use App\Http\Controllers\Api\Inbound\PurchaseOrderController;
use App\Http\Controllers\Api\Inbound\GoodsReceiptController;
use App\Http\Controllers\Api\Inbound\PutawayController;
use App\Http\Controllers\Api\Outbound\SalesOrderController;
use App\Http\Controllers\Api\Outbound\PickingController;
use App\Http\Controllers\Api\Outbound\CheckController;
use App\Http\Controllers\Api\Outbound\PackController;
use App\Http\Controllers\Api\Outbound\DispatchController;
use App\Http\Controllers\Api\Inventory\StockController;
use App\Http\Controllers\Api\Inventory\ReplenishController;
use App\Http\Controllers\Api\Inventory\MovementController;
use App\Http\Controllers\Api\Inventory\OpnameController;
use App\Http\Controllers\Api\Inventory\ReturnController;
use App\Http\Controllers\Api\Cluster\ClusterPickingController;

Route::get('/health', fn() => response()->json([
    'success' => true, 'service' => 'WMS API', 'version' => '3.0',
    'schemas' => ['master','inbound','outbound','inventory','cluster'],
    'time'    => now()->toIso8601String(),
]));

Route::prefix('auth')->group(function () {
    Route::post('/login',   [AuthController::class, 'login']);
    Route::post('/logout',  [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/me',       [AuthController::class, 'me']);
});

Route::middleware('supabase.auth')->group(function () {

    // ── MASTER ──────────────────────────────────────────────────────────────
    Route::prefix('master')->group(function () {

        Route::prefix('warehouses')->group(function () {
            Route::get('/',     [WarehouseController::class, 'index']);
            Route::post('/',    [WarehouseController::class, 'store']);
            Route::get('/{id}', [WarehouseController::class, 'show']);
            Route::put('/{id}', [WarehouseController::class, 'update']);
        });

        Route::prefix('uom')->group(function () {
            Route::get('/',     [UomController::class, 'index']);
            Route::post('/',    [UomController::class, 'store']);
            Route::get('/{id}', [UomController::class, 'show']);
            Route::put('/{id}', [UomController::class, 'update']);
            Route::get('/konversi/{item_id}', [UomController::class, 'konversi']);
            Route::post('/konversi',          [UomController::class, 'storeKonversi']);
        });

        Route::prefix('kategori')->group(function () {
            Route::get('/',        [KategoriItemController::class, 'index']);
            Route::post('/',       [KategoriItemController::class, 'store']);
            Route::get('/{id}',    [KategoriItemController::class, 'show']);
            Route::put('/{id}',    [KategoriItemController::class, 'update']);
            Route::delete('/{id}', [KategoriItemController::class, 'destroy']);
        });

        Route::prefix('brands')->group(function () {
            Route::get('/',        [BrandController::class, 'index']);
            Route::post('/',       [BrandController::class, 'store']);
            Route::get('/{id}',    [BrandController::class, 'show']);
            Route::put('/{id}',    [BrandController::class, 'update']);
            Route::delete('/{id}', [BrandController::class, 'destroy']);
        });

        Route::prefix('suppliers')->group(function () {
            Route::get('/',        [SupplierController::class, 'index']);
            Route::post('/',       [SupplierController::class, 'store']);
            Route::get('/{id}',    [SupplierController::class, 'show']);
            Route::put('/{id}',    [SupplierController::class, 'update']);
            Route::delete('/{id}', [SupplierController::class, 'destroy']);
        });

        Route::prefix('customers')->group(function () {
            Route::get('/',        [CustomerController::class, 'index']);
            Route::post('/',       [CustomerController::class, 'store']);
            Route::get('/{id}',    [CustomerController::class, 'show']);
            Route::put('/{id}',    [CustomerController::class, 'update']);
            Route::delete('/{id}', [CustomerController::class, 'destroy']);
        });

        Route::prefix('shipping')->group(function () {
            Route::get('/',     [ShippingController::class, 'index']);
            Route::post('/',    [ShippingController::class, 'store']);
            Route::get('/{id}', [ShippingController::class, 'show']);
            Route::put('/{id}', [ShippingController::class, 'update']);
        });

        Route::prefix('items')->group(function () {
            Route::get('/',           [ItemController::class, 'index']);
            Route::post('/',          [ItemController::class, 'store']);
            Route::get('/{id}',       [ItemController::class, 'show']);
            Route::put('/{id}',       [ItemController::class, 'update']);
            Route::delete('/{id}',    [ItemController::class, 'destroy']);
            Route::get('/{id}/stock', [ItemController::class, 'stock']);
        });

        Route::prefix('locations')->group(function () {
            Route::get('/',           [LocationController::class, 'index']);
            Route::post('/',          [LocationController::class, 'store']);
            Route::get('/zones',      [LocationController::class, 'zones']);
            Route::get('/{id}',       [LocationController::class, 'show']);
            Route::put('/{id}',       [LocationController::class, 'update']);
            Route::get('/{id}/stock', [LocationController::class, 'stock']);
        });
    });

    // ── INBOUND ─────────────────────────────────────────────────────────────
    Route::prefix('inbound')->group(function () {

        Route::prefix('po')->group(function () {
            Route::get('/',              [PurchaseOrderController::class, 'index']);
            Route::post('/',             [PurchaseOrderController::class, 'store']);
            Route::get('/{id}',          [PurchaseOrderController::class, 'show']);
            Route::patch('/{id}/status', [PurchaseOrderController::class, 'updateStatus']);
        });

        Route::prefix('gr')->group(function () {
            Route::get('/',          [GoodsReceiptController::class, 'index']);
            Route::post('/',         [GoodsReceiptController::class, 'store']);
            Route::get('/{id}',      [GoodsReceiptController::class, 'show']);
            Route::post('/{id}/done',[GoodsReceiptController::class, 'done']);
        });

        Route::prefix('putaway')->group(function () {
            Route::get('/',                          [PutawayController::class, 'index']);
            Route::get('/{id}',                      [PutawayController::class, 'show']);
            Route::post('/{id}/confirm/{detailId}',  [PutawayController::class, 'confirmDetail']);
        });
    });

    // ── OUTBOUND ────────────────────────────────────────────────────────────
    Route::prefix('outbound')->group(function () {

        Route::prefix('so')->group(function () {
            Route::get('/',               [SalesOrderController::class, 'index']);
            Route::post('/',              [SalesOrderController::class, 'store']);
            Route::get('/{id}',           [SalesOrderController::class, 'show']);
            Route::post('/{id}/release',  [SalesOrderController::class, 'release']);
            Route::post('/{id}/cancel',   [SalesOrderController::class, 'cancel']);
        });

        Route::prefix('picking')->group(function () {
            Route::get('/',              [PickingController::class, 'index']);
            Route::post('/{id}/pick',    [PickingController::class, 'pick']);
        });

        Route::prefix('check')->group(function () {
            Route::get('/',              [CheckController::class, 'index']);
            Route::post('/{id}/check',   [CheckController::class, 'check']);
        });

        Route::prefix('pack')->group(function () {
            Route::get('/',              [PackController::class, 'index']);
            Route::post('/{id}/pack',    [PackController::class, 'pack']);
        });

        Route::prefix('dispatch')->group(function () {
            Route::get('/',                    [DispatchController::class, 'index']);
            Route::post('/',                   [DispatchController::class, 'store']);
            Route::get('/{id}',                [DispatchController::class, 'show']);
            Route::patch('/{id}/delivered',    [DispatchController::class, 'delivered']);
        });
    });

    // ── INVENTORY ───────────────────────────────────────────────────────────
    Route::prefix('inventory')->group(function () {

        Route::prefix('stock')->group(function () {
            Route::get('/',                    [StockController::class, 'index']);
            Route::get('/item/{itemId}',       [StockController::class, 'byItem']);
            Route::get('/location/{lokasiId}', [StockController::class, 'byLocation']);
            Route::get('/pickface/{itemId}',   [StockController::class, 'pickface']);
            Route::get('/{stockId}/log',       [StockController::class, 'log']);
            Route::post('/allocate',           [StockController::class, 'allocate']);
            Route::post('/release',            [StockController::class, 'release']);
            Route::post('/move',               [StockController::class, 'move']);
        });

        Route::prefix('replenish')->group(function () {
            Route::get('/rules',               [ReplenishController::class, 'rules']);
            Route::post('/rules',              [ReplenishController::class, 'storeRule']);
            Route::get('/needs',               [ReplenishController::class, 'needs']);
            Route::get('/tasks',               [ReplenishController::class, 'tasks']);
            Route::post('/tasks',              [ReplenishController::class, 'storeTask']);
            Route::patch('/tasks/{id}/done',   [ReplenishController::class, 'doneTask']);
        });

        Route::prefix('movement')->group(function () {
            Route::get('/',                    [MovementController::class, 'index']);
            Route::post('/',                   [MovementController::class, 'store']);
            Route::post('/{id}/execute',       [MovementController::class, 'execute']);
        });

        Route::prefix('opname')->group(function () {
            Route::get('/',                          [OpnameController::class, 'index']);
            Route::post('/',                         [OpnameController::class, 'store']);
            Route::get('/{id}',                      [OpnameController::class, 'show']);
            Route::post('/{id}/count/{detailId}',    [OpnameController::class, 'count']);
        });

        Route::prefix('return')->group(function () {
            Route::get('/',                    [ReturnController::class, 'index']);
            Route::post('/',                   [ReturnController::class, 'store']);
            Route::get('/{id}',                [ReturnController::class, 'show']);
            Route::post('/{id}/process',       [ReturnController::class, 'process']);
        });
    });

    // ── CLUSTER ─────────────────────────────────────────────────────────────
    Route::prefix('cluster')->group(function () {
        Route::get('/',                          [ClusterPickingController::class, 'index']);
        Route::get('/released-orders',           [ClusterPickingController::class, 'releasedOrders']);
        Route::post('/',                         [ClusterPickingController::class, 'store']);
        Route::get('/{id}',                      [ClusterPickingController::class, 'show']);
        Route::get('/{id}/progress',             [ClusterPickingController::class, 'progress']);
        Route::post('/{id}/assign',              [ClusterPickingController::class, 'assign']);
        Route::post('/{id}/cancel',              [ClusterPickingController::class, 'cancel']);
        Route::post('/task/{taskId}/pick',       [ClusterPickingController::class, 'completePick']);
        Route::post('/detail/{detailId}/scan',   [ClusterPickingController::class, 'scanBin']);
    });

});
