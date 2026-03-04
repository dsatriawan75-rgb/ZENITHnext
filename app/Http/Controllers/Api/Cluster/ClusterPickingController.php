<?php

namespace App\Http\Controllers\Api\Cluster;

use App\Http\Controllers\Controller;
use App\Services\ClusterPickingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * ClusterPickingController v2 — All fixes applied
 *
 * Fix #6: warehouse_id wajib di semua endpoint yang perlu
 * Fix #7: endpoint cancel cluster
 * Fix #8: response info short pick
 *
 * Routes:
 *   GET    /api/cluster                          → list cluster (paginate)
 *   GET    /api/cluster/released-orders          → SO siap di-cluster
 *   POST   /api/cluster                          → buat cluster baru
 *   GET    /api/cluster/{id}                     → detail cluster
 *   GET    /api/cluster/{id}/progress            → progress picking
 *   POST   /api/cluster/{id}/assign              → assign picker
 *   POST   /api/cluster/{id}/cancel              → cancel cluster (FIX #7)
 *   POST   /api/cluster/task/{taskId}/pick       → complete picking task
 *   POST   /api/cluster/detail/{detailId}/scan   → scan bin customer
 */
class ClusterPickingController extends Controller
{
    public function __construct(protected ClusterPickingService $clusterService) {}

    // ─── LIST ─────────────────────────────────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        // FIX #6: warehouse_id wajib
        $request->validate([
            'warehouse_id' => 'required|uuid',
            'status'       => 'nullable|in:OPEN,PICKING,DONE,CANCELLED',
            'page'         => 'nullable|integer|min:1',
            'per_page'     => 'nullable|integer|min:1|max:100',
        ]);

        try {
            $result = $this->clusterService->listClusters(
                $request->warehouse_id,
                $request->status,
                (int) $request->get('page', 1),
                (int) $request->get('per_page', 20),
            );
            return response()->json(['success' => true, ...$result]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── RELEASED ORDERS ─────────────────────────────────────────────────────

    public function releasedOrders(Request $request): JsonResponse
    {
        // FIX #6: warehouse_id wajib
        $request->validate([
            'warehouse_id' => 'required|uuid',
            'limit'        => 'nullable|integer|min:1|max:50',
        ]);

        try {
            $orders = $this->clusterService->getReleasedOrders(
                $request->warehouse_id,
                (int) $request->get('limit', 20),
            );
            return response()->json([
                'success' => true,
                'data'    => $orders,
                'total'   => count($orders),
            ]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── CREATE ───────────────────────────────────────────────────────────────

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'order_ids'    => 'required|array|min:1|max:20',
            'order_ids.*'  => 'uuid',
            'warehouse_id' => 'required|uuid',
            'created_by'   => 'required|uuid',
        ]);

        try {
            $cluster = $this->clusterService->createCluster(
                $request->order_ids,
                $request->warehouse_id,
                $request->created_by,
            );

            $responseData = ['success' => true, 'data' => $cluster];

            // FIX #8: Warn jika ada stok kurang
            if (!empty($cluster['warnings'])) {
                $responseData['warnings'] = $cluster['warnings'];
                $responseData['message']  = 'Cluster dibuat dengan peringatan — cek warnings';
            }

            return response()->json($responseData, 201);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── DETAIL ───────────────────────────────────────────────────────────────

    public function show(string $id): JsonResponse
    {
        try {
            $detail = $this->clusterService->getClusterDetail($id);
            return response()->json(['success' => true, 'data' => $detail]);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 404);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── PROGRESS ─────────────────────────────────────────────────────────────

    public function progress(string $id): JsonResponse
    {
        try {
            $progress = $this->clusterService->getProgress($id);
            return response()->json(['success' => true, 'data' => $progress]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── ASSIGN PICKER ────────────────────────────────────────────────────────

    public function assign(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'picker_id' => 'required|uuid',
        ]);

        try {
            $result = $this->clusterService->assignPicker($id, $request->picker_id);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── CANCEL (FIX #7) ──────────────────────────────────────────────────────

    public function cancel(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $result = $this->clusterService->cancelCluster($id, $request->reason);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── COMPLETE PICK ────────────────────────────────────────────────────────

    public function completePick(Request $request, string $taskId): JsonResponse
    {
        $request->validate([
            'qty_picked' => 'required|numeric|min:0',
            'picker_id'  => 'required|uuid',
        ]);

        try {
            $result = $this->clusterService->completePickingTask(
                $taskId,
                (float) $request->qty_picked,
                $request->picker_id,
            );

            $response = ['success' => true, 'data' => $result];

            // FIX #8: info short pick
            if ($result['is_short'] ?? false) {
                $response['warning'] = 'Short pick — kurang ' . $result['short_qty'] . ' unit dari target';
            }

            return response()->json($response);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── SCAN BIN ─────────────────────────────────────────────────────────────

    public function scanBin(Request $request, string $detailId): JsonResponse
    {
        $request->validate([
            'qty_scanned' => 'required|numeric|min:0',
        ]);

        try {
            $result = $this->clusterService->scanBin($detailId, (float) $request->qty_scanned);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    // ─── HELPER ───────────────────────────────────────────────────────────────

    protected function error(string $msg, int $code = 500): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $msg], $code);
    }
}
