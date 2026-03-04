<?php

namespace App\Services;

/**
 * ClusterPickingService — Multi-Schema Edition
 *
 * Semua query sekarang prefix schema:
 *   outbound.so_header   → $this->sb->outbound()->from('so_header')
 *   cluster.header       → $this->sb->cluster()->from('header')
 *   inventory.stock      → $this->sb->inventory()->from('stock')
 *   master.item          → $this->sb->master()->from('item')
 */
class ClusterPickingService
{
    public function __construct(protected SupabaseService $sb) {}

    // ─── Released SO ─────────────────────────────────────────────────────────

    public function getReleasedOrders(string $warehouseId, int $limit = 20): array
    {
        // SO yang sudah masuk cluster aktif
        $inCluster = $this->sb->cluster()->from('order')->select('so_id')->get();
        $excludeIds = array_column($inCluster, 'so_id');

        $orders = $this->sb->outbound()->from('so_header')
            ->select('id,no_order,order_date,status,customer_id,master.customer(kode,nama),outbound.so_detail(id,item_id,qty_base_uom,master.item(kode,nama))')
            ->eq('warehouse_id', $warehouseId)
            ->eq('status', 'RELEASED')
            ->order('order_date', 'asc')
            ->limit($limit)
            ->get();

        if (!empty($excludeIds)) {
            $orders = array_filter($orders, fn($o) => !in_array($o['id'], $excludeIds));
        }

        return array_values($orders);
    }

    // ─── Create Cluster ───────────────────────────────────────────────────────

    public function createCluster(array $soIds, string $warehouseId, string $createdBy): array
    {
        if (empty($soIds))        throw new \InvalidArgumentException('Pilih minimal 1 SO');
        if (count($soIds) > 20)   throw new \InvalidArgumentException('Maksimal 20 SO per cluster');

        // Validasi SO masih RELEASED
        $orders = $this->sb->outbound()->from('so_header')
            ->select('id,no_order,status,customer_id,warehouse_id')
            ->inFilter('id', $soIds)
            ->get();

        $invalid = [];
        foreach ($orders as $o) {
            if ($o['status']       !== 'RELEASED')    $invalid[] = $o['no_order'] . ' (status: ' . $o['status'] . ')';
            if ($o['warehouse_id'] !== $warehouseId)  $invalid[] = $o['no_order'] . ' (beda warehouse)';
        }
        if (!empty($invalid)) throw new \RuntimeException('SO tidak valid: ' . implode(', ', $invalid));
        if (count($orders) !== count($soIds)) throw new \RuntimeException('Beberapa SO tidak ditemukan atau sudah masuk cluster');

        // Buat cluster.header
        $cluster = $this->sb->cluster()->from('header')->insert([
            'warehouse_id' => $warehouseId,
            'status'       => 'OPEN',
            'total_order'  => count($soIds),
            'created_by'   => $createdBy,
        ]);
        $clusterId = $cluster[0]['id'];

        // Batch insert cluster.order
        $clusterOrders = array_map(fn($o) => [
            'cluster_id'  => $clusterId,
            'so_id'       => $o['id'],
            'customer_id' => $o['customer_id'],
        ], $orders);
        $this->sb->cluster()->from('order')->insertBatch($clusterOrders);

        // Generate tasks via RPC (schema: cluster)
        $result = $this->sb->cluster()->rpc('generate_tasks', ['p_cluster_id' => $clusterId]);

        if (isset($result['success']) && $result['success'] === false) {
            $this->sb->cluster()->from('header')->eq('id', $clusterId)->delete();
            throw new \RuntimeException('Gagal generate tasks: ' . ($result['error'] ?? 'Unknown'));
        }

        // Update SO ke status PICKING
        foreach ($soIds as $soId) {
            $this->sb->outbound()->from('so_header')->eq('id', $soId)->update(['status' => 'PICKING']);
        }

        $detail           = $this->getClusterDetail($clusterId);
        $detail['warnings'] = array_filter($result['errors'] ?? []);
        return $detail;
    }

    // ─── Assign Picker ────────────────────────────────────────────────────────

    public function assignPicker(string $clusterId, string $pickerId): array
    {
        $cluster = $this->sb->cluster()->from('header')->select('id,status')->eq('id', $clusterId)->first();
        if (!$cluster)                    throw new \RuntimeException('Cluster tidak ditemukan');
        if ($cluster['status'] !== 'OPEN') throw new \RuntimeException('Cluster harus OPEN untuk di-assign');

        $updated = $this->sb->cluster()->from('header')->eq('id', $clusterId)->update([
            'assigned_to' => $pickerId,
            'status'      => 'PICKING',
            'started_at'  => now()->toIso8601String(),
        ]);
        return $updated[0];
    }

    // ─── Complete Picking Task ────────────────────────────────────────────────

    public function completePickingTask(string $taskId, float $qtyPicked, string $pickerId): array
    {
        if ($qtyPicked < 0) throw new \InvalidArgumentException('qty_picked tidak boleh negatif');

        $result = $this->sb->cluster()->rpc('complete_task', [
            'p_task_id'    => $taskId,
            'p_qty_picked' => $qtyPicked,
            'p_picker_id'  => $pickerId,
        ]);

        if (isset($result['success']) && $result['success'] === false) {
            throw new \RuntimeException($result['error'] ?? 'Gagal menyelesaikan task');
        }

        $task = $this->sb->cluster()->from('picking_task')
            ->select('*,master.item(kode,nama),master.location(kode,nama)')
            ->eq('id', $taskId)->first();

        return array_merge($task ?? [], [
            'is_short'  => ($result['short_qty'] ?? 0) > 0,
            'short_qty' => $result['short_qty'] ?? 0,
        ]);
    }

    // ─── Scan Bin ─────────────────────────────────────────────────────────────

    public function scanBin(string $detailId, float $qtyScanned): array
    {
        if ($qtyScanned < 0) throw new \InvalidArgumentException('qty_scanned tidak boleh negatif');

        $detail = $this->sb->cluster()->from('picking_detail')
            ->select('id,qty_for_customer,status')->eq('id', $detailId)->first();

        if (!$detail)                        throw new \RuntimeException('Detail tidak ditemukan');
        if ($detail['status'] !== 'PENDING') throw new \RuntimeException('Detail sudah discan');

        $status  = $qtyScanned >= $detail['qty_for_customer'] ? 'SCANNED' : 'SHORT';
        $updated = $this->sb->cluster()->from('picking_detail')->eq('id', $detailId)->update([
            'qty_picked_customer' => $qtyScanned,
            'status'              => $status,
            'scanned_at'          => now()->toIso8601String(),
        ]);
        return $updated[0] ?? $detail;
    }

    // ─── Cancel ───────────────────────────────────────────────────────────────

    public function cancelCluster(string $clusterId, ?string $reason = null): array
    {
        $result = $this->sb->cluster()->rpc('cancel', [
            'p_cluster_id' => $clusterId,
            'p_reason'     => $reason,
        ]);
        if (isset($result['success']) && $result['success'] === false) {
            throw new \RuntimeException($result['error'] ?? 'Gagal cancel cluster');
        }
        return $result;
    }

    // ─── List & Detail ────────────────────────────────────────────────────────

    public function listClusters(string $warehouseId, ?string $status = null, int $page = 1, int $perPage = 20): array
    {
        $query = $this->sb->cluster()->from('header')
            ->select('id,cluster_no,status,total_order,total_item,total_qty,cancel_reason,created_at,started_at,completed_at,cancelled_at,master.users!assigned_to(id,nama_lengkap)')
            ->eq('warehouse_id', $warehouseId)
            ->order('created_at', 'desc');

        if ($status) $query->eq('status', $status);
        return $query->paginate($page, $perPage);
    }

    public function getClusterDetail(string $clusterId): array
    {
        $header = $this->sb->cluster()->from('header')
            ->select('*,master.users!assigned_to(nama_lengkap)')
            ->eq('id', $clusterId)->first();
        if (!$header) throw new \RuntimeException('Cluster tidak ditemukan');

        $orders = $this->sb->cluster()->from('order')
            ->select('*,outbound.so_header(no_order,order_date,status),master.customer(nama)')
            ->eq('cluster_id', $clusterId)->get();

        $tasks = $this->sb->cluster()->from('picking_task')
            ->select('id,item_id,lokasi_id,batch_no,expired_date,inbound_date,total_qty_pick,qty_picked,short_qty,metode,status,picked_at,master.item(kode,nama),master.location(kode,nama)')
            ->eq('cluster_id', $clusterId)->get();

        $taskIds = array_column($tasks, 'id');
        if (!empty($taskIds)) {
            $sources = $this->sb->cluster()->from('picking_task_source')
                ->select('*,master.location(kode)')->inFilter('task_id', $taskIds)->get();
            $details = $this->sb->cluster()->from('picking_detail')
                ->select('id,picking_task_id,qty_for_customer,qty_picked_customer,bin_label,bin_seq,status,scanned_at,master.customer(nama)')
                ->inFilter('picking_task_id', $taskIds)->order('bin_seq', 'asc')->get();

            $sourcesByTask = [];
            foreach ($sources as $s) $sourcesByTask[$s['task_id']][] = $s;
            $detailsByTask = [];
            foreach ($details as $d) $detailsByTask[$d['picking_task_id']][] = $d;

            foreach ($tasks as &$t) {
                $t['sources']   = $sourcesByTask[$t['id']] ?? [];
                $t['breakdown'] = $detailsByTask[$t['id']] ?? [];
            }
        }

        return ['header' => $header, 'orders' => $orders, 'tasks' => $tasks];
    }

    public function getProgress(string $clusterId): array
    {
        $tasks = $this->sb->cluster()->from('picking_task')
            ->select('status,total_qty_pick,qty_picked,short_qty')
            ->eq('cluster_id', $clusterId)->get();

        $total     = count($tasks);
        $picked    = count(array_filter($tasks, fn($t) => in_array($t['status'], ['PICKED','SHORT_PICK'])));
        $short     = count(array_filter($tasks, fn($t) => $t['status'] === 'SHORT_PICK'));
        $totalQty  = array_sum(array_column($tasks, 'total_qty_pick'));
        $pickedQty = array_sum(array_column($tasks, 'qty_picked'));
        $shortQty  = array_sum(array_column($tasks, 'short_qty'));

        return [
            'total_tasks'  => $total,
            'done_tasks'   => $picked,
            'short_tasks'  => $short,
            'pct_tasks'    => $total > 0 ? round($picked / $total * 100) : 0,
            'total_qty'    => $totalQty,
            'picked_qty'   => $pickedQty,
            'short_qty'    => $shortQty,
            'pct_qty'      => $totalQty > 0 ? round($pickedQty / $totalQty * 100) : 0,
        ];
    }
}
