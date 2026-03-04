<?php

namespace App\Http\Controllers\Api\Outbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SalesOrderController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/outbound/so
    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $q = $this->sb->outbound()->from('so_header')
                ->select('id,no_order,order_date,status,created_at,master.customer!customer_id(kode,nama)')
                ->eq('warehouse_id', $request->warehouse_id)
                ->order('order_date', 'desc');

            if ($request->filled('status'))      $q->eq('status', $request->status);
            if ($request->filled('customer_id')) $q->eq('customer_id', $request->customer_id);

            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',20)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/outbound/so/{id}
    public function show(string $id): JsonResponse
    {
        try {
            $so = $this->sb->outbound()->from('so_header')
                ->select('*,master.customer!customer_id(*),master.warehouse!warehouse_id(kode,nama)')
                ->eq('id', $id)->first();
            if (!$so) return $this->err('SO tidak ditemukan', 404);

            $details = $this->sb->outbound()->from('so_detail')
                ->select('*,master.item!item_id(kode,nama,is_expired),master.uom!uom_id(kode,nama)')
                ->eq('so_id', $id)->get();

            return $this->ok(['header' => $so, 'details' => $details]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/outbound/so
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id' => 'required|uuid',
            'customer_id'  => 'required|uuid',
            'no_order'     => 'required|string',
            'details'      => 'required|array|min:1',
            'details.*.item_id'   => 'required|uuid',
            'details.*.uom_id'    => 'required|uuid',
            'details.*.qty_order' => 'required|numeric|min:0.001',
        ]);
        try {
            $so = $this->sb->outbound()->from('so_header')->insert([
                'no_order'     => $request->no_order,
                'warehouse_id' => $request->warehouse_id,
                'customer_id'  => $request->customer_id,
                'order_date'   => $request->order_date ?? now()->toIso8601String(),
                'status'       => 'OPEN',
                'created_by'   => $request->user_id,
            ]);
            $soId = $so[0]['id'];

            $details = array_map(fn($d) => [
                'so_id'       => $soId,
                'item_id'     => $d['item_id'],
                'uom_id'      => $d['uom_id'],
                'qty_order'   => $d['qty_order'],
                'qty_base_uom'=> $d['qty_base_uom'] ?? $d['qty_order'],
                'status'      => 'OPEN',
            ], $request->details);

            $this->sb->outbound()->from('so_detail')->insertBatch($details);

            return $this->ok($this->show($soId)->getData(true)['data'], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/outbound/so/{id}/release — ubah status ke RELEASED (siap picking)
    public function release(Request $request, string $id): JsonResponse
    {
        try {
            $so = $this->sb->outbound()->from('so_header')->select('id,status')->eq('id', $id)->first();
            if (!$so)                    return $this->err('SO tidak ditemukan', 404);
            if ($so['status'] !== 'OPEN') return $this->err('SO harus OPEN untuk di-release', 422);

            $row = $this->sb->outbound()->from('so_header')->eq('id', $id)->update(['status' => 'RELEASED']);
            return $this->ok($row[0]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/outbound/so/{id}/cancel
    public function cancel(Request $request, string $id): JsonResponse
    {
        try {
            $so = $this->sb->outbound()->from('so_header')->select('id,status')->eq('id', $id)->first();
            if (!$so) return $this->err('SO tidak ditemukan', 404);
            if (in_array($so['status'], ['DELIVERED','CANCELLED'])) {
                return $this->err('SO tidak bisa dibatalkan', 422);
            }

            $this->sb->outbound()->from('so_header')->eq('id', $id)->update(['status' => 'CANCELLED']);
            $this->sb->outbound()->from('so_detail')->eq('so_id', $id)->update(['status' => 'CANCELLED']);

            return $this->ok(['message' => 'SO dibatalkan']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
