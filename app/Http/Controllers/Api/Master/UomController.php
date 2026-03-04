<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class UomController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(): JsonResponse
    {
        try {
            $rows = $this->sb->master()->from('uom')
                ->select('id,kode,nama,created_at')
                ->order('kode', 'asc')
                ->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['kode' => 'required|string', 'nama' => 'required|string']);
        try {
            $row = $this->sb->master()->from('uom')->insert([
                'kode' => strtoupper($request->kode),
                'nama' => $request->nama,
            ]);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from('uom')->select('*')->eq('id', $id)->first();
            if (!$row) return $this->err('UOM tidak ditemukan', 404);
            return $this->ok($row);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from('uom')->eq('id', $id)
                ->update(array_filter($request->only(['kode','nama'])));
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // Konversi UOM per item
    public function konversi(string $itemId): JsonResponse
    {
        try {
            $rows = $this->sb->master()->from('convert_uom')
                ->select('*,uom1:master.uom!uom1_id(kode,nama),uom2:master.uom!uom2_id(kode,nama),uom3:master.uom!uom3_id(kode,nama)')
                ->eq('item_id', $itemId)
                ->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function storeKonversi(Request $request): JsonResponse
    {
        $request->validate(['item_id' => 'required|uuid', 'uom1_id' => 'required|uuid']);
        try {
            $row = $this->sb->master()->from('convert_uom')->upsert([
                'item_id'       => $request->item_id,
                'uom1_id'       => $request->uom1_id,
                'uom2_id'       => $request->uom2_id,
                'uom3_id'       => $request->uom3_id,
                'uom1_to_uom2'  => $request->uom1_to_uom2,
                'uom2_to_uom3'  => $request->uom2_to_uom3,
                'uom1_to_uom3'  => $request->uom1_to_uom3,
            ], 'item_id');
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
