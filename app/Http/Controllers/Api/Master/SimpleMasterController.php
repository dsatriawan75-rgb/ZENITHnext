<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

abstract class SimpleMasterController extends Controller
{
    protected string $table;
    protected array  $requiredFields  = ['kode','nama'];
    protected array  $fillableFields  = ['kode','nama','deskripsi','status'];

    public function __construct(protected SupabaseService $sb) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $q = $this->sb->master()->from($this->table)
                ->select('id,kode,nama,status,created_at')
                ->order('nama', 'asc');
            if ($request->filled('status')) $q->eq('status', $request->status);
            if ($request->filled('search')) $q->ilike('nama', '%'.$request->search.'%');
            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',100)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from($this->table)->select('*')->eq('id', $id)->first();
            if (!$row) return $this->err('Data tidak ditemukan', 404);
            return $this->ok($row);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $rules = collect($this->requiredFields)->mapWithKeys(fn($f) => [$f => 'required|string'])->toArray();
        $request->validate($rules);
        try {
            $data = $request->only($this->fillableFields);
            if (isset($data['kode'])) $data['kode'] = strtoupper($data['kode']);
            $data['status'] = 'ACTIVE';
            $row = $this->sb->master()->from($this->table)->insert($data);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $data = array_filter($request->only($this->fillableFields), fn($v) => $v !== null);
            $row  = $this->sb->master()->from($this->table)->eq('id', $id)->update($data);
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from($this->table)->eq('id', $id)->update(['status' => 'INACTIVE']);
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
