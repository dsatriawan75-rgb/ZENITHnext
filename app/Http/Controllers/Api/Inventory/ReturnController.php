<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── RETURN ───────────────────────────────────────────────────────────────────
class ReturnController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $rows = $this->sb->inventory()->from('return_header')
                ->select('id,no_return,tanggal,alasan,status,master.customer!customer_id(nama)')
                ->eq('warehouse_id', $request->warehouse_id)
                ->order('tanggal', 'desc')
                ->paginate((int)$request->get('page',1),(int)$request->get('per_page',20));
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $header  = $this->sb->inventory()->from('return_header')->select('*,master.customer!customer_id(*)')->eq('id', $id)->first();
            if (!$header) return $this->err('Return tidak ditemukan', 404);
            $details = $this->sb->inventory()->from('return_detail')
                ->select('*,master.item!item_id(kode,nama),master.location!lokasi_id(kode,nama)')
                ->eq('return_id', $id)->get();
            return $this->ok(['header' => $header, 'details' => $details]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'customer_id'  => 'required|uuid',
            'warehouse_id' => 'required|uuid',
            'no_return'    => 'required|string',
            'details'      => 'required|array|min:1',
            'details.*.item_id'  => 'required|uuid',
            'details.*.qty'      => 'required|numeric|min:0.001',
            'details.*.kondisi'  => 'required|in:GOOD,DAMAGED,EXPIRED',
            'details.*.action'   => 'required|in:PUTBACK_STOCK,QUARANTINE,DESTROY',
        ]);
        try {
            $header = $this->sb->inventory()->from('return_header')->insert([
                'no_return'    => $request->no_return,
                'so_id'        => $request->so_id,
                'customer_id'  => $request->customer_id,
                'warehouse_id' => $request->warehouse_id,
                'alasan'       => $request->alasan,
                'status'       => 'OPEN',
                'created_by'   => $request->user_id,
            ]);
            $returnId = $header[0]['id'];

            $details = array_map(fn($d) => [
                'return_id'    => $returnId,
                'item_id'      => $d['item_id'],
                'batch_no'     => $d['batch_no'] ?? null,
                'expired_date' => $d['expired_date'] ?? null,
                'qty'          => $d['qty'],
                'kondisi'      => $d['kondisi'],
                'action'       => $d['action'],
                'lokasi_id'    => $d['lokasi_id'] ?? null,
                'note'         => $d['note'] ?? null,
            ], $request->details);

            $this->sb->inventory()->from('return_detail')->insertBatch($details);
            return $this->ok(['id' => $returnId, 'no_return' => $request->no_return], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // PATCH /api/inventory/return/{id}/process — proses return (masuk/hapus stok)
    public function process(Request $request, string $id): JsonResponse
    {
        $request->validate(['user_id' => 'required|uuid']);
        try {
            $details = $this->sb->inventory()->from('return_detail')
                ->select('*')->eq('return_id', $id)->get();

            foreach ($details as $d) {
                if ($d['action'] === 'PUTBACK_STOCK' && $d['lokasi_id']) {
                    // Masukkan kembali ke stok
                    $existing = $this->sb->inventory()->from('stock')
                        ->select('id,qty_on_hand')->eq('lokasi_id', $d['lokasi_id'])
                        ->eq('item_id', $d['item_id'])->first();
                    if ($existing) {
                        $this->sb->inventory()->from('stock')->eq('id', $existing['id'])
                            ->update(['qty_on_hand' => $existing['qty_on_hand'] + $d['qty']]);
                    }
                    $this->sb->inventory()->from('stock_log')->insert([
                        'item_id'          => $d['item_id'],
                        'lokasi_id'        => $d['lokasi_id'],
                        'batch_no'         => $d['batch_no'] ?? 'DEFAULT',
                        'transaction_type' => 'RETURN',
                        'reference_type'   => 'inventory.return_detail',
                        'reference_id'     => $d['id'],
                        'qty_before'       => $existing['qty_on_hand'] ?? 0,
                        'qty_change'       => $d['qty'],
                        'qty_after'        => ($existing['qty_on_hand'] ?? 0) + $d['qty'],
                        'created_by'       => $request->user_id,
                    ]);
                }

                $this->sb->inventory()->from('return_detail')->eq('id', $d['id'])->update([
                    'processed_by' => $request->user_id,
                    'processed_at' => now()->toIso8601String(),
                ]);
            }

            $this->sb->inventory()->from('return_header')->eq('id', $id)->update(['status' => 'PROCESSED']);
            return $this->ok(['message' => 'Return diproses']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
