<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── OPNAME ───────────────────────────────────────────────────────────────────
class OpnameController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $rows = $this->sb->inventory()->from('opname_header')
                ->select('id,no_opname,tipe,tanggal,status,created_at,master.zone!zone_id(kode,nama)')
                ->eq('warehouse_id', $request->warehouse_id)
                ->order('tanggal', 'desc')
                ->paginate((int)$request->get('page',1),(int)$request->get('per_page',20));
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $header  = $this->sb->inventory()->from('opname_header')->select('*')->eq('id', $id)->first();
            if (!$header) return $this->err('Opname tidak ditemukan', 404);
            $details = $this->sb->inventory()->from('opname_detail')
                ->select('*,master.item!item_id(kode,nama),master.location!lokasi_id(kode,nama)')
                ->eq('opname_id', $id)->get();
            return $this->ok(['header' => $header, 'details' => $details]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id' => 'required|uuid',
            'no_opname'    => 'required|string',
            'tipe'         => 'required|in:FULL,CYCLE_COUNT,SPOT_CHECK',
        ]);
        try {
            $header = $this->sb->inventory()->from('opname_header')->insert([
                'no_opname'    => $request->no_opname,
                'warehouse_id' => $request->warehouse_id,
                'zone_id'      => $request->zone_id,
                'tipe'         => $request->tipe,
                'tanggal'      => $request->tanggal ?? now()->toDateString(),
                'status'       => 'DRAFT',
                'created_by'   => $request->user_id,
            ]);
            return $this->ok($header[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inventory/opname/{id}/count — input hitungan fisik
    public function count(Request $request, string $id, string $detailId): JsonResponse
    {
        $request->validate([
            'qty_fisik'    => 'required|numeric|min:0',
            'counted_by'   => 'required|uuid',
        ]);
        try {
            $qty    = (float) $request->qty_fisik;
            $detail = $this->sb->inventory()->from('opname_detail')->select('qty_system')->eq('id', $detailId)->first();
            if (!$detail) return $this->err('Detail tidak ditemukan', 404);

            $qtySystem = (float) ($detail['qty_system'] ?? 0);
            $selisih   = $qty - $qtySystem;
            $status    = $selisih == 0 ? 'MATCH' : ($selisih > 0 ? 'OVER' : 'SHORT');

            $this->sb->inventory()->from('opname_detail')->eq('id', $detailId)->update([
                'qty_fisik'      => $qty,
                'status_selisih' => $status,
                'counted_by'     => $request->counted_by,
                'noted_at'       => now()->toIso8601String(),
            ]);
            return $this->ok(['status_selisih' => $status, 'selisih' => $selisih]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
