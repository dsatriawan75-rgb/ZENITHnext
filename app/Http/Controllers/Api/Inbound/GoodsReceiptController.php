<?php

namespace App\Http\Controllers\Api\Inbound;

use App\Http\Controllers\Controller;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class GoodsReceiptController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    // GET /api/inbound/gr
    public function index(Request $request): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|uuid']);
        try {
            // Join via po_header untuk filter by warehouse
            $q = $this->sb->inbound()->from('gr_header')
                ->select('id,no_gr,tanggal,status,created_at,inbound.po_header!po_id(no_po,warehouse_id,master.supplier!supplier_id(nama))')
                ->order('created_at', 'desc');

            if ($request->filled('status')) $q->eq('status', $request->status);
            if ($request->filled('po_id'))  $q->eq('po_id', $request->po_id);

            return $this->ok($q->paginate((int)$request->get('page',1),(int)$request->get('per_page',20)));
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // GET /api/inbound/gr/{id}
    public function show(string $id): JsonResponse
    {
        try {
            $gr = $this->sb->inbound()->from('gr_header')
                ->select('*,inbound.po_header!po_id(no_po,supplier_id,master.supplier!supplier_id(nama))')
                ->eq('id', $id)->first();
            if (!$gr) return $this->err('GR tidak ditemukan', 404);

            $details = $this->sb->inbound()->from('gr_detail')
                ->select('*,master.item!item_id(kode,nama,is_expired),master.uom!uom_id(kode,nama)')
                ->eq('gr_id', $id)->get();

            return $this->ok(['header' => $gr, 'details' => $details]);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inbound/gr — buat GR dari PO
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'po_id'    => 'required|uuid',
            'no_gr'    => 'required|string',
            'tanggal'  => 'nullable|date',
            'details'  => 'required|array|min:1',
            'details.*.item_id'      => 'required|uuid',
            'details.*.uom_id'       => 'required|uuid',
            'details.*.qty_received' => 'required|numeric|min:0',
            'details.*.batch_no'     => 'nullable|string',
            'details.*.expired_date' => 'nullable|date',
        ]);
        try {
            // Validasi PO masih OPEN/PARTIAL
            $po = $this->sb->inbound()->from('po_header')->select('id,status')->eq('id', $request->po_id)->first();
            if (!$po || !in_array($po['status'], ['OPEN','PARTIAL'])) {
                return $this->err('PO tidak tersedia untuk penerimaan', 422);
            }

            $gr = $this->sb->inbound()->from('gr_header')->insert([
                'no_gr'       => $request->no_gr,
                'po_id'       => $request->po_id,
                'tanggal'     => $request->tanggal ?? now()->toDateString(),
                'status'      => 'OPEN',
                'received_by' => $request->user_id,
            ]);
            $grId = $gr[0]['id'];

            $details = array_map(fn($d) => [
                'gr_id'        => $grId,
                'po_detail_id' => $d['po_detail_id'] ?? null,
                'item_id'      => $d['item_id'],
                'uom_id'       => $d['uom_id'],
                'batch_no'     => $d['batch_no'] ?? 'DEFAULT',
                'barcode'      => $d['barcode'] ?? null,
                'expired_date' => $d['expired_date'] ?? null,
                'qty_received' => $d['qty_received'],
                'qty_accepted' => $d['qty_accepted'] ?? $d['qty_received'],
                'qty_rejected' => $d['qty_rejected'] ?? 0,
                'qty_base_uom' => $d['qty_base_uom'] ?? $d['qty_received'],
                'qc_note'      => $d['qc_note'] ?? null,
            ], $request->details);

            $this->sb->inbound()->from('gr_detail')->insertBatch($details);

            // Update PO status ke PARTIAL
            $this->sb->inbound()->from('po_header')->eq('id', $request->po_id)->update(['status' => 'PARTIAL']);

            return $this->ok($this->show($grId)->getData(true)['data'], 201);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    // POST /api/inbound/gr/{id}/done — selesaikan GR → generate putaway
    public function done(Request $request, string $id): JsonResponse
    {
        try {
            $gr = $this->sb->inbound()->from('gr_header')->select('id,status,po_id')->eq('id', $id)->first();
            if (!$gr)                      return $this->err('GR tidak ditemukan', 404);
            if ($gr['status'] !== 'OPEN')  return $this->err('GR sudah selesai atau dibatalkan', 422);

            // Update GR ke DONE
            $this->sb->inbound()->from('gr_header')->eq('id', $id)->update(['status' => 'DONE']);

            // Auto-generate putaway_header
            $putaway = $this->sb->inbound()->from('putaway_header')->insert([
                'gr_id'      => $id,
                'status'     => 'OPEN',
                'created_by' => $request->user_id,
            ]);
            $putawayId = $putaway[0]['id'];

            // Buat putaway_detail dari semua gr_detail yang accepted
            $grDetails = $this->sb->inbound()->from('gr_detail')
                ->select('*,master.item!item_id(is_expired)')
                ->eq('gr_id', $id)
                ->gt('qty_accepted', 0)
                ->get();

            if (!empty($grDetails)) {
                $putawayDetails = array_map(fn($d) => [
                    'putaway_id'   => $putawayId,
                    'gr_detail_id' => $d['id'],
                    'item_id'      => $d['item_id'],
                    'lokasi_id'    => $request->default_lokasi_id, // staging default
                    'batch_no'     => $d['batch_no'],
                    'expired_date' => $d['expired_date'],
                    'qty_putaway'  => $d['qty_accepted'],
                    'metode'       => $d['master']['item']['is_expired'] ? 'FEFO' : 'FIFO',
                    'status'       => 'OPEN',
                ], $grDetails);
                $this->sb->inbound()->from('putaway_detail')->insertBatch($putawayDetails);
            }

            return $this->ok(['gr_id' => $id, 'putaway_id' => $putawayId, 'message' => 'GR selesai, putaway task dibuat']);
        } catch (\Exception $e) { return $this->err($e->getMessage()); }
    }

    protected function ok(mixed $d, int $c = 200): JsonResponse { return response()->json(['success'=>true,'data'=>$d],$c); }
    protected function err(string $m, int $c = 500): JsonResponse { return response()->json(['success'=>false,'message'=>$m],$c); }
}
