<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReceivingRequest;
use App\Http\Requests\UpdateReceivingRequest;
use App\Models\Receiving;
use App\Models\Material;
use App\Models\AcidTesting;
use App\Models\BbsuInputDetail;
use App\Services\InventoryService;
use App\Services\WorkflowService;
use Illuminate\Support\Facades\DB;

class ReceivingController extends Controller
{
    protected $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    /**
     * GET /api/receivings
     * List all receivings with filters and pagination
     */
    public function index(Request $request)
    {
        $receivings = Receiving::with(['supplier', 'material', 'createdBy', 'updatedBy'])
            ->when($request->supplier_id, fn($q) => $q->where('supplier_id', $request->supplier_id))
            ->when($request->material_id, fn($q) => $q->where('material_id', $request->material_id))
            ->when($request->status !== null, fn($q) => $q->where('status', $request->status))
            ->when($request->date_from, fn($q) => $q->whereDate('receipt_date', '>=', $request->date_from))
            ->when($request->date_to, fn($q) => $q->whereDate('receipt_date', '<=', $request->date_to))
            ->when($request->lot_no, fn($q) => $q->where('lot_no', 'like', "%{$request->lot_no}%"))
            ->when($request->search, fn($q) => $q->where(function ($q) use ($request) {
                $q->where('lot_no', 'like', "%{$request->search}%")
                    ->orWhere('vehicle_number', 'like', "%{$request->search}%")
                    ->orWhere('driver_name', 'like', "%{$request->search}%");
            }))
            ->orderBy('created_at', 'desc')
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'ok',
            'data' => $receivings,
        ]);
    }

    /**
     * Compute next available numeric lot number for ULAB materials.
     */
    public function generateNextUlabLot(): string
    {
        $driver = DB::connection()->getDriverName();

        $query = Receiving::withTrashed()
            ->join('materials', 'receivings.material_id', '=', 'materials.id')
            ->whereRaw('UPPER(TRIM(materials.category)) = ?', ['ULAB']);

        if ($driver === 'mysql') {
            $highestLotRow = $query
                ->whereRaw("receivings.lot_no REGEXP '^[0-9]+$'")
                ->orderByRaw("CAST(receivings.lot_no AS UNSIGNED) DESC")
                ->select('receivings.lot_no')
                ->first();
        } elseif ($driver === 'sqlite') {
            $highestLotRow = $query
                ->whereRaw("receivings.lot_no GLOB '[0-9]*'")
                ->orderByRaw("CAST(receivings.lot_no AS INTEGER) DESC")
                ->select('receivings.lot_no')
                ->first();
        } else {
            $lots = $query->pluck('receivings.lot_no');
            $numericMax = $lots->filter(fn($l) => preg_match('/^\d+$/', trim($l)))
                ->map(fn($l) => (int) trim($l))
                ->max();
            $candidate = ($numericMax ?: 0) + 1;
            while (Receiving::withTrashed()->where('lot_no', (string) $candidate)->exists()) {
                $candidate++;
            }
            return (string) $candidate;
        }

        $highest = $highestLotRow && preg_match('/^\d+$/', trim($highestLotRow->lot_no))
            ? (int) trim($highestLotRow->lot_no)
            : 0;

        $candidate = $highest > 0 ? $highest + 1 : 1;

        while (Receiving::withTrashed()->where('lot_no', (string) $candidate)->exists()) {
            $candidate++;
        }

        return (string) $candidate;
    }

    /**
     * GET /api/receivings/next-lot
     * Preview the next auto-generated lot number for ULAB materials
     */
    public function getNextLot(Request $request)
    {
        $nextLot = $this->generateNextUlabLot();

        return response()->json([
            'status' => 'ok',
            'next_lot' => $nextLot,
        ]);
    }

    /**
     * POST /api/receivings
     * Create new receiving record
     */
    public function store(StoreReceivingRequest $request)
    {
        $data = $request->validated();
        $data['created_by'] = auth()->id();
        $data['status'] = 0; // 0 = Pending

        $material = Material::findOrFail($data['material_id']);
        $isUlab = strtoupper(trim($material->category ?? '')) === 'ULAB';

        $driver = DB::connection()->getDriverName();
        $lockAcquired = false;

        try {
            if ($isUlab && $driver === 'mysql') {
                DB::select("SELECT GET_LOCK('receiving_ulab_lot_lock', 15)");
                $lockAcquired = true;
            }

            $receiving = DB::transaction(function () use (&$data, $isUlab) {
                if ($isUlab) {
                    $data['lot_no'] = $this->generateNextUlabLot();
                }

                $rec = Receiving::create($data);

                WorkflowService::recordEvent(
                    'receiving',
                    $rec->id,
                    $rec->lot_no,
                    'created',
                    'Receiving record created as Draft',
                    auth()->id()
                );

                return $rec;
            });

            return response()->json([
                'status' => 'ok',
                'message' => 'Receiving record created successfully.',
                'data' => $receiving->load(['supplier', 'material']),
            ], 201);
        } finally {
            if ($lockAcquired && $driver === 'mysql') {
                DB::select("SELECT RELEASE_LOCK('receiving_ulab_lot_lock')");
            }
        }
    }

    /**
     * GET /api/receivings/{id}
     * Get single receiving by ID
     */
    public function show($id)
    {
        $receiving = Receiving::with(['supplier', 'material', 'createdBy', 'updatedBy'])
            ->findOrFail($id);

        return response()->json([
            'status' => 'ok',
            'data' => $receiving,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * GET /api/receivings/lot/{lotNo}
     * Get receiving by Lot Number (for ERP traceability)
     */
    public function getByLot($lotNo)
    {
        $receiving = Receiving::with(['supplier', 'material'])
            ->where('lot_no', $lotNo)
            ->first();

        if (!$receiving) {
            return response()->json([
                'status' => 'error',
                'message' => 'Lot number not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $receiving,
        ]);
    }

    /**
     * PUT /api/receivings/{id}
     * Update receiving record (only if still pending)
     */
    public function update(UpdateReceivingRequest $request, $id)
    {
        $receiving = Receiving::with('material')->findOrFail($id);

        // Lock record if it has moved to acid testing

        if ((int) $receiving->status >= 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot edit — this record is already submitted.',
            ], 422);
        }

        $data = $request->validated();
        $data['updated_by'] = auth()->id();

        // Keep saved lot number on edit; do not allow editing lot_no for ULAB materials
        $isUlab = $receiving->material && strtoupper(trim($receiving->material->category ?? '')) === 'ULAB';
        if ($isUlab) {
            unset($data['lot_no']);
        }

        $receiving->update($data);

        return response()->json([
            'status' => 'ok',
            'message' => 'Receiving record updated successfully.',
            'data' => $receiving->fresh(['supplier', 'material']),
        ]);
    }

    /**
     * PATCH /api/receivings/{id}/status
     * Update status only
     * Status: 0=Pending, 1=Approved, 2=In Progress, 3=Completed, 4=Cancelled
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|integer|in:0,1,2,3,4',
        ]);

        return DB::transaction(function () use ($request, $id) {
            $receiving = Receiving::where('id', $id)->lockForUpdate()->firstOrFail();
            $oldStatus = (int) $receiving->status;
            $newStatus = (int) $request->status;

            if ($newStatus === 1 && $oldStatus !== 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Only Draft records can be submitted.'
                ], 422);
            }
            if ($newStatus === 0 && $oldStatus >= 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Use the Cancel Document action to return a submitted record to Draft.'
                ], 422);
            }
            if ($newStatus === 4 && $oldStatus >= 2) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cannot cancel — lot is already in downstream processing.'
                ], 422);
            }

            $receiving->update(['status' => $newStatus, 'updated_by' => auth()->id()]);

            if ($newStatus === 1) {
                $this->inventoryService->stockIn(
                    $receiving->material_id,
                    (float) $receiving->received_qty,
                    'Receiving',
                    $receiving->id,
                    $receiving->lot_no,
                    auth()->id()
                );
                WorkflowService::recordEvent(
                    'receiving',
                    $receiving->id,
                    $receiving->lot_no,
                    'submitted',
                    'Receiving record submitted (Stock In posted)',
                    auth()->id()
                );
            }

            return response()->json([
                'status' => 'ok',
                'message' => 'Status updated successfully.',
                'data' => ['status' => $receiving->status],
            ]);
        });
    }

    /**
     * DELETE /api/receivings/{id}
     * Soft delete receiving record
     */
    public function destroy($id)
    {
        $receiving = Receiving::findOrFail($id);

        if ($receiving->status >= 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot delete — this lot is already in downstream processing.',
            ], 422);
        }

        $receiving->update(['is_active' => false, 'updated_by' => auth()->id()]);
        $receiving->delete();

        return response()->json([
            'status' => 'ok',
            'message' => 'Receiving record deleted successfully.',
        ]);
    }
    public function getApprovedLots()
    {
        $lots = Receiving::where('status', 1)
            ->where('is_active', 1)
            ->select('id', 'lot_no')
            ->get();

        if ($lots->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No lots found.'
            ], 404);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $lots
        ]);
    }

    public function getLots()
    {
        $lots = Receiving::where('is_active', 1)
            ->select('id', 'lot_no')
            ->get();

        if ($lots->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No lots found.'
            ], 404);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $lots
        ]);
    }

    /**
     * POST /api/receivings/{id}/cancel
     * Cancel a submitted receiving record, reversing stock entries and reverting status to Draft (0).
     */
    public function cancel(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|min:5',
        ], [
            'reason.required' => 'Cancellation reason is required.',
            'reason.min' => 'Cancellation reason must be at least 5 characters.',
        ]);

        $user = auth()->user();
        if (!WorkflowService::checkCancelPermission($user, 'receiving')) {
            return response()->json([
                'status' => 'error',
                'message' => 'You do not have permission to cancel Receiving documents.',
            ], 403);
        }

        $reason = trim($request->input('reason'));

        return DB::transaction(function () use ($id, $reason, $user) {
            $receiving = Receiving::where('id', $id)->lockForUpdate()->firstOrFail();

            // 1. Only Submitted docs can be cancelled
            if ((int) $receiving->status !== 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Only Submitted receiving documents can be cancelled.',
                ], 422);
            }

            // 2. Downstream guard: Check if used by Acid Testing
            $usedInAcidTesting = AcidTesting::where('lot_number', $receiving->lot_no)
                ->where('is_active', true)
                ->first();

            if ($usedInAcidTesting) {
                $acidStatus = (int) $usedInAcidTesting->status === 1 ? 'Submitted' : 'Draft';
                return response()->json([
                    'status' => 'error',
                    'message' => "Cannot cancel — Lot '{$receiving->lot_no}' is already linked to an Acid Test record (#{$usedInAcidTesting->id}, status: {$acidStatus}).",
                ], 422);
            }

            // 3. Downstream guard: Check if used by BBSU
            $usedInBbsu = BbsuInputDetail::where('lot_no', $receiving->lot_no)
                ->where('is_active', true)
                ->first();

            if ($usedInBbsu) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Cannot cancel — Lot '{$receiving->lot_no}' is already consumed in BBSU batch #{$usedInBbsu->bbsu_batch_id}.",
                ], 422);
            }

            // 4. Validate stock: Reversal will take back the received_qty.
            // Ensure material available_qty >= received_qty so balance never goes negative.
            $material = Material::where('id', $receiving->material_id)->lockForUpdate()->first();
            if ($material) {
                $currentBalance = (float) $material->available_qty;
                if ($currentBalance < (float) $receiving->received_qty) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Cannot cancel — Reversal of {$receiving->received_qty} {$receiving->unit} would cause negative stock balance for '{$material->secondary_name}' (Current balance: {$currentBalance}).",
                    ], 422);
                }
            }

            // 5. Reverse stock transactions via InventoryService
            $this->inventoryService->revertTransaction('Receiving', $receiving->id, $user->id);

            // 6. Return status to Draft (0)
            $receiving->update([
                'status' => 0,
                'updated_by' => $user->id,
            ]);

            // 7. Record cancellation event in workflow_logs
            WorkflowService::recordEvent(
                'receiving',
                $receiving->id,
                $receiving->lot_no,
                'cancelled',
                $reason,
                $user->id
            );

            return response()->json([
                'status' => 'ok',
                'message' => 'Receiving record cancelled successfully and returned to Draft.',
                'data' => $receiving->fresh(['supplier', 'material']),
            ]);
        });
    }

    /**
     * GET /api/receivings/{id}/workflow
     * Retrieve the workflow timeline history for this receiving record.
     */
    public function workflow($id)
    {
        $receiving = Receiving::findOrFail($id);
        $timeline = WorkflowService::getTimeline('receiving', $receiving->id);

        return response()->json([
            'status' => 'ok',
            'data' => $timeline,
        ]);
    }
}
