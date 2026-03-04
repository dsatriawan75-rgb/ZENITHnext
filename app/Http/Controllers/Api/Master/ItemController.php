<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ItemController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/master/items
    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'nullable|uuid']);
        try {
            $q = $this->sb->master()->from('item')
                ->select('id,kode,barcode_1,nama,is_expired,prioritas,status,created_at,master.kategori_item!kategori_id(kode,nama),master.brand!brand_id(kode,nama)')
                ->order('nama', 'asc');

            if ($request->filled('search'))  $q->ilike('nama', '%'.$request->search.'%');
            if ($request->filled('status'))  $q->eq('status', $request->status);
            if ($request->filled('kategori_id')) $q->eq('kategori_id', $request->kategori_id);
            if ($request->filled('brand_id'))    $q->eq('brand_id', $request->brand_id);
            if ($request->boolean('is_expired'))  $q->eq('is_expired', true);

            return $this->ok($q->paginate((int)$request->get('page',1), (int)$request->get('per_page',50)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/master/items/{id}
    public function show(string $id): JsonResponse
    {
        try {
            $item = $this->sb->master()->from('item')
                ->select('*,master.kategori_item!kategori_id(*),master.brand!brand_id(*),master.convert_uom(*))')
                ->eq('id', $id)->first();
            if (!$item) return $this->err('Item tidak ditemukan', 404);
            return $this->ok($item);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/master/items
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'kode'         => 'required|string|max:100',
            'nama'         => 'required|string',
            'kategori_id'  => 'required|uuid',
            'brand_id'     => 'required|uuid',
            'is_expired'   => 'boolean',
        ]);
        try {
            $row = $this->sb->master()->from('item')->insert([
                'kode'        => strtoupper($request->kode),
                'barcode_1'   => $request->barcode_1,
                'barcode_2'   => $request->barcode_2,
                'nama'        => $request->nama,
                'kategori_id' => $request->kategori_id,
                'brand_id'    => $request->brand_id,
                'panjang'     => $request->panjang,
                'lebar'       => $request->lebar,
                'tinggi'      => $request->tinggi,
                'berat'       => $request->berat,
                'is_expired'  => $request->boolean('is_expired', false),
                'prioritas'   => $request->boolean('prioritas', false),
                'status'      => 'ACTIVE',
            ]);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // PUT /api/master/items/{id}
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $data = array_filter($request->only([
                'kode','barcode_1','barcode_2','nama','kategori_id','brand_id',
                'panjang','lebar','tinggi','berat','is_expired','prioritas','status',
            ]), fn($v) => $v !== null);

            $row = $this->sb->master()->from('item')->eq('id', $id)->update($data);
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // DELETE /api/master/items/{id} — soft delete (set status INACTIVE)
    public function destroy(string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from('item')->eq('id', $id)->update(['status' => 'INACTIVE']);
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/master/items/{id}/stock — stok item di semua lokasi
    public function stock(string $id): JsonResponse
    {
        try {
            $rows = $this->sb->inventory()->from('stock')
                ->select('*,master.location!lokasi_id(kode,nama,tipe,is_pick_face)')
                ->eq('item_id', $id)
                ->gt('qty_on_hand', 0)
                ->order('expired_date', 'asc', true)
                ->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
