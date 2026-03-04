<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class WarehouseController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $result = $this->sb->master()->from('warehouse')
                ->select('id,kode,nama,alamat,status,created_at')
                ->order('nama', 'asc')
                ->paginate((int)$request->get('page', 1), (int)$request->get('per_page', 50));
            return $this->ok($result);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from('warehouse')->select('*')->eq('id', $id)->first();
            if (!$row) return $this->err('Warehouse tidak ditemukan', 404);
            return $this->ok($row);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['kode' => 'required|string', 'nama' => 'required|string']);
        try {
            $row = $this->sb->master()->from('warehouse')->insert([
                'kode'    => strtoupper($request->kode),
                'nama'    => $request->nama,
                'alamat'  => $request->alamat,
                'status'  => 'ACTIVE',
            ]);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from('warehouse')->eq('id', $id)->update(
                array_filter($request->only(['kode','nama','alamat','status']))
            );
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $code);
    }
    protected function err(string $msg, int $code = 500): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $msg], $code);
    }
}
