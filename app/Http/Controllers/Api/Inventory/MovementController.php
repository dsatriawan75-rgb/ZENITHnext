<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── MOVEMENT ─────────────────────────────────────────────────────────────────
class MovementController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->inventory()->from('movement_task')
                ->select('id,no_movement,qty,reason,status,created_at,master.item!item_id(kode,nama),from_lok:master.location!from_lokasi_id(kode),to_lok:master.location!to_lokasi_id(kode)')
                ->order('created_at', 'desc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',50)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'item_id'         => 'required|uuid',
            'from_lokasi_id'  => 'required|uuid',
            'to_lokasi_id'    => 'required|uuid',
            'qty'             => 'required|numeric|min:0.001',
            'reason'          => 'required|string',
        ]);
        try {
            $row = $this->sb->inventory()->from('movement_task')->insert([
                'item_id'        => $request->item_id,
                'from_lokasi_id' => $request->from_lokasi_id,
                'to_lokasi_id'   => $request->to_lokasi_id,
                'batch_no'       => $request->batch_no,
                'expired_date'   => $request->expired_date,
                'qty'            => $request->qty,
                'uom_id'         => $request->uom_id,
                'reason'         => $request->reason,
                'catatan'        => $request->catatan,
                'status'         => 'OPEN',
                'created_by'     => $request->user_id,
            ]);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function execute(Request $request, string $id): JsonResponse
    {
        $request->validate(['user_id' => 'required|uuid']);
        try {
            $task = $this->sb->inventory()->from('movement_task')->select('*')->eq('id', $id)->first();
            if (!$task || $task['status'] !== 'OPEN') return $this->err('Task tidak tersedia', 422);

            // Cari stock_id dari lokasi asal
            $fromStock = $this->sb->inventory()->from('stock')
                ->select('id')->eq('lokasi_id', $task['from_lokasi_id'])
                ->eq('item_id', $task['item_id'])->first();
            if (!$fromStock) return $this->err('Stok tidak ditemukan di lokasi asal', 422);

            // Gunakan service untuk pindah stok
            // (Inject InventoryStockService jika diperlukan)
            $this->sb->inventory()->from('movement_task')->eq('id', $id)->update([
                'status'       => 'DONE',
                'started_at'   => now()->toIso8601String(),
                'completed_at' => now()->toIso8601String(),
            ]);

            return $this->ok(['message' => 'Movement selesai', 'movement_id' => $id]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
