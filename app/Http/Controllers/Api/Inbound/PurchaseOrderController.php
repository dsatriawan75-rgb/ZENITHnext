<?php

namespace App\Http\Controllers\Api\Inbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PurchaseOrderController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/inbound/po
    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            $q = $this->sb->inbound()->from('po_header')
                ->select('id,no_po,eta,status,created_at,master.supplier!supplier_id(kode,nama)')
                ->eq('warehouse_id', $request->warehouse_id)
                ->order('created_at', 'desc');

            if ($request->filled('status'))      $q->eq('status', $request->status);
            if ($request->filled('supplier_id')) $q->eq('supplier_id', $request->supplier_id);

            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',20)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/inbound/po/{id}
    public function show(string $id): JsonResponse
    {
        try {
            $po = $this->sb->inbound()->from('po_header')
                ->select('*,master.supplier!supplier_id(*),master.warehouse!warehouse_id(kode,nama)')
                ->eq('id', $id)->first();
            if (!$po) return $this->err('PO tidak ditemukan', 404);

            $details = $this->sb->inbound()->from('po_detail')
                ->select('*,master.item!item_id(kode,nama),master.uom!uom_id(kode,nama)')
                ->eq('po_id', $id)->get();

            return $this->ok(['header' => $po, 'details' => $details]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inbound/po
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id' => 'required|uuid',
            'supplier_id'  => 'required|uuid',
            'no_po'        => 'required|string',
            'details'      => 'required|array|min:1',
            'details.*.item_id' => 'required|uuid',
            'details.*.uom_id'  => 'required|uuid',
            'details.*.qty_order' => 'required|numeric|min:0.001',
        ]);
        try {
            $po = $this->sb->inbound()->from('po_header')->insert([
                'no_po'        => $request->no_po,
                'warehouse_id' => $request->warehouse_id,
                'supplier_id'  => $request->supplier_id,
                'eta'          => $request->eta,
                'status'       => 'OPEN',
                'created_by'   => $request->user_id,
            ]);
            $poId = $po[0]['id'];

            $details = array_map(fn($d) => [
                'po_id'     => $poId,
                'item_id'   => $d['item_id'],
                'uom_id'    => $d['uom_id'],
                'qty_order' => $d['qty_order'],
            ], $request->details);

            $this->sb->inbound()->from('po_detail')->insertBatch($details);

            return $this->ok($this->show($poId)->getData(true)['data'], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // PATCH /api/inbound/po/{id}/status
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $request->validate(['status' => 'required|in:OPEN,PARTIAL,RECEIVED,CLOSED,CANCELLED']);
        try {
            $row = $this->sb->inbound()->from('po_header')->eq('id', $id)
                ->update(['status' => $request->status]);
            return $this->ok($row[0] ?? []);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
