<?php

namespace App\Services;

/**
 * InventoryStockService — Multi-Schema Edition
 *
 * Semua query pakai schema inventory.*
 */
class InventoryStockService
{
    public function __construct(protected SupabaseService $sb) {}

    public function getStockList(array $filters = [], int $page = 1, int $perPage = 50): array
    {
        $query = $this->sb->inventory()->from('stock')
            ->select('id,warehouse_id,lokasi_id,item_id,batch_no,expired_date,inbound_date,qty_on_hand,qty_allocated,qty_available,status,updated_at,master.item(kode,nama,is_expired),master.location(kode,nama,is_pick_face)')
            ->order('updated_at', 'desc');

        if (!empty($filters['warehouse_id'])) $query->eq('warehouse_id', $filters['warehouse_id']);
        if (!empty($filters['item_id']))      $query->eq('item_id',      $filters['item_id']);
        if (!empty($filters['lokasi_id']))    $query->eq('lokasi_id',    $filters['lokasi_id']);
        if (!empty($filters['status']))       $query->eq('status',       $filters['status']);

        return $query->paginate($page, $perPage);
    }

    public function getByItem(string $itemId): array
    {
        return $this->sb->inventory()->from('stock')
            ->select('*,master.location(kode,nama,tipe,is_pick_face)')
            ->eq('item_id', $itemId)
            ->gt('qty_available', 0)
            ->order('expired_date', 'asc', true)
            ->order('inbound_date', 'asc')
            ->get();
    }

    public function getByLocation(string $lokasiId): array
    {
        return $this->sb->inventory()->from('stock')
            ->select('*,master.item(kode,nama)')
            ->eq('lokasi_id', $lokasiId)
            ->gt('qty_on_hand', 0)
            ->get();
    }

    public function getPickFaceStock(string $itemId): array
    {
        // JOIN ke master.location pakai embedded resource
        return $this->sb->inventory()->from('stock')
            ->select('*,master.location!inner(kode,nama,is_pick_face)')
            ->eq('item_id', $itemId)
            ->gt('qty_available', 0)
            ->eq('status', 'ACTIVE')
            ->get();
    }

    public function allocate(string $stockId, float $qty): array
    {
        $stock = $this->sb->inventory()->from('stock')->select('*')->eq('id', $stockId)->first();
        if (!$stock) throw new \RuntimeException('Stok tidak ditemukan');
        if ($stock['qty_available'] < $qty) {
            throw new \RuntimeException("Qty tersedia ({$stock['qty_available']}) tidak cukup untuk alokasi {$qty}");
        }

        $updated = $this->sb->inventory()->from('stock')->eq('id', $stockId)->update([
            'qty_allocated' => $stock['qty_allocated'] + $qty,
        ]);

        $this->writeLog($stockId, $stock, 'ALLOCATION', null, null, $qty);
        return $updated[0];
    }

    public function release(string $stockId, float $qty): array
    {
        $stock = $this->sb->inventory()->from('stock')->select('*')->eq('id', $stockId)->first();
        if (!$stock) throw new \RuntimeException('Stok tidak ditemukan');

        $newAllocated = max(0, $stock['qty_allocated'] - $qty);
        $updated = $this->sb->inventory()->from('stock')->eq('id', $stockId)->update([
            'qty_allocated' => $newAllocated,
        ]);

        $this->writeLog($stockId, $stock, 'RELEASE', null, null, -$qty);
        return $updated[0];
    }

    public function move(string $fromStockId, string $toLokasiId, float $qty, string $reason = 'MOVEMENT'): array
    {
        $fromStock = $this->sb->inventory()->from('stock')->select('*')->eq('id', $fromStockId)->first();
        if (!$fromStock)                         throw new \RuntimeException('Stok asal tidak ditemukan');
        if ($fromStock['qty_available'] < $qty)  throw new \RuntimeException('Qty tidak mencukupi');

        // Kurangi dari source
        $this->sb->inventory()->from('stock')->eq('id', $fromStockId)->update([
            'qty_on_hand' => $fromStock['qty_on_hand'] - $qty,
        ]);

        // Tambah di tujuan (upsert by warehouse+lokasi+item+batch)
        $existing = $this->sb->inventory()->from('stock')
            ->select('id,qty_on_hand')
            ->eq('warehouse_id', $fromStock['warehouse_id'])
            ->eq('lokasi_id',    $toLokasiId)
            ->eq('item_id',      $fromStock['item_id'])
            ->eq('batch_no',     $fromStock['batch_no'])
            ->first();

        if ($existing) {
            $this->sb->inventory()->from('stock')->eq('id', $existing['id'])->update([
                'qty_on_hand' => $existing['qty_on_hand'] + $qty,
            ]);
        } else {
            $this->sb->inventory()->from('stock')->insert([
                'warehouse_id'  => $fromStock['warehouse_id'],
                'lokasi_id'     => $toLokasiId,
                'item_id'       => $fromStock['item_id'],
                'batch_no'      => $fromStock['batch_no'],
                'expired_date'  => $fromStock['expired_date'],
                'inbound_date'  => $fromStock['inbound_date'],
                'qty_on_hand'   => $qty,
                'qty_allocated' => 0,
                'status'        => 'ACTIVE',
            ]);
        }

        $this->writeLog($fromStockId, $fromStock, 'MOVEMENT', 'movement_task', null, -$qty);
        return ['success' => true, 'qty_moved' => $qty];
    }

    protected function writeLog(
        string $stockId,
        array  $stock,
        string $txType,
        ?string $refType,
        ?string $refId,
        float  $qtyChange
    ): void {
        $this->sb->inventory()->from('stock_log')->insert([
            'stock_id'         => $stockId,
            'warehouse_id'     => $stock['warehouse_id'],
            'lokasi_id'        => $stock['lokasi_id'],
            'item_id'          => $stock['item_id'],
            'batch_no'         => $stock['batch_no'],
            'expired_date'     => $stock['expired_date'],
            'transaction_type' => $txType,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'qty_before'       => $stock['qty_on_hand'],
            'qty_change'       => $qtyChange,
            'qty_after'        => $stock['qty_on_hand'] + $qtyChange,
        ]);
    }
}
