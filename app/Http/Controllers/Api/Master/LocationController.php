<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class LocationController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/master/locations
    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $q = $this->sb->master()->from('location')
                ->select('id,kode,nama,tipe,row_code,column_code,level_code,kapasitas_max,kapasitas_terpakai,kapasitas_uom,is_buffer,is_pick_face,is_storage,status,master.zone!zone_id(kode,nama)')
                ->eq('warehouse_id', $request->warehouse_id)
                ->order('kode', 'asc');

            if ($request->filled('tipe'))        $q->eq('tipe', $request->tipe);
            if ($request->filled('status'))      $q->eq('status', $request->status);
            if ($request->filled('zone_id'))     $q->eq('zone_id', $request->zone_id);
            if ($request->boolean('is_pick_face')) $q->eq('is_pick_face', true);

            return $this->ok($q->paginate((int)$request->get('page',1), (int)$request->get('per_page',100)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $row = $this->sb->master()->from('location')
                ->select('*,master.zone!zone_id(*),master.warehouse!warehouse_id(kode,nama)')
                ->eq('id', $id)->first();
            if (!$row) return $this->err('Lokasi tidak ditemukan', 404);
            return $this->ok($row);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id' => 'required|uuid',
            'kode'         => 'required|string',
            'tipe'         => 'required|in:BUFFER,STORAGE,PICK_FACE,STAGING,QUARANTINE',
        ]);
        try {
            $row = $this->sb->master()->from('location')->insert([
                'warehouse_id'  => $request->warehouse_id,
                'zone_id'       => $request->zone_id,
                'kode'          => strtoupper($request->kode),
                'nama'          => $request->nama,
                'tipe'          => $request->tipe,
                'row_code'      => $request->row_code,
                'column_code'   => $request->column_code,
                'level_code'    => $request->level_code,
                'kapasitas_max' => $request->kapasitas_max ?? 0,
                'kapasitas_uom' => $request->kapasitas_uom,
                'kapasitas_type'=> $request->kapasitas_type,
                'is_buffer'     => $request->boolean('is_buffer', false),
                'is_pick_face'  => $request->tipe === 'PICK_FACE',
                'is_storage'    => in_array($request->tipe, ['STORAGE','BUFFER']),
                'status'        => 'AVAILABLE',
            ]);
            return $this->ok($row[0], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $data = array_filter($request->only([
                'kode','nama','tipe','zone_id','row_code','column_code','level_code',
                'kapasitas_max','kapasitas_uom','kapasitas_type',
                'is_buffer','is_pick_face','is_storage','status',
            ]), fn($v) => $v !== null);
            $row = $this->sb->master()->from('location')->eq('id', $id)->update($data);
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/master/locations/{id}/stock — isi stok lokasi ini
    public function stock(string $id): JsonResponse
    {
        try {
            $rows = $this->sb->inventory()->from('stock')
                ->select('*,master.item!item_id(kode,nama,is_expired)')
                ->eq('lokasi_id', $id)
                ->gt('qty_on_hand', 0)
                ->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/master/zones
    public function zones(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $rows = $this->sb->master()->from('zone')
                ->select('id,kode,nama,deskripsi')
                ->eq('warehouse_id', $request->warehouse_id)
                ->order('kode', 'asc')->get();
            return $this->ok($rows);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
