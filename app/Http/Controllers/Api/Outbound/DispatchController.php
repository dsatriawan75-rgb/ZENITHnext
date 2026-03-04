<?php

namespace App\Http\Controllers\Api\Outbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

// ─── DISPATCH ─────────────────────────────────────────────────────────────────
class DispatchController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->outbound()->from('dispatch_task')
                ->select('id,no_surat_jalan,no_kendaraan,nama_driver,status,dispatch_date,outbound.so_header!so_id(no_order,master.customer!customer_id(nama))')
                ->order('created_at', 'desc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',20)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $row = $this->sb->outbound()->from('dispatch_task')->select('*,outbound.so_header!so_id(*)')->eq('id', $id)->first();
            if (!$row) return $this->err('Dispatch tidak ditemukan', 404);
            return $this->ok($row);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/outbound/dispatch — buat dispatch dari SO
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'so_id'          => 'required|uuid',
            'no_surat_jalan' => 'required|string',
            'nama_driver'    => 'required|string',
            'no_kendaraan'   => 'required|string',
            'dispatched_by'  => 'required|uuid',
        ]);
        try {
            $row = $this->sb->outbound()->from('dispatch_task')->insert([
                'so_id'           => $request->so_id,
                'shipping_id'     => $request->shipping_id,
                'no_surat_jalan'  => $request->no_surat_jalan,
                'no_kendaraan'    => strtoupper($request->no_kendaraan),
                'nama_driver'     => $request->nama_driver,
                'no_hp_driver'    => $request->no_hp_driver,
                'total_koli'      => $request->total_koli,
                'total_berat_kg'  => $request->total_berat_kg,
                'status'          => 'DISPATCH',
                'dispatch_date'   => now()->toIso8601String(),
                'dispatched_by'   => $request->dispatched_by,
            ]);

            $this->sb->outbound()->from('so_header')->eq('id', $request->so_id)->update(['status' => 'DISPATCH']);

            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // PATCH /api/outbound/dispatch/{id}/delivered
    public function delivered(Request $request, string $id): JsonResponse
    {
        try {
            $dispatch = $this->sb->outbound()->from('dispatch_task')->select('id,so_id,status')->eq('id', $id)->first();
            if (!$dispatch)                           return $this->err('Dispatch tidak ditemukan', 404);
            if ($dispatch['status'] !== 'DISPATCH')   return $this->err('Status harus DISPATCH', 422);

            $this->sb->outbound()->from('dispatch_task')->eq('id', $id)->update([
                'status'         => 'DELIVERED',
                'delivered_date' => now()->toIso8601String(),
                'foto_bukti_url' => $request->foto_bukti_url,
            ]);
            $this->sb->outbound()->from('so_header')->eq('id', $dispatch['so_id'])->update(['status' => 'DELIVERED']);

            return $this->ok(['message' => 'Delivered confirmed']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
