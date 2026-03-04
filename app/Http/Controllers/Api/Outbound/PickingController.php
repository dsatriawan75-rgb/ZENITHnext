<?php

namespace App\Http\Controllers\Api\Outbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── PICKING ─────────────────────────────────────────────────────────────────
class PickingController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/outbound/picking  — list task by picker/status
    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->outbound()->from('picking_task')
                ->select('id,status,qty_suggested,qty_picked,created_at,master.item!item_id(kode,nama),master.location!lokasi_id(kode,nama)')
                ->order('created_at', 'asc');
            if ($request->filled('status'))      $q->eq('status', $request->status);
            if ($request->filled('assigned_to')) $q->eq('assigned_to', $request->assigned_to);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',50)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/outbound/picking/{id}/pick — picker scan + input qty
    public function pick(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'qty_picked' => 'required|numeric|min:0',
            'picker_id'  => 'required|uuid',
        ]);
        try {
            $task = $this->sb->outbound()->from('picking_task')
                ->select('*')->eq('id', $id)->first();
            if (!$task)                                  return $this->err('Task tidak ditemukan', 404);
            if ($task['status'] === 'PICKED')            return $this->err('Task sudah selesai', 422);

            $qty = (float) $request->qty_picked;

            // Update task
            $this->sb->outbound()->from('picking_task')->eq('id', $id)->update([
                'qty_picked' => $qty,
                'status'     => 'PICKED',
                'picked_by'  => $request->picker_id,
                'picked_at'  => now()->toIso8601String(),
            ]);

            // Update so_detail
            $this->sb->outbound()->from('so_detail')->eq('id', $task['so_detail_id'])->update([
                'qty_picked' => $qty,
                'status'     => 'PICKED',
            ]);

            // Kurangi stok + release allocation
            $stock = $this->sb->inventory()->from('stock')
                ->select('id,qty_on_hand,qty_allocated')
                ->eq('item_id',  $task['item_id'])
                ->eq('lokasi_id',$task['lokasi_id'])
                ->eq('batch_no', $task['batch_no'])
                ->first();

            if ($stock) {
                $this->sb->inventory()->from('stock')->eq('id', $stock['id'])->update([
                    'qty_on_hand'   => max(0, $stock['qty_on_hand'] - $qty),
                    'qty_allocated' => max(0, $stock['qty_allocated'] - $qty),
                ]);
                $this->sb->inventory()->from('stock_log')->insert([
                    'stock_id'         => $stock['id'],
                    'item_id'          => $task['item_id'],
                    'lokasi_id'        => $task['lokasi_id'],
                    'batch_no'         => $task['batch_no'],
                    'transaction_type' => 'PICKING',
                    'reference_type'   => 'outbound.picking_task',
                    'reference_id'     => $id,
                    'qty_before'       => $stock['qty_on_hand'],
                    'qty_change'       => -$qty,
                    'qty_after'        => $stock['qty_on_hand'] - $qty,
                    'created_by'       => $request->picker_id,
                ]);
            }

            return $this->ok(['message' => 'Picking selesai', 'qty_picked' => $qty]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
