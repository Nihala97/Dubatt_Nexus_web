<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBbsuBatchRequest;
use App\Http\Requests\UpdateBbsuBatchRequest;
use App\Http\Resources\BbsuBatchResource;
use App\Models\BbsuBatch;
use App\Models\BbsuInputDetail;
use App\Models\BbsuOutputMaterial;
use App\Models\BbsuPowerConsumption;
use App\Models\AcidTestPercentageDetail;
use App\Models\AcidTesting;
use App\Models\Material;
use App\Models\StockLedger;
use App\Models\SmeltingRawMaterial;
use App\Models\Company;
use App\Services\InventoryService;
use App\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


class BbsuBatchController extends Controller
{
    protected $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  HELPERS
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Calculate total input qty for a batch from its inputDetails.
     */
    private function totalInputQty(BbsuBatch $batch): float
    {
        return (float) $batch->inputDetails->sum('quantity');
    }

    /**
     * Upsert the 9 output material rows for a batch.
     *
     * $outputRows is an array keyed by material_code:
     *   [ '1007' => ['qty' => 120.5], '1008' => ['qty' => 80.0], ... ]
     *
     * Yield % = qty / totalInputQty * 100 (auto-calculated here).
     */
    private function syncOutputMaterials(BbsuBatch $batch, array $outputRows, int $userId): void
    {
        $totalInput = $this->totalInputQty($batch);

        // MATERIAL_KEYS = [ '1007' => 'metallic', '1008' => 'paste', ... ]
        // These codes match material_code in the materials table exactly.
        foreach (array_keys(BbsuOutputMaterial::MATERIAL_KEYS) as $code) {
            $qty = (float) ($outputRows[$code]['qty'] ?? 0);
            $yieldPct = $totalInput > 0 ? round(($qty / $totalInput) * 100, 4) : 0;

            BbsuOutputMaterial::updateOrCreate(
                [
                    'bbsu_batch_id' => $batch->id,
                    'material_code' => $code,
                ],
                [
                    'qty' => $qty,
                    'yield_pct' => $yieldPct,
                    'status' => 0,
                    'is_active' => true,
                    'updated_by' => $userId,
                    'created_by' => $userId,
                ]
            );
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  INDEX
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * GET /api/bbsu-batches
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $batches = BbsuBatch::query()
            // ->where('is_active', true)   // keep if your current code has it

            // filled() is true for "0", so the Draft filter works
            ->when($request->filled('status'), fn($q) => $q->where('status', (int) $request->status))
            ->when($request->filled('category'), fn($q) => $q->where('category', $request->category))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('doc_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('doc_date', '<=', $request->date_to))

            // Search ONLY columns that exist on this table, grouped in a closure so the
            // OR conditions don't override the filters above.
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('batch_no', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
                });
            })

            ->orderByDesc('doc_date')
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 20));

        return response()->json([
            'status' => 'ok',
            'data' => $batches,
        ]);
    }
    // ══════════════════════════════════════════════════════════════════════════
    //  STORE
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * POST /api/bbsu-batches
     *
     * Payload output_material format (from blade):
     *   output_material: {
     *     "1007": { "qty": 120.5 },
     *     "1008": { "qty": 80.0 },
     *     ...
     *   }
     */
    public function store(StoreBbsuBatchRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $userId = auth()->id();

            // 1. Create header
            $batch = BbsuBatch::create([
                'batch_no' => $request->batch_no,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'doc_date' => $request->doc_date,
                'category' => $request->category,
                'period' => $request->period,
                'status' => 0,
                'is_active' => true,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            // 2. Create input detail rows
            foreach ($request->input_details as $detail) {
                BbsuInputDetail::create([
                    'bbsu_batch_id' => $batch->id,
                    'lot_no' => $detail['lot_no'],
                    'quantity' => $detail['quantity'],
                    'acid_percentage' => $detail['acid_percentage'],
                    'material_breakdown' => $detail['material_breakdown'] ?? null,
                    'status' => 0,
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            // Reload inputDetails so totalInputQty is accurate
            $batch->load('inputDetails');

            // 3. Create 9 output material rows
            $this->syncOutputMaterials($batch, $request->output_material ?? [], $userId);

            // 4. Create power consumption
            $pc = $request->power_consumption;
            BbsuPowerConsumption::create([
                'bbsu_batch_id' => $batch->id,
                'initial_power' => $pc['initial_power'],
                'final_power' => $pc['final_power'],
                'total_power_consumption' => $pc['total_power_consumption'],
                'status' => 0,
                'is_active' => true,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            WorkflowService::recordEvent(
                'bbsu',
                $batch->id,
                $batch->batch_no,
                'created',
                'BBSU batch created as Draft',
                $userId
            );

            DB::commit();

            $batch->load(['inputDetails', 'outputMaterials', 'powerConsumption']);

            return response()->json([
                'message' => 'BBSU batch created successfully.',
                'data' => $batch,
            ], 201);

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('BBSU batch store failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json([
                'message' => 'Failed to create BBSU batch.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SHOW
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * GET /api/bbsu-batches/{id}
     */
    public function show($id)
    {
        $batch = BbsuBatch::with([
            'inputDetails',
            'outputMaterials',
            'powerConsumption',
            'createdBy:id,name',
            'updatedBy:id,name',
        ])->findOrFail($id);

        return response()->json([
            'status' => 'ok',
            'data' => $batch,
        ]);
    }

    public function acidSummaryAllLots(): JsonResponse
    {
        // Get all unique lot numbers from AcidTesting
        $allLots = AcidTesting::pluck('lot_number');

        if ($allLots->isEmpty()) {
            return response()->json([
                'message' => 'No acid tests found.',
                'data' => [],
            ], 404);
        }

        // Get ALL used quantities grouped by lot_no in one query
        $usedQtyByLot = DB::table('bbsu_input_details')
            ->join('bbsu_batches', 'bbsu_batches.id', '=', 'bbsu_input_details.bbsu_batch_id')
            ->where('bbsu_batches.is_active', true)
            ->where('bbsu_input_details.is_active', true)
            ->whereIn('bbsu_input_details.lot_no', $allLots)
            ->groupBy('bbsu_input_details.lot_no')
            ->select('bbsu_input_details.lot_no', DB::raw('SUM(bbsu_input_details.quantity) as total_used'))
            ->pluck('total_used', 'lot_no');

        // Get ALL material breakdowns grouped by lot_no in one query
        $allBreakdowns = DB::table('bbsu_input_details')
            ->join('bbsu_batches', 'bbsu_batches.id', '=', 'bbsu_input_details.bbsu_batch_id')
            ->where('bbsu_batches.is_active', true)
            ->where('bbsu_input_details.is_active', true)
            ->whereIn('bbsu_input_details.lot_no', $allLots)
            ->select('bbsu_input_details.lot_no', 'bbsu_input_details.material_breakdown')
            ->get()
            ->groupBy('lot_no');

        // Get ALL acid test percentage details in one query
        $acidTestIds = AcidTesting::whereIn('lot_number', $allLots)->pluck('id', 'lot_number');
        $allDetails = AcidTestPercentageDetail::whereIn('acid_test_id', $acidTestIds->values())
            ->where('is_active', true)
            ->get()
            ->groupBy('acid_test_id');

        // Get ALL receivings in one query
        $allReceivings = \App\Models\Receiving::whereIn('lot_no', $allLots)
            ->pluck('unit', 'lot_no'); // you can extend this if you need lot_no display too

        $allAcidTests = AcidTesting::whereIn('lot_number', $allLots)->get()->keyBy('lot_number');

        $finalResult = [];

        foreach ($allLots as $lotNo) {
            $acidTest = $allAcidTests[$lotNo] ?? null;
            if (!$acidTest)
                continue;

            $data = $allDetails[$acidTest->id] ?? collect();
            if ($data->isEmpty())
                continue;

            $unit = $allReceivings[$lotNo] ?? 'KG';
            $usedQty = (float) ($usedQtyByLot[$lotNo] ?? 0);
            $totalNet = (float) $data->sum('net_weight');
            $totalAvailable = max(0, $totalNet - $usedQty);
            $netAvgPct = (float) ($acidTest->net_avg_acid_pct ?? 0);

            // Parse material breakdowns for this lot
            $usedByUlab = [];
            $lotBreakdowns = $allBreakdowns[$lotNo] ?? collect();
            foreach ($lotBreakdowns as $row) {
                $decoded = json_decode($row->material_breakdown, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $u => $q) {
                        $usedByUlab[$u] = ($usedByUlab[$u] ?? 0) + $q;
                    }
                }
            }

            $result = collect();

            // ── 1. Group ALL Acid Pallets together as ONE row ──
            $acidRows = $data->filter(fn($r) => ((string) $r->ulab_type !== '1000025') && ((string) $r->ulab_type === '5' || (float) $r->avg_acid_pct > 0 || in_array((string) $r->ulab_type, ['1000001', '1000002', '1000003', '1000022', '1000052'])));
            if ($acidRows->isNotEmpty()) {
                $condition = $this->resolveConditionByPct($netAvgPct);
                $stockCode = $condition?->stock_code ?? '5';
                $description = $condition?->description ?? 'ULAB - ACID PRESENT';

                $rowNet = (float) $acidRows->sum('net_weight');
                $thisMaterialUsed = (float) ($usedByUlab[$stockCode] ?? 0);
                $rowAvail = max(0, $rowNet - $thisMaterialUsed);

                $result->push([
                    'ulab_type' => $stockCode,
                    'material_description' => $description,
                    'lot_no' => $lotNo,
                    'unit' => $unit,
                    'avg_acid_pct' => round($netAvgPct, 3),
                    'net_weight' => round($rowNet, 3),
                    'available_qty' => round($rowAvail, 3),
                    'used_qty' => round($thisMaterialUsed, 3),
                ]);
            }

            // ── 2. Group Non-Acid (Dry) Pallets by their respective ulab_type ──
            $dryGroups = $data->filter(fn($r) => !(((string) $r->ulab_type !== '1000025') && ((string) $r->ulab_type === '5' || (float) $r->avg_acid_pct > 0 || in_array((string) $r->ulab_type, ['1000001', '1000002', '1000003', '1000022', '1000052']))))->groupBy('ulab_type');
            foreach ($dryGroups as $ulabType => $rows) {
                $rowNet = (float) $rows->sum('net_weight');
                $thisMaterialUsed = (float) ($usedByUlab[$ulabType] ?? 0);
                $rowAvail = max(0, $rowNet - $thisMaterialUsed);
                $description = $rows->first()?->remarks ?? $ulabType;

                $result->push([
                    'ulab_type' => $ulabType,
                    'material_description' => $description,
                    'lot_no' => $lotNo,
                    'unit' => $unit,
                    'avg_acid_pct' => 0.0,
                    'net_weight' => round($rowNet, 3),
                    'available_qty' => round($rowAvail, 3),
                    'used_qty' => round($thisMaterialUsed, 3),
                ]);
            }

            $finalResult[] = [
                'lot_no' => $lotNo,
                'total_net' => round($totalNet, 3),
                'used_qty' => round($usedQty, 3),
                'available_qty' => round($totalAvailable, 3),
                'data' => $result,
            ];
        }

        return response()->json([
            'message' => 'Acid summary for all lots retrieved successfully.',
            'data' => $finalResult,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  UPDATE
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * PUT /api/bbsu-batches/{bbsu_batch}
     */
    public function update(UpdateBbsuBatchRequest $request, BbsuBatch $bbsu_batch): JsonResponse
    {
        try {
            DB::beginTransaction();

            $userId = auth()->id();

            // 1. Update header
            $bbsu_batch->update([
                'batch_no' => $request->batch_no,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'doc_date' => $request->doc_date,
                'category' => $request->category,
                'period' => $request->period,
                'updated_by' => $userId,
            ]);

            BbsuInputDetail::where('bbsu_batch_id', $bbsu_batch->id)->delete();

            foreach ($request->input_details as $detail) {
                BbsuInputDetail::create([
                    'bbsu_batch_id' => $bbsu_batch->id,
                    'lot_no' => $detail['lot_no'],
                    'quantity' => $detail['quantity'],
                    'acid_percentage' => $detail['acid_percentage'],
                    'material_breakdown' => $detail['material_breakdown'] ?? null,
                    'status' => 0,
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            // Reload so totalInputQty reflects latest input rows
            $bbsu_batch->load('inputDetails');

            // 3. Sync 9 output material rows (upsert, yield auto-calculated)
            $this->syncOutputMaterials($bbsu_batch, $request->output_material ?? [], $userId);

            // 4. Update power consumption
            $pc = $request->power_consumption;
            $bbsu_batch->powerConsumption()->updateOrCreate(
                ['bbsu_batch_id' => $bbsu_batch->id],
                array_merge($pc, ['updated_by' => $userId])
            );

            DB::commit();

            $bbsu_batch->load(['inputDetails', 'outputMaterials', 'powerConsumption']);

            return response()->json([
                'message' => 'BBSU batch updated successfully.',
                'data' => $bbsu_batch,
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('BBSU batch update failed', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Failed to update BBSU batch.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  DESTROY
    // ══════════════════════════════════════════════════════════════════════════

    public function destroy(BbsuBatch $bbsu_batch): JsonResponse
    {
        $userId = auth()->id();
        $bbsu_batch->update(['is_active' => false, 'updated_by' => $userId]);

        return response()->json(['message' => 'BBSU batch deleted successfully.']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  STATUS / SUBMIT
    // ══════════════════════════════════════════════════════════════════════════

    public function submit($id): JsonResponse
    {
        $batch = BbsuBatch::with(['inputDetails', 'outputMaterials'])->findOrFail($id);

        if ($batch->status === 1) {
            return response()->json(['status' => 'error', 'message' => 'Already submitted.'], 422);
        }

        $batch->update(['status' => 1, 'updated_by' => auth()->id()]);
        $this->processBbsuInventory($batch);

        WorkflowService::recordEvent(
            'bbsu',
            $batch->id,
            $batch->batch_no,
            'submitted',
            'BBSU batch submitted (Input materials deducted, outputs added to stock)',
            auth()->id()
        );

        return response()->json(['status' => 'ok', 'message' => 'Batch submitted and locked.']);
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|integer|in:0,1,2,3,4']);

        $header = BbsuBatch::with(['inputDetails', 'outputMaterials'])->findOrFail($id);
        $oldStatus = $header->status;
        $header->update(['status' => $request->status, 'updated_by' => auth()->id()]);

        if ($request->status == 1 && $oldStatus != 1) {
            $this->processBbsuInventory($header);

            WorkflowService::recordEvent(
                'bbsu',
                $header->id,
                $header->batch_no,
                'submitted',
                'BBSU batch submitted (Input materials deducted, outputs added to stock)',
                auth()->id()
            );
        } elseif ($request->status != 1 && $oldStatus == 1) {
            $this->inventoryService->revertTransaction('BBSU', $header->id, auth()->id());
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'Status updated.',
            'data' => ['status' => $header->status],
        ]);
    }

    /**
     * POST /api/bbsu-batches/{id}/cancel
     * Cancel a submitted BBSU batch, reversing stock entries and reverting status to Draft (0).
     */
    public function cancel(Request $request, $id): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|min:5',
        ], [
            'reason.required' => 'Cancellation reason is required.',
            'reason.min' => 'Cancellation reason must be at least 5 characters.',
        ]);

        $user = auth()->user();
        if (!WorkflowService::checkCancelPermission($user, 'bbsu')) {
            return response()->json([
                'status' => 'error',
                'message' => 'You do not have permission to cancel BBSU batches.',
            ], 403);
        }

        $reason = trim($request->input('reason'));

        return DB::transaction(function () use ($id, $reason, $user) {
            $batch = BbsuBatch::with(['inputDetails', 'outputMaterials'])->where('id', $id)->lockForUpdate()->firstOrFail();

            // 1. Only Submitted docs can be cancelled
            if ((int) $batch->status !== 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Only Submitted BBSU batches can be cancelled.',
                ], 422);
            }

            // 2. Downstream guard: Check if consumed in Smelting batch
            $usedInSmelting = SmeltingRawMaterial::where(function ($q) use ($batch) {
                $q->where('bbsu_batch_id', $batch->id)
                    ->orWhere('bbsu_batch_no', $batch->batch_no);
            })->first();

            if ($usedInSmelting) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Cannot cancel — BBSU batch '{$batch->batch_no}' has already been consumed in Smelting batch #{$usedInSmelting->smelting_batch_id}.",
                ], 422);
            }

            // 3. Stock balance guard: Reversal will reverse stockIn of output materials.
            // Check that deducting output quantities will not drive available_qty negative.
            foreach ($batch->outputMaterials as $row) {
                $qty = (float) $row->qty;
                if ($qty <= 0)
                    continue;

                $material = Material::where('material_code', $row->material_code)->lockForUpdate()->first();
                if ($material) {
                    $currentBalance = (float) $material->available_qty;
                    if ($currentBalance < $qty) {
                        return response()->json([
                            'status' => 'error',
                            'message' => "Cannot cancel — Reversal of {$qty} KG would cause negative stock balance for output material '{$material->secondary_name}' (Current balance: {$currentBalance}).",
                        ], 422);
                    }
                }
            }

            // 4. Reverse stock ledger transactions via InventoryService
            $this->inventoryService->revertTransaction('BBSU', $batch->id, $user->id);

            // 5. Update status back to Draft (0)
            $batch->update([
                'status' => 0,
                'updated_by' => $user->id,
            ]);

            // 6. Record cancellation event in workflow_logs
            WorkflowService::recordEvent(
                'bbsu',
                $batch->id,
                $batch->batch_no,
                'cancelled',
                $reason,
                $user->id
            );

            return response()->json([
                'status' => 'ok',
                'message' => 'BBSU batch cancelled successfully and returned to Draft.',
                'data' => $batch->fresh(['inputDetails', 'outputMaterials']),
            ]);
        });
    }

    /**
     * GET /api/bbsu-batches/{id}/workflow
     * Retrieve the workflow timeline history for this BBSU batch.
     */
    public function workflow($id): JsonResponse
    {
        $batch = BbsuBatch::findOrFail($id);
        $timeline = WorkflowService::getTimeline('bbsu', $batch->id);

        return response()->json([
            'status' => 'ok',
            'data' => $timeline,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  INVENTORY PROCESSING  (updated to use new output structure)
    // ══════════════════════════════════════════════════════════════════════════

    private function processBbsuInventory($batch)
    {
        // 1. OUT stock for each input lot
        foreach ($batch->inputDetails as $detail) {
            $breakdown = is_array($detail->material_breakdown)
                ? $detail->material_breakdown
                : json_decode($detail->material_breakdown, true);

            if (!empty($breakdown)) {
                // breakdown = [ "stock_code" => qty, ... ]  e.g. { "1000002": 111 }
                foreach ($breakdown as $stockCode => $qty) {
                    $qty = (float) $qty;
                    if ($qty <= 0)
                        continue;

                    // Look up material by stock_code
                    $material = Material::where('stock_code', $stockCode)->first();

                    if (!$material) {
                        Log::warning('BBSU inventory: material not found for stock_code ' . $stockCode);
                        continue;
                    }

                    $this->inventoryService->stockOut(
                        $material->id,
                        $qty,
                        'BBSU',
                        $batch->id,
                        $batch->batch_no,
                        auth()->id()
                    );
                }
            } else {
                // Fallback: no breakdown stored — use the receiving's material_id
                $receiving = \App\Models\Receiving::where('lot_no', $detail->lot_no)->first();
                if ($receiving && $receiving->material_id) {
                    $this->inventoryService->stockOut(
                        $receiving->material_id,
                        (float) $detail->quantity,
                        'BBSU',
                        $batch->id,
                        $batch->batch_no,
                        auth()->id()
                    );
                }
            }
        }

        // 2. IN stock for each output material row.
        // material_code on the bbsu_output_materials row IS the material_code
        // in the materials table — look it up directly, no firstOrCreate needed.
        foreach ($batch->outputMaterials as $row) {
            $qty = (float) $row->qty;
            if ($qty <= 0)
                continue;

            $material = Material::where('material_code', $row->material_code)->first();

            if (!$material) {
                Log::warning('BBSU inventory: material not found for code ' . $row->material_code);
                continue;
            }

            $this->inventoryService->stockIn(
                $material->id,
                $qty,
                'BBSU',
                $batch->id,
                $batch->batch_no,
                auth()->id()
            );
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  ACID SUMMARY ROUTES
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * GET /api/bbsu-batches/acid-summary/{lotNo}
     *
     * Returns per-material-type breakdown for the QTY popup modal.
     * Each row's avg_acid_pct is the CORRECT acid% for that specific material
     * within the lot (calculated as drained/initial × 100 for the group).
     */
    /**
     * GET /api/bbsu-batches/acid-summary/{lotNo}
     * Computes the available quantity for each material type in a lot.
     */
    public function acidSummaryByLot($lotNo): JsonResponse
    {
        $acidTest = AcidTesting::where('lot_number', $lotNo)->first();

        if (!$acidTest) {
            return response()->json([
                'message' => 'No acid test found for this lot number.',
                'data' => [],
            ], 404);
        }

        // Qty already used in ALL active BBSU batches for this lot (draft + submitted)
        $usedQty = DB::table('bbsu_input_details')
            ->join('bbsu_batches', 'bbsu_batches.id', '=', 'bbsu_input_details.bbsu_batch_id')
            ->where('bbsu_batches.is_active', true)
            ->where('bbsu_input_details.is_active', true)
            ->where('bbsu_input_details.lot_no', $lotNo)
            ->sum('bbsu_input_details.quantity');

        $data = AcidTestPercentageDetail::where('acid_test_id', $acidTest->id)
            ->where('is_active', true)
            ->get();

        if ($data->isEmpty()) {
            return response()->json([
                'message' => 'No details found for this lot number.',
                'data' => [],
            ]);
        }

        $receiving = \App\Models\Receiving::where('lot_no', $acidTest->lot_number)->first();
        $lotNoDisplay = $receiving->lot_no ?? $lotNo;
        $unit = $receiving->unit ?? 'KG';

        $totalNet = (float) $data->sum('net_weight');
        $totalAvailable = max(0, $totalNet - (float) $usedQty);

        // ── Parse exactly which material was consumed from previous JSON breakdowns ──
        $usedByUlab = [];
        $rawBreakdowns = DB::table('bbsu_input_details')
            ->join('bbsu_batches', 'bbsu_batches.id', '=', 'bbsu_input_details.bbsu_batch_id')
            ->where('bbsu_batches.is_active', true)
            ->where('bbsu_input_details.is_active', true)
            ->where('bbsu_input_details.lot_no', $lotNo)
            ->pluck('bbsu_input_details.material_breakdown');

        foreach ($rawBreakdowns as $json) {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                foreach ($decoded as $u => $q) {
                    $usedByUlab[$u] = isset($usedByUlab[$u]) ? $usedByUlab[$u] + $q : $q;
                }
            }
        }

        $result = collect();
        $netAvgPct = (float) ($acidTest->net_avg_acid_pct ?? 0);

        // ── 1. Group ALL Acid Pallets together as ONE row ──
        $acidRows = $data->filter(fn($r) => ((string) $r->ulab_type !== '1000025') && ((string) $r->ulab_type === '5' || (float) $r->avg_acid_pct > 0 || in_array((string) $r->ulab_type, ['1000001', '1000002', '1000003', '1000022', '1000052'])));
        if ($acidRows->isNotEmpty()) {
            // Resolve the common category for the whole batch
            $condition = $this->resolveConditionByPct($netAvgPct);
            $stockCode = $condition?->stock_code ?? '5';
            $description = $condition?->description ?? 'ULAB - ACID PRESENT';

            $rowNet = (float) $acidRows->sum('net_weight');
            $thisMaterialUsed = (float) ($usedByUlab[$stockCode] ?? 0);
            $rowAvail = max(0, $rowNet - $thisMaterialUsed);

            $result->push([
                'ulab_type' => $stockCode,
                'material_description' => $description,
                'lot_no' => $lotNoDisplay,
                'unit' => $unit,
                'avg_acid_pct' => round($netAvgPct, 3),
                'net_weight' => round($rowNet, 3),
                'available_qty' => round($rowAvail, 3),
                'used_qty' => round($thisMaterialUsed, 3),
            ]);
        }

        // ── 2. Group Non-Acid (Dry) Pallets by their respective ulab_type ──
        $dryGroups = $data->filter(fn($r) => !(((string) $r->ulab_type !== '1000025') && ((string) $r->ulab_type === '5' || (float) $r->avg_acid_pct > 0 || in_array((string) $r->ulab_type, ['1000001', '1000002', '1000003', '1000022', '1000052']))))->groupBy('ulab_type');
        foreach ($dryGroups as $ulabType => $rows) {
            $rowNet = (float) $rows->sum('net_weight');
            $thisMaterialUsed = (float) ($usedByUlab[$ulabType] ?? 0);
            $rowAvail = max(0, $rowNet - $thisMaterialUsed);

            $description = $rows->first()?->remarks ?? $ulabType;

            $result->push([
                'ulab_type' => $ulabType,
                'material_description' => $description,
                'lot_no' => $lotNoDisplay,
                'unit' => $unit,
                'avg_acid_pct' => 0.0,
                'net_weight' => round($rowNet, 3),
                'available_qty' => round($rowAvail, 3),
                'used_qty' => round($thisMaterialUsed, 3),
            ]);
        }

        return response()->json([
            'message' => 'Acid summary for lot ' . $lotNo . ' retrieved successfully.',
            'total_net' => round($totalNet, 3),
            'used_qty' => round((float) $usedQty, 3),
            'available_qty' => round($totalAvailable, 3),
            'data' => $result,
        ]);
    }

    /**
     * Helper to resolve matching AcidStockCondition for a PCT value.
     */
    private function resolveConditionByPct(float $acidPct): ?\App\Models\AcidStockCondition
    {
        $conditions = \App\Models\AcidStockCondition::where('is_active', true)
            ->where(function ($q) {
                $q->where('min_pct', '>', 0)
                    ->orWhere('max_pct', '>', 0);
            })
            ->orderByRaw('CAST(min_pct AS DECIMAL(10,4)) ASC')
            ->get();

        foreach ($conditions as $condition) {
            $min = (float) $condition->min_pct;
            $max = (float) $condition->max_pct;
            if ($acidPct < $min)
                continue;
            if ($max > 0 && $acidPct > $max)
                continue;
            return $condition;
        }
        return null;
    }

    /**
     * GET /api/bbsu-batches/acid-test-lot-numbers
     *
     * Returns submitted lots with their remaining available qty and
     * the WEIGHTED AVERAGE acid% across all material types in the lot.
     * Formula: Sum(qty × acid%) / Sum(qty)
     */
    public function acidTestLotNumbers(Request $request): JsonResponse
    {
        $includeLots = array_filter(explode(',', $request->get('include', '')));

        // 1. Fetch submitted AcidTesting records
        $acidTests = AcidTesting::where('status', 1)
            ->select('id', 'lot_number', 'net_avg_acid_pct')
            ->orderBy('lot_number')
            ->get();

        if ($acidTests->isEmpty()) {
            return response()->json(['status' => 'ok', 'data' => []]);
        }

        $lotNumbers = $acidTests->pluck('lot_number')->all();
        $acidTestIds = $acidTests->pluck('id')->all();

        // 2. Batch calculate used quantity in active BBSU batches in ONE query
        $usedQtyByLot = DB::table('bbsu_input_details')
            ->join('bbsu_batches', 'bbsu_batches.id', '=', 'bbsu_input_details.bbsu_batch_id')
            ->where('bbsu_batches.is_active', true)
            ->where('bbsu_input_details.is_active', true)
            ->whereIn('bbsu_input_details.lot_no', $lotNumbers)
            ->groupBy('bbsu_input_details.lot_no')
            ->select('bbsu_input_details.lot_no', DB::raw('SUM(bbsu_input_details.quantity) as used_qty'))
            ->pluck('used_qty', 'lot_no');

        // 3. Batch calculate net weight from acid_test_percentage_details in ONE query
        $netWeightByTestId = AcidTestPercentageDetail::whereIn('acid_test_id', $acidTestIds)
            ->where('is_active', true)
            ->groupBy('acid_test_id')
            ->select('acid_test_id', DB::raw('SUM(net_weight) as total_net'))
            ->pluck('total_net', 'acid_test_id');

        // 4. Map results in memory
        $lots = $acidTests->map(function ($at) use ($includeLots, $usedQtyByLot, $netWeightByTestId) {
            $usedQty = (float) ($usedQtyByLot[$at->lot_number] ?? 0);
            $netWeight = (float) ($netWeightByTestId[$at->id] ?? 0);
            $avgAcid = (float) $at->net_avg_acid_pct;
            $availableQty = max(0, $netWeight - $usedQty);

            return [
                'lot_number' => $at->lot_number,
                'lot_no' => $at->lot_number,
                'net_weight' => round($netWeight, 3),
                'used_qty' => round($usedQty, 3),
                'available_qty' => round($availableQty, 3),
                'acid_pct' => $avgAcid,
            ];
        })
            ->filter(fn($l) => $l['available_qty'] > 0 || in_array($l['lot_number'], $includeLots))
            ->values();

        return response()->json(['status' => 'ok', 'data' => $lots]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  OUTPUT MATERIAL INFO  (for blade dropdown / table labels)
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * GET /api/bbsu-batches/output-material-info?codes=1007,1008,...
     *
     * Returns material_name, secondary_name, stock_code, category from the
     * materials table for the 9 fixed BBSU output material codes.
     * The blade uses this to populate the output table labels at runtime
     * instead of having names hardcoded in JS.
     */
    public function outputMaterialInfo(Request $request): JsonResponse
    {
        $codes = array_filter(
            array_map('trim', explode(',', $request->get('codes', '')))
        );

        // If no codes supplied fall back to all 9 known codes
        if (empty($codes)) {
            $codes = array_keys(BbsuOutputMaterial::MATERIAL_KEYS);
        }

        $materials = Material::whereIn('material_code', $codes)
            ->select('id', 'material_code', 'material_name', 'stock_code', 'category', 'secondary_name')
            ->get()
            ->keyBy('material_code');

        // Return in the same order as MATERIAL_KEYS
        $result = collect(array_keys(BbsuOutputMaterial::MATERIAL_KEYS))
            ->map(fn($code) => $materials->get($code))
            ->filter()
            ->values();

        return response()->json(['status' => 'ok', 'data' => $result]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  GENERATE BATCH NO
    // ══════════════════════════════════════════════════════════════════════════

    public function generateBatchNo(): JsonResponse
    {
        $year = now()->format('Y');
        $last = BbsuBatch::whereYear('created_at', $year)->max('batch_no');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        $batchNo = 'BBSU-' . $year . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);

        return response()->json(['status' => 'ok', 'batch_no' => $batchNo]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LEGACY
    // ══════════════════════════════════════════════════════════════════════════

    public function lotNumbers(): JsonResponse
    {
        $lots = AcidTesting::where('status', 1)
            ->select('id', 'lot_number')
            ->orderBy('lot_number')
            ->get();

        return response()->json(['status' => 'ok', 'data' => $lots]);
    }

    /**
     * GET /api/bbsu-batches/{id}/report-view
     * Eager loads all BBSU batch data for the read-only report view page.
     */
    public function reportView($id): JsonResponse
    {
        $batch = BbsuBatch::where('is_active', 1)
            ->with([
                'inputDetails' => fn($q) => $q->where('is_active', 1),
                'outputMaterials' => fn($q) => $q->where('is_active', 1)->with('material'),
                'powerConsumption' => fn($q) => $q->where('is_active', 1),
                'createdBy:id,name,username,email',
                'updatedBy:id,name,username,email',
            ])
            ->findOrFail($id);

        $status = (int) $batch->status;
        if ($status === 0 || $status === 4) {
            return response()->json([
                'status' => 'error',
                'message' => 'This batch is in Draft or Cancelled status and cannot be viewed in Report mode.',
                'batch_status' => $status,
            ], 422);
        }

        // Timeline
        $timeline = WorkflowService::getTimeline('bbsu', $batch->id);

        // Company
        $company = Company::first();

        // Extra lot details for input details (similar to edit page eye icon)
        $lotNumbers = $batch->inputDetails->pluck('lot_no')->unique()->filter()->values()->all();
        $lotDetailsMap = [];

        if (!empty($lotNumbers)) {
            $acidTests = AcidTesting::whereIn('lot_number', $lotNumbers)->get()->keyBy('lot_number');
            $acidTestIds = $acidTests->pluck('id')->filter()->all();
            $percentageDetails = AcidTestPercentageDetail::whereIn('acid_test_id', $acidTestIds)
                ->where('is_active', 1)
                ->get()
                ->groupBy('acid_test_id');
            // Description lookup by stock_code (independent of model relations / pallet ulab_type)
            $condDesc = \App\Models\AcidStockCondition::pluck('description', 'stock_code')
                ->mapWithKeys(fn($v, $k) => [(string) $k => $v])->all();

            $matDesc = Material::whereNotNull('stock_code')
                ->get(['stock_code', 'secondary_name', 'material_name'])
                ->mapWithKeys(fn($m) => [(string) $m->stock_code => ($m->secondary_name ?: $m->material_name)])
                ->all();

            foreach ($batch->inputDetails as $detail) {
                $lotNo = (string) $detail->lot_no;
                $at = $acidTests->get($lotNo);
                $breakdown = is_array($detail->material_breakdown)
                    ? $detail->material_breakdown
                    : json_decode($detail->material_breakdown ?? '{}', true);

                $items = [];
                if ($at && isset($percentageDetails[$at->id])) {
                    $pRows = $percentageDetails[$at->id];
                    // Build lookup by ulab_type
                    $lookup = [];
                    foreach ($pRows as $pr) {
                        $code = (string) $pr->ulab_type;
                        if (!isset($lookup[$code])) {
                            $cond = $pr->stockCondition;
                            $lookup[$code] = [
                                'description' => $pr->remarks ?: ($cond?->description ?? $code),
                                'acid_pct' => (float) ($pr->avg_acid_pct ?? 0),
                            ];
                        }
                    }

                    if (is_array($breakdown) && count($breakdown) > 0) {
                        foreach ($breakdown as $uCode => $qVal) {
                            $assigned = (float) $qVal;
                            if ($assigned <= 0)
                                continue;
                            $k = (string) $uCode;
                            $info = $lookup[$k] ?? ['description' => null, 'acid_pct' => 0.0];
                            $info['description'] = $info['description'] && $info['description'] !== $k
                                ? $info['description']
                                : ($condDesc[$k] ?? $matDesc[$k] ?? $k);
                            $items[] = [
                                'lot_no' => $lotNo,
                                'material_name' => $info['description'],
                                'acid_pct' => (float) $info['acid_pct'],
                                'assigned_qty' => $assigned,
                            ];
                        }
                    } else {
                        // Aggregate fallback
                        $items[] = [
                            'lot_no' => $lotNo,
                            'material_name' => 'ULAB scrap battery',
                            'acid_pct' => (float) $detail->acid_percentage,
                            'assigned_qty' => (float) $detail->quantity,
                        ];
                    }
                }

                $lotDetailsMap[$detail->id] = $items;
            }
        }

        // Output materials mapped by key
        $outputRows = [];
        $yieldPp = 0.0;
        $yieldAbs = 0.0;
        $yieldSep = 0.0;
        $qtyGrids = 0.0;
        $qtyPaste = 0.0;
        $qtyFines = 0.0;
        $totalOutputQty = 0.0;
        $totalYieldPct = 0.0;

        foreach ($batch->outputMaterials as $om) {
            $code = (string) $om->material_code;
            $key = BbsuOutputMaterial::MATERIAL_KEYS[$code] ?? $code;
            $name = $om->material?->secondary_name ?: ($om->material?->material_name ?: $code);
            $qty = (float) $om->qty;
            $yield = (float) $om->yield_pct;

            $totalOutputQty += $qty;
            $totalYieldPct += $yield;

            if ($key === 'pp_chips')
                $yieldPp = $yield;
            if ($key === 'abs_chips')
                $yieldAbs = $yield;
            if ($key === 'separator')
                $yieldSep = $yield;
            if ($key === 'metallic')
                $qtyGrids = $qty;
            if ($key === 'paste')
                $qtyPaste = $qty;
            if ($key === 'fines')
                $qtyFines = $qty;

            $outputRows[] = [
                'material_code' => $code,
                'key' => $key,
                'material_name' => $name,
                'qty' => $qty,
                'yield_pct' => $yield,
            ];
        }

        // Recovery calculations
        $totalInput = (float) $batch->inputDetails->sum('quantity');
        $yieldSumFraction = ($yieldPp + $yieldAbs + $yieldSep) / 100.0;
        $expectedOutput = max(0, $totalInput - ($totalInput * $yieldSumFraction));
        $expectedPasteFines = $expectedOutput * 0.59;
        $expectedGrids = $expectedOutput * 0.41;

        $actualOutput = $qtyGrids + $qtyPaste + $qtyFines;
        $actualPasteFines = $qtyPaste + $qtyFines;
        $actualGrids = $qtyGrids;

        $recovery = [
            'expected_output_qty' => round($expectedOutput, 2),
            'expected_paste_fines' => round($expectedPasteFines, 2),
            'expected_grids' => round($expectedGrids, 2),
            'actual_output_qty' => round($actualOutput, 2),
            'actual_paste_fines' => round($actualPasteFines, 2),
            'actual_grids' => round($actualGrids, 2),
            'variance_output' => round($actualOutput - $expectedOutput, 2),
            'variance_paste_fines' => round($actualPasteFines - $expectedPasteFines, 2),
            'variance_grids' => round($actualGrids - $expectedGrids, 2),
        ];

        // Weighted avg acid % for input
        $totalInputAcidProduct = 0.0;
        foreach ($batch->inputDetails as $detail) {
            $totalInputAcidProduct += ((float) $detail->quantity) * ((float) $detail->acid_percentage);
        }
        $weightedAvgAcidPct = $totalInput > 0 ? ($totalInputAcidProduct / $totalInput) : 0.0;

        // Clean batch object hiding internal keys
        $cleanBatch = [
            'id' => $batch->id,
            'batch_no' => $batch->batch_no,
            'doc_date' => $batch->doc_date ? $batch->doc_date->format('Y-m-d') : null,
            'start_time' => $batch->start_time ? $batch->start_time->format('Y-m-d H:i:s') : null,
            'end_time' => $batch->end_time ? $batch->end_time->format('Y-m-d H:i:s') : null,
            'category' => $batch->category,
            'status' => $status,
            'status_label' => match ($status) {
                0 => 'Draft',
                1, 2 => 'Submitted',
                3 => 'Completed',
                4 => 'Cancelled',
                default => 'Unknown'
            },
            'created_by' => $batch->createdBy ? [
                'id' => $batch->createdBy->id,
                'name' => $batch->createdBy->name,
                'username' => $batch->createdBy->username,
            ] : null,
            'updated_by' => $batch->updatedBy ? [
                'id' => $batch->updatedBy->id,
                'name' => $batch->updatedBy->name,
                'username' => $batch->updatedBy->username,
            ] : null,
            'created_at' => $batch->created_at ? $batch->created_at->format('Y-m-d H:i:s') : null,
            'updated_at' => $batch->updated_at ? $batch->updated_at->format('Y-m-d H:i:s') : null,
            'remarks' => $batch->remarks ?? null,
            'attachments' => $batch->attachments ?? [],
        ];

        $cleanInputs = $batch->inputDetails->map(function ($d, $idx) use ($lotDetailsMap) {
            return [
                'sr' => $idx + 1,
                'id' => $d->id,
                'lot_no' => $d->lot_no,
                'quantity' => (float) $d->quantity,
                'acid_percentage' => (float) $d->acid_percentage,
                'lot_details' => $lotDetailsMap[$d->id] ?? [],
            ];
        });

        $cleanPower = $batch->powerConsumption ? [
            'initial_power' => (float) $batch->powerConsumption->initial_power,
            'final_power' => (float) $batch->powerConsumption->final_power,
            'total_power_consumption' => (float) $batch->powerConsumption->total_power_consumption,
        ] : null;

        return response()->json([
            'status' => 'ok',
            'data' => [
                'batch' => $cleanBatch,
                'inputs' => $cleanInputs,
                'input_totals' => [
                    'total_qty' => round($totalInput, 3),
                    'weighted_avg_acid_pct' => round($weightedAvgAcidPct, 3),
                ],
                'outputs' => $outputRows,
                'output_totals' => [
                    'total_qty' => round($totalOutputQty, 3),
                    'total_yield_pct' => round($totalYieldPct, 2),
                ],
                'recovery' => $recovery,
                'power' => $cleanPower,
                'timeline' => $timeline,
                'company' => $company,
            ],
        ]);
    }
}