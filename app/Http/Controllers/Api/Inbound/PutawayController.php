<?php

namespace App\Http\Controllers\Api\Inbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PutawayController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/inbound/putaway
    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->inbound()->from('putaway_header')
                ->select('id,status,created_at,inbound.gr_header!gr_id(no_gr,tanggal)')
                ->order('created_at', 'desc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',20)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/inbound/putaway/{id}
    public function show(string $id): JsonResponse
    {
        try {
            $putaway = $this->sb->inbound()->from('putaway_header')
                ->select('*,inbound.gr_header!gr_id(no_gr,tanggal)')
                ->eq('id', $id)->first();
            if (!$putaway) return $this->err('Putaway tidak ditemukan', 404);

            $details = $this->sb->inbound()->from('putaway_detail')
                ->select('*,master.item!item_id(kode,nama),master.location!lokasi_id(kode,nama,tipe)')
                ->eq('putaway_id', $id)->get();

            return $this->ok(['header' => $putaway, 'details' => $details]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inbound/putaway/{id}/confirm/{detailId}
    // Picker konfirmasi 1 item sudah ditaruh ke lokasi
    public function confirmDetail(Request $request, string $id, string $detailId): JsonResponse
    {
        $request->validate([
            'lokasi_id'  => 'required|uuid',
            'confirmed_by' => 'required|uuid',
        ]);
        try {
            $detail = $this->sb->inbound()->from('putaway_detail')
                ->select('id,status,item_id,batch_no,expired_date,qty_putaway,putaway_id')
                ->eq('id', $detailId)->eq('putaway_id', $id)->first();

            if (!$detail)                         return $this->err('Detail tidak ditemukan', 404);
            if ($detail['status'] === 'DONE')     return $this->err('Detail sudah selesai', 422);

            // Update detail
            $this->sb->inbound()->from('putaway_detail')->eq('id', $detailId)->update([
                'lokasi_id'    => $request->lokasi_id,
                'status'       => 'DONE',
                'confirmed_by' => $request->confirmed_by,
                'confirmed_at' => now()->toIso8601String(),
            ]);

            // Tambah ke inventory.stock
            $existing = $this->sb->inventory()->from('stock')
                ->select('id,qty_on_hand,qty_allocated')
                ->eq('lokasi_id', $request->lokasi_id)
                ->eq('item_id',   $detail['item_id'])
                ->eq('batch_no',  $detail['batch_no'])
                ->first();

            $putawayHeader = $this->sb->inbound()->from('putaway_header')
                ->select('inbound.gr_header!gr_id(inbound.po_header!po_id(warehouse_id))')
                ->eq('id', $id)->first();
            $warehouseId = $putawayHeader['gr_header']['po_header']['warehouse_id'] ?? null;

            if ($existing) {
                $this->sb->inventory()->from('stock')->eq('id', $existing['id'])->update([
                    'qty_on_hand' => $existing['qty_on_hand'] + $detail['qty_putaway'],
                ]);
                $stockId = $existing['id'];
            } else {
                $newStock = $this->sb->inventory()->from('stock')->insert([
                    'warehouse_id' => $warehouseId,
                    'lokasi_id'    => $request->lokasi_id,
                    'item_id'      => $detail['item_id'],
                    'batch_no'     => $detail['batch_no'],
                    'expired_date' => $detail['expired_date'],
                    'inbound_date' => now()->toDateString(),
                    'qty_on_hand'  => $detail['qty_putaway'],
                    'qty_allocated'=> 0,
                    'status'       => 'ACTIVE',
                ]);
                $stockId = $newStock[0]['id'];
            }

            // Audit log
            $this->sb->inventory()->from('stock_log')->insert([
                'stock_id'         => $stockId,
                'warehouse_id'     => $warehouseId,
                'lokasi_id'        => $request->lokasi_id,
                'item_id'          => $detail['item_id'],
                'batch_no'         => $detail['batch_no'],
                'expired_date'     => $detail['expired_date'],
                'transaction_type' => 'PUTAWAY',
                'reference_type'   => 'inbound.putaway_detail',
                'reference_id'     => $detailId,
                'qty_before'       => $existing['qty_on_hand'] ?? 0,
                'qty_change'       => $detail['qty_putaway'],
                'qty_after'        => ($existing['qty_on_hand'] ?? 0) + $detail['qty_putaway'],
                'created_by'       => $request->confirmed_by,
            ]);

            // Cek apakah semua detail putaway sudah DONE
            $remaining = $this->sb->inbound()->from('putaway_detail')
                ->select('id')->eq('putaway_id', $id)->neq('status', 'DONE')->get();
            if (empty($remaining)) {
                $this->sb->inbound()->from('putaway_header')->eq('id', $id)->update(['status' => 'DONE']);
            }

            return $this->ok(['message' => 'Putaway confirmed', 'stock_id' => $stockId]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
