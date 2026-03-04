<?php

namespace App\Http\Controllers\Api\Outbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── PACK ─────────────────────────────────────────────────────────────────────
class PackController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->outbound()->from('pack_task')
                ->select('id,status,total_koli,created_at')
                ->order('created_at', 'asc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',50)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function pack(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'packer_id'  => 'required|uuid',
            'total_koli' => 'required|integer|min:1',
        ]);
        try {
            $task = $this->sb->outbound()->from('pack_task')->select('id,status,so_detail_id')->eq('id', $id)->first();
            if (!$task)                      return $this->err('Task tidak ditemukan', 404);
            if ($task['status'] === 'PACKED') return $this->err('Task sudah di-pack', 422);

            $this->sb->outbound()->from('pack_task')->eq('id', $id)->update([
                'status'     => 'PACKED',
                'total_koli' => $request->total_koli,
                'packed_by'  => $request->packer_id,
                'packed_at'  => now()->toIso8601String(),
            ]);
            $this->sb->outbound()->from('so_detail')->eq('id', $task['so_detail_id'])->update(['status' => 'PACKED']);

            return $this->ok(['message' => 'Packing selesai']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
