<?php

namespace App\Http\Controllers\Api\Outbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── CHECK ────────────────────────────────────────────────────────────────────
class CheckController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->outbound()->from('check_task')
                ->select('id,status,qty_pick,created_at,master.item!item_id(kode,nama)')
                ->order('created_at', 'asc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',50)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function check(Request $request, string $id): JsonResponse
    {
        $request->validate(['checker_id' => 'required|uuid']);
        try {
            $task = $this->sb->outbound()->from('check_task')->select('id,status,so_detail_id')->eq('id', $id)->first();
            if (!$task)                       return $this->err('Task tidak ditemukan', 404);
            if ($task['status'] === 'CHECKED') return $this->err('Task sudah dicek', 422);

            $this->sb->outbound()->from('check_task')->eq('id', $id)->update([
                'status'     => 'CHECKED',
                'checked_by' => $request->checker_id,
                'checked_at' => now()->toIso8601String(),
            ]);
            $this->sb->outbound()->from('so_detail')->eq('id', $task['so_detail_id'])->update(['status' => 'CHECKED']);

            return $this->ok(['message' => 'Check selesai']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
