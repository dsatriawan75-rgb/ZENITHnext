<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── REPLENISH ────────────────────────────────────────────────────────────────
class ReplenishController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/inventory/replenish/rules
    public function rules(Request $request): JsonResponse
    {
        try {
            $rows = $this->sb->inventory()->from('replenish_rule')
                ->select('*,master.item!item_id(kode,nama),pf:master.location!pickface_lokasi_id(kode,nama),buf:master.location!buffer_lokasi_id(kode,nama)')
                ->eq('aktif', true)->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inventory/replenish/rules
    public function storeRule(Request $request): JsonResponse
    {
        $request->validate([
            'item_id'             => 'required|uuid',
            'pickface_lokasi_id'  => 'required|uuid',
            'buffer_lokasi_id'    => 'required|uuid',
            'min_qty'             => 'required|numeric',
            'max_qty'             => 'required|numeric|gt:min_qty',
        ]);
        try {
            $row = $this->sb->inventory()->from('replenish_rule')->upsert([
                'item_id'            => $request->item_id,
                'pickface_lokasi_id' => $request->pickface_lokasi_id,
                'buffer_lokasi_id'   => $request->buffer_lokasi_id,
                'base_uom_id'        => $request->base_uom_id,
                'min_qty'            => $request->min_qty,
                'max_qty'            => $request->max_qty,
                'aktif'              => true,
                'created_by'         => $request->user_id,
            ], 'item_id,pickface_lokasi_id');
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/inventory/replenish/needs — item yang butuh replenish
    public function needs(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $result = $this->sb->inventory()->rpc('check_replenishment_needs', [
                'p_warehouse_id' => $request->warehouse_id
            ]);
            return $this->ok($result ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/inventory/replenish/tasks
    public function tasks(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->inventory()->from('replenish_task')
                ->select('*,master.item!item_id(kode,nama),from_lok:master.location!from_lokasi_id(kode,nama),to_lok:master.location!to_lokasi_id(kode,nama)')
                ->order('triggered_at', 'desc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',50)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inventory/replenish/tasks
    public function storeTask(Request $request): JsonResponse
    {
        $request->validate([
            'item_id'         => 'required|uuid',
            'from_lokasi_id'  => 'required|uuid',
            'to_lokasi_id'    => 'required|uuid',
            'qty_replenish'   => 'required|numeric|min:0.001',
        ]);
        try {
            $row = $this->sb->inventory()->from('replenish_task')->insert([
                'rule_id'        => $request->rule_id,
                'item_id'        => $request->item_id,
                'from_lokasi_id' => $request->from_lokasi_id,
                'to_lokasi_id'   => $request->to_lokasi_id,
                'batch_no'       => $request->batch_no,
                'expired_date'   => $request->expired_date,
                'qty_replenish'  => $request->qty_replenish,
                'assigned_to'    => $request->assigned_to,
                'status'         => 'OPEN',
            ]);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // PATCH /api/inventory/replenish/tasks/{id}/done
    public function doneTask(Request $request, string $id): JsonResponse
    {
        $request->validate(['qty_actual' => 'required|numeric|min:0', 'user_id' => 'required|uuid']);
        try {
            $task = $this->sb->inventory()->from('replenish_task')->select('*')->eq('id', $id)->first();
            if (!$task || $task['status'] !== 'OPEN') return $this->err('Task tidak tersedia', 422);

            $qty = (float) $request->qty_actual;

            // Update task
            $this->sb->inventory()->from('replenish_task')->eq('id', $id)->update([
                'qty_actual'   => $qty,
                'status'       => 'DONE',
                'completed_at' => now()->toIso8601String(),
            ]);

            // Kurangi dari buffer
            $fromStock = $this->sb->inventory()->from('stock')
                ->select('id,qty_on_hand')->eq('lokasi_id', $task['from_lokasi_id'])
                ->eq('item_id', $task['item_id'])->first();
            if ($fromStock) {
                $this->sb->inventory()->from('stock')->eq('id', $fromStock['id'])
                    ->update(['qty_on_hand' => max(0, $fromStock['qty_on_hand'] - $qty)]);
            }

            // Tambah ke pick face
            $toStock = $this->sb->inventory()->from('stock')
                ->select('id,qty_on_hand')->eq('lokasi_id', $task['to_lokasi_id'])
                ->eq('item_id', $task['item_id'])->first();
            if ($toStock) {
                $this->sb->inventory()->from('stock')->eq('id', $toStock['id'])
                    ->update(['qty_on_hand' => $toStock['qty_on_hand'] + $qty]);
            }

            // Stock log
            $this->sb->inventory()->from('stock_log')->insert([
                'item_id'          => $task['item_id'],
                'lokasi_id'        => $task['to_lokasi_id'],
                'batch_no'         => $task['batch_no'] ?? 'DEFAULT',
                'transaction_type' => 'REPLENISHMENT',
                'reference_type'   => 'inventory.replenish_task',
                'reference_id'     => $id,
                'qty_before'       => $toStock['qty_on_hand'] ?? 0,
                'qty_change'       => $qty,
                'qty_after'        => ($toStock['qty_on_hand'] ?? 0) + $qty,
                'created_by'       => $request->user_id,
            ]);

            return $this->ok(['message' => 'Replenishment selesai']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
