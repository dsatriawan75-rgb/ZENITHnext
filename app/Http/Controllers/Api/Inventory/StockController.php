<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── STOCK ────────────────────────────────────────────────────────────────────
class StockController extends Controller
{
    public function __construct(
        protected SupabaseService      $sb,
        protected InventoryStockService $stockService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            return $this->ok($this->stockService->getStockList(
                $request->only(['warehouse_id','item_id','lokasi_id','status']),
                (int)$request->get('page',1),
                (int)$request->get('per_page',50),
            ));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function byItem(string $itemId): JsonResponse
    {
        try { return $this->ok($this->stockService->getByItem($itemId)); }
        catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function byLocation(string $lokasiId): JsonResponse
    {
        try { return $this->ok($this->stockService->getByLocation($lokasiId)); }
        catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function pickface(string $itemId): JsonResponse
    {
        try { return $this->ok($this->stockService->getPickFaceStock($itemId)); }
        catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function allocate(Request $request): JsonResponse
    {
        $request->validate(['stock_id' => 'required|uuid', 'qty' => 'required|numeric|min:0.001']);
        try { return $this->ok($this->stockService->allocate($request->stock_id, (float)$request->qty)); }
        catch (\Exception $e) { return $this->err($e->getMessage(), 422); }
    }

    public function release(Request $request): JsonResponse
    {
        $request->validate(['stock_id' => 'required|uuid', 'qty' => 'required|numeric|min:0.001']);
        try { return $this->ok($this->stockService->release($request->stock_id, (float)$request->qty)); }
        catch (\Exception $e) { return $this->err($e->getMessage(), 422); }
    }

    public function move(Request $request): JsonResponse
    {
        $request->validate([
            'from_stock_id'  => 'required|uuid',
            'to_lokasi_id'   => 'required|uuid',
            'qty'            => 'required|numeric|min:0.001',
        ]);
        try { return $this->ok($this->stockService->move($request->from_stock_id, $request->to_lokasi_id, (float)$request->qty)); }
        catch (\Exception $e) { return $this->err($e->getMessage(), 422); }
    }

    // GET /api/inventory/stock/{id}/log
    public function log(string $stockId): JsonResponse
    {
        try {
            $rows = $this->sb->inventory()->from('stock_log')
                ->select('id,transaction_type,reference_type,reference_id,qty_before,qty_change,qty_after,created_at,master.users!created_by(nama_lengkap)')
                ->eq('stock_id', $stockId)
                ->order('created_at', 'desc')
                ->limit(100)->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
