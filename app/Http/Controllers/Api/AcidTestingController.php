<?php
// ─────────────────────────────────────────────────────────────────
// app/Http/Controllers/Api/AcidTestingController.php
// ─────────────────────────────────────────────────────────────────
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcidTesting;
use App\Models\AcidTestPercentageDetail;
use App\Models\AcidStockCondition;
use App\Models\Company;
use App\Models\Receiving;
use App\Models\Material;
use App\Models\BbsuInputDetail;
use App\Services\InventoryService;
use App\Services\WorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class AcidTestingController extends Controller
{
    protected $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER: Resolve matching AcidStockCondition from acid_stock_conditions
    // ─────────────────────────────────────────────────────────────
    private function resolveCondition(float $acidPct): ?AcidStockCondition
    {
        $conditions = AcidStockCondition::where('is_active', true)
            ->where(function ($q) {
                $q->where('min_pct', '>', 0)
                    ->orWhere('max_pct', '>', 0);
            })
            ->orderByRaw('CAST(min_pct AS DECIMAL(10,4)) ASC')
            ->get();

        foreach ($conditions as $condition) {
            $min = (float) $condition->min_pct;
            $max = (float) $condition->max_pct;

            if ($acidPct < $min) {
                continue;
            }

            if ($max > 0 && $acidPct > $max) {
                continue;
            }

            return $condition;
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER: Compute Net Average Acid % for the entire batch
    //   Net Avg Acid % = (Σ weight_diff / Σ initial_weight) × 100
    // ─────────────────────────────────────────────────────────────
    private function computeNetAvgAcidPct(array $details): float
    {
        $totalWeightDiff = 0.0;
        $totalInitial = 0.0;

        foreach ($details as $row) {
            $initial = (float) ($row['initial_weight'] ?? 0);
            $drained = (float) ($row['drained_weight'] ?? 0);

            if ($initial > 0) {
                $totalWeightDiff += max(0.0, $initial - $drained);
                $totalInitial += $initial;
            }
        }

        return $totalInitial > 0
            ? round(($totalWeightDiff / $totalInitial) * 100, 4)
            : 0.0;
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER (NEW): Can this receiving lot be used by an acid test?
    //
    //   • Receiving must be Submitted (1) — or "In Progress" (2) with NO live
    //     acid test behind it (a stuck status left over from an earlier
    //     delete/cancel — self-heals).
    //   • No live (non-deleted, active) acid test may hold the lot.
    //   • A status-2 lot already consumed in BBSU is not available.
    //
    // $ignoreAcidTestId = the acid test being edited (so it doesn't block itself).
    // Returns an error message, or null when the lot is usable.
    // ─────────────────────────────────────────────────────────────
    private function lotUnavailableReason(?Receiving $receiving, ?int $ignoreAcidTestId = null): ?string
    {
        if (!$receiving) {
            return 'Lot number not found in receiving records.';
        }

        $status = (int) $receiving->status;
        if (!in_array($status, [1, 2], true)) {
            return 'This lot has not been submitted/approved in receiving.';
        }

        $existing = AcidTesting::where('lot_number', $receiving->lot_no)
            ->where('is_active', 1)
            ->when($ignoreAcidTestId, fn($q) => $q->where('id', '!=', $ignoreAcidTestId))
            ->first();

        if ($existing) {
            $label = (int) $existing->status === 0 ? 'draft' : 'submitted';
            return "This lot is already in acid testing (status: {$label}).";
        }

        if (
            $status === 2
            && BbsuInputDetail::where('lot_no', $receiving->lot_no)->where('is_active', true)->exists()
        ) {
            return 'This lot has already been consumed in a BBSU batch.';
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/acid-testings
    // ─────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $tests = AcidTesting::with(['supplier', 'createdBy', 'updatedBy', 'details'])
            ->when(
                $request->supplier_id,
                fn($q) => $q->where('supplier_id', $request->supplier_id)
            )
            ->when(
                $request->status !== null && $request->status !== '',
                fn($q) => $q->where('status', $request->status)
            )
            ->when(
                $request->date_from,
                fn($q) => $q->whereDate('test_date', '>=', $request->date_from)
            )
            ->when(
                $request->date_to,
                fn($q) => $q->whereDate('test_date', '<=', $request->date_to)
            )
            ->when(
                $request->lot_number,
                fn($q) => $q->where('lot_number', 'like', "%{$request->lot_number}%")
            )
            ->orderBy('created_at', 'desc')
            ->paginate($request->per_page ?? 20);

        return response()->json(['status' => 'ok', 'data' => $tests]);
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/acid-testings/stock-conditions
    // ─────────────────────────────────────────────────────────────
    public function stockConditions()
    {
        $conditions = AcidStockCondition::where('is_active', true)
            ->orderBy('min_pct', 'asc')
            ->get(['id', 'stock_code', 'description', 'min_pct', 'max_pct']);

        return response()->json(['status' => 'ok', 'data' => $conditions]);
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/acid-testings/available-lots   (CHANGED)
    //
    // A lot is selectable when its receiving is Submitted (1) and NO live
    // (not deleted, active) acid test holds it. Deleted acid tests no longer
    // hide a lot. A receiving stuck at status 2 with no live acid test and no
    // BBSU use is shown again (self-heal).
    // ─────────────────────────────────────────────────────────────
    public function availableLots(Request $request)
    {
        $liveAcidLots = AcidTesting::where('is_active', 1)->select('lot_number');
        $bbsuLots = BbsuInputDetail::where('is_active', true)->select('lot_no');

        $lots = Receiving::with('supplier')
            ->where(function ($q) use ($bbsuLots) {
                $q->where('status', 1)
                    ->orWhere(function ($q) use ($bbsuLots) {
                        $q->where('status', 2)->whereNotIn('lot_no', $bbsuLots);
                    });
            })
            ->whereNotIn('lot_no', $liveAcidLots)
            ->when(
                $request->search,
                fn($q) => $q->where('lot_no', 'like', "%{$request->search}%")
            )
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($r) => [
                'lot_no' => $r->lot_no,
                'supplier_name' => $r->supplier->supplier_name ?? '—',
                'vehicle_number' => $r->vehicle_no ?? $r->vehicle_number ?? '—',
                'invoice_qty' => $r->invoice_qty,
                'received_qty' => $r->received_qty,
                'supplier_id' => $r->supplier_id,
                'receipt_date' => $r->receipt_date ?? $r->created_at?->format('Y-m-d'),
            ]);

        return response()->json(['status' => 'ok', 'data' => $lots]);
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/acid-testings/lot-check/{lotNo}   (CHANGED)
    // ─────────────────────────────────────────────────────────────
    public function lotCheck($lotNo)
    {
        $receiving = Receiving::with('supplier')->where('lot_no', $lotNo)->first();

        if ($reason = $this->lotUnavailableReason($receiving)) {
            return response()->json(['status' => 'error', 'message' => $reason], $receiving ? 422 : 404);
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'lot_no' => $receiving->lot_no,
                'supplier_id' => $receiving->supplier_id,
                'supplier_name' => $receiving->supplier->supplier_name ?? '—',
                'vehicle_number' => $receiving->vehicle_no ?? $receiving->vehicle_number ?? '',
                'invoice_qty' => $receiving->invoice_qty,
                'received_qty' => $receiving->received_qty,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/acid-testings/{id}
    // ─────────────────────────────────────────────────────────────
    public function show($id)
    {
        $test = AcidTesting::with([
            'supplier',
            'createdBy',
            'updatedBy',
            'details' => fn($q) => $q->where('is_active', 1),
            'attachments',
        ])
            ->where('is_active', 1)
            ->findOrFail($id);

        return response()->json(['status' => 'ok', 'data' => $test]);
    }

    // ─────────────────────────────────────────────────────────────
    // POST /api/acid-testings   (CHANGED: atomic, re-checks lot availability)
    // ─────────────────────────────────────────────────────────────
    public function store(Request $request)
    {
        $request->validate([
            'test_date' => 'required|date',
            'lot_number' => 'required|string|exists:receivings,lot_no',
            'supplier_id' => 'required|integer',
            'vehicle_number' => 'nullable|string|max:50',
            'avg_pallet_weight' => 'required|numeric|min:0',
            'foreign_material_weight' => 'nullable|numeric|min:0',
            'invoice_qty' => 'required|numeric|min:0',
            'received_qty' => 'required|numeric|min:0',
            'avg_pallet_and_foreign_weight' => 'required|numeric|min:0',
            'details' => 'required|array|min:1',
            'details.*.pallet_no' => 'required',
            'details.*.ulab_type' => 'required|string|max:100',
            'details.*.gross_weight' => 'required|numeric|min:0',
            'details.*.net_weight' => 'required|numeric',
            'details.*.initial_weight' => 'nullable|numeric|min:0',
            'details.*.drained_weight' => 'nullable|numeric|min:0',
        ]);

        // Lock the receiving row, re-check availability, create, reserve the lot.
        return DB::transaction(function () use ($request) {
            $receiving = Receiving::where('lot_no', $request->lot_number)->lockForUpdate()->first();

            if ($reason = $this->lotUnavailableReason($receiving)) {
                return response()->json(['status' => 'error', 'message' => $reason], 422);
            }

            $netAvgAcidPct = $this->computeNetAvgAcidPct($request->details);

            $header = AcidTesting::create([
                'test_date' => $request->test_date,
                'lot_number' => $request->lot_number,
                'supplier_id' => $request->supplier_id,
                'vehicle_number' => $request->vehicle_number,
                'avg_pallet_weight' => $request->avg_pallet_weight,
                'foreign_material_weight' => $request->foreign_material_weight ?? 0,
                'invoice_qty' => $request->invoice_qty,
                'received_qty' => $request->received_qty,
                'avg_pallet_and_foreign_weight' => $request->avg_pallet_and_foreign_weight,
                'net_avg_acid_pct' => $netAvgAcidPct,
                'status' => 0,
                'is_active' => true,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $this->syncDetails($header, $request->details, $netAvgAcidPct);

            // Reserve the lot
            $receiving->update(['status' => 2, 'updated_by' => auth()->id()]);

            WorkflowService::recordEvent(
                'acid_testing',
                $header->id,
                $header->lot_number,
                'created',
                'Acid test record created as Draft',
                auth()->id()
            );

            return response()->json([
                'status' => 'ok',
                'message' => 'Acid test saved successfully.',
                'data' => $header->load('details', 'supplier'),
            ], 201);
        });
    }

    // ─────────────────────────────────────────────────────────────
    // PUT /api/acid-testings/{id}   (CHANGED)
    //
    // Now supports CHANGING THE LOT on a draft:
    //   old lot's receiving → back to Submitted (1)
    //   new lot's receiving → In Progress (2)
    //   supplier / vehicle / invoice qty / received qty are taken from the
    //   NEW receiving record (not from the browser).
    // ─────────────────────────────────────────────────────────────
    public function update(Request $request, $id)
    {
        \Log::info('AcidTesting update', ['id' => $id, 'incoming_lot' => $request->lot_number, 'header_lot' => AcidTesting::find($id)?->lot_number]);
        $request->validate([
            'test_date' => 'sometimes|required|date',
            'lot_number' => 'sometimes|required|string|exists:receivings,lot_no',
            'avg_pallet_weight' => 'sometimes|required|numeric|min:0',
            'foreign_material_weight' => 'nullable|numeric|min:0',
            'vehicle_number' => 'nullable|string|max:50',
            'avg_pallet_and_foreign_weight' => 'required|numeric|min:0',
            'details' => 'sometimes|required|array|min:1',
            'details.*.pallet_no' => 'required',
            'details.*.ulab_type' => 'required|string|max:100',
            'details.*.gross_weight' => 'required|numeric|min:0',
            'details.*.net_weight' => 'required|numeric',
            'details.*.initial_weight' => 'nullable|numeric|min:0',
            'details.*.drained_weight' => 'nullable|numeric|min:0',
        ]);

        return DB::transaction(function () use ($request, $id) {
            $header = AcidTesting::where('id', $id)->lockForUpdate()->firstOrFail();

            if ((int) $header->status >= 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cannot edit — record is already submitted.',
                ], 422);
            }

            // ── Lot change ───────────────────────────────────────
            $lotChanges = [];
            $newLot = $request->filled('lot_number') ? trim((string) $request->lot_number) : $header->lot_number;

            if ($newLot !== $header->lot_number) {
                $oldLot = $header->lot_number;

                $newReceiving = Receiving::where('lot_no', $newLot)->lockForUpdate()->first();
                if ($reason = $this->lotUnavailableReason($newReceiving, (int) $header->id)) {
                    return response()->json(['status' => 'error', 'message' => $reason], 422);
                }

                // Release the old lot (only if it is still marked In Progress)
                Receiving::where('lot_no', $oldLot)->where('status', 2)
                    ->update(['status' => 1, 'updated_by' => auth()->id()]);

                // Reserve the new lot
                $newReceiving->update(['status' => 2, 'updated_by' => auth()->id()]);

                // Header values always come from the new receiving record
                $lotChanges = [
                    'lot_number' => $newLot,
                    'supplier_id' => $newReceiving->supplier_id,
                    'vehicle_number' => $newReceiving->vehicle_no ?? $newReceiving->vehicle_number,
                    'invoice_qty' => $newReceiving->invoice_qty,
                    'received_qty' => $newReceiving->received_qty,
                ];

                try {
                    WorkflowService::recordEvent(
                        'acid_testing',
                        $header->id,
                        $newLot,
                        'lot_changed',
                        "Lot changed from {$oldLot} to {$newLot}",
                        auth()->id()
                    );
                } catch (\Throwable $e) {
                    \Log::warning("AcidTesting #{$header->id}: workflow event for lot change failed: " . $e->getMessage());
                }
            }

            $netAvgAcidPct = $request->has('details')
                ? $this->computeNetAvgAcidPct($request->details)
                : (float) $header->net_avg_acid_pct;

            $header->update(array_merge(
                $request->only([
                    'test_date',
                    'avg_pallet_weight',
                    'foreign_material_weight',
                    'avg_pallet_and_foreign_weight',
                    'vehicle_number',
                ]),
                $lotChanges,   // overrides vehicle_number etc. when the lot changed
                [
                    'net_avg_acid_pct' => $netAvgAcidPct,
                    'updated_by' => auth()->id(),
                ]
            ));

            if ($request->has('details')) {
                $this->syncDetails($header, $request->details, $netAvgAcidPct);
            }

            return response()->json([
                'status' => 'ok',
                'message' => 'Acid test updated successfully.',
                'data' => $header->fresh(['details', 'supplier']),
            ]);
        });
    }

    // ─────────────────────────────────────────────────────────────
    // PATCH /api/acid-testings/{id}/status
    //
    // STOCK LEDGER LOGIC ON SUBMIT (status → 1):
    //
    //   OUT: The InHouse Weigh Bridge qty (received_qty on the header)
    //        is deducted from the incoming raw material that was
    //        received via the Receiving record.
    //        → stockOut(rawMaterial, header->received_qty)
    //
    //   IN:  After acid testing, pallets are split into output
    //        materials by their resolved stock_code (e.g. ULAB 18–24%,
    //        ULAB >24%, dry type codes, etc.).
    //        The Net Weight (net_weight) of each pallet detail row is
    //        the actual output weight for that material.
    //        We aggregate net_weight per stock_code across all active
    //        detail rows, then post one stockIn per distinct stock_code.
    //
    //        NOTE: non-acid rows have stock_code = null — they are
    //        matched by ulab_type instead (stored in the ulab_type col).
    //        We look up the Material by stock_code first, then by
    //        material_code / ulab_type as fallback.
    //
    // ─────────────────────────────────────────────────────────────
    public function updateStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|integer|in:0,1,2,3,4']);

        $header = AcidTesting::with('details')->findOrFail($id);
        $oldStatus = (int) $header->status;
        $newStatus = (int) $request->status;

        $header->update([
            'status' => $newStatus,
            'updated_by' => auth()->id(),
        ]);

        // ── Submitting (draft → submitted) ────────────────────────
        if ($newStatus === 1 && $oldStatus !== 1) {

            // ── STOCK OUT: deduct InHouse Weigh Bridge qty ────────
            // received_qty on the header = InHouse Weigh Bridge (KG)
            // This is the raw-material lot that came in via Receiving.
            $receiving = Receiving::where('lot_no', $header->lot_number)->first();
            if ($receiving && $receiving->material_id) {
                $this->inventoryService->stockOut(
                    (int) $receiving->material_id,
                    (float) $header->received_qty,   // InHouse Weigh Bridge (KG)
                    'AcidTesting',
                    $header->id,
                    $header->lot_number,
                    auth()->id()
                );
            }

            // ── STOCK IN: add output materials by Net Wt per stock_code ──
            //
            // Each detail row's net_weight is the actual usable output
            // weight for that pallet after acid testing / sorting.
            //
            // For acid rows   : resolved condition stock_code from batch net_avg_acid_pct
            //                   (e.g. 1000001 for 18–24%, 1000052 for 2-10%)
            // For non-acid rows: use ulab_type as the material identifier
            //
            // We group by the effective material key and sum net_weight,
            // then post one stockIn per group.
            //
            $activeDetails = $header->details->where('is_active', 1);
            $batchAcidCondition = $this->resolveCondition((float) $header->net_avg_acid_pct);

            // Build a map: materialKey → total net_weight
            $grouped = [];
            foreach ($activeDetails as $row) {
                $ulabStr = (string) $row->ulab_type;
                // 1000025 is USED TRACTION BATTERY, which has acid readings but stays in its own Traction category
                $isAcidRow = ($ulabStr !== '1000025') && ($ulabStr === '5' || (float) $row->avg_acid_pct > 0 || in_array($ulabStr, ['1000001', '1000002', '1000003', '1000022', '1000052']));
                $key = $isAcidRow
                    ? ($batchAcidCondition?->stock_code ?? $row->stock_code ?? $row->ulab_type)
                    : ($row->stock_code ?? $row->ulab_type);

                if (!$key)
                    continue;                     // skip rows with no identifier
                $netWt = (float) $row->net_weight;
                if ($netWt <= 0)
                    continue;               // skip zero-weight rows
                $grouped[$key] = ($grouped[$key] ?? 0.0) + $netWt;
            }

            foreach ($grouped as $materialKey => $totalNetWeight) {
                // Look up Material: try stock_code first, then material_code
                $material = Material::where('stock_code', $materialKey)->first()
                    ?? Material::where('material_code', $materialKey)->first();

                if (!$material) {
                    // Log and continue — don't abort the whole submit
                    \Log::warning("AcidTesting #{$header->id}: No material found for key '{$materialKey}'. Stock IN skipped for this group.");
                    continue;
                }

                $this->inventoryService->stockIn(
                    $material->id,
                    $totalNetWeight,          // sum of net_weight for this stock_code
                    'AcidTesting',
                    $header->id,
                    $header->lot_number,
                    auth()->id()
                );
            }

            WorkflowService::recordEvent(
                'acid_testing',
                $header->id,
                $header->lot_number,
                'submitted',
                'Acid test submitted (Raw material deducted, sorted outputs added to stock)',
                auth()->id()
            );

            // ── Un-submitting (submitted → draft/other) ───────────────
        } elseif ($newStatus !== 1 && $oldStatus === 1) {
            $this->inventoryService->revertTransaction(
                'AcidTesting',
                $header->id,
                auth()->id()
            );
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'Status updated.',
            'data' => ['status' => $newStatus],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // DELETE /api/acid-testings/{id}   (CHANGED: atomic, releases lot only if still In Progress)
    // ─────────────────────────────────────────────────────────────
    public function destroy($id)
    {
        return DB::transaction(function () use ($id) {
            $header = AcidTesting::where('id', $id)->lockForUpdate()->firstOrFail();

            if ((int) $header->status >= 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cannot delete a submitted record.',
                ], 422);
            }

            // Release the lot (only if it is still marked In Progress)
            Receiving::where('lot_no', $header->lot_number)->where('status', 2)
                ->update(['status' => 1, 'updated_by' => auth()->id()]);

            $header->details()->delete();
            $header->delete();

            return response()->json(['status' => 'ok', 'message' => 'Deleted successfully.']);
        });
    }

    /**
     * POST /api/acid-testings/{id}/cancel
     * Cancel a submitted Acid Test record, reverting stock and returning status to Draft (0).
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
        if (!WorkflowService::checkCancelPermission($user, 'acid_testing')) {
            return response()->json([
                'status' => 'error',
                'message' => 'You do not have permission to cancel Acid Test documents.',
            ], 403);
        }

        $reason = trim($request->input('reason'));

        return DB::transaction(function () use ($id, $reason, $user) {
            $header = AcidTesting::with('details')->where('id', $id)->lockForUpdate()->firstOrFail();

            // 1. Only Submitted docs can be cancelled
            if ((int) $header->status !== 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Only Submitted acid test documents can be cancelled.',
                ], 422);
            }

            // 2. Downstream guard: Check if consumed in BBSU
            $usedInBbsu = BbsuInputDetail::where('lot_no', $header->lot_number)
                ->where('is_active', true)
                ->first();

            if ($usedInBbsu) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Cannot cancel — Lot '{$header->lot_number}' has already been consumed in BBSU batch #{$usedInBbsu->bbsu_batch_id}.",
                ], 422);
            }

            // 3. Downstream stock guard: Reversal will reverse stockIn of sorted output materials.
            // Verify that deducting these quantities will not cause negative balances.
            $activeDetails = $header->details->where('is_active', 1);
            $batchAcidCondition = $this->resolveCondition((float) $header->net_avg_acid_pct);

            $groupedOutputs = [];
            foreach ($activeDetails as $detail) {
                $isAcid = (bool) $detail->is_acid;
                $key = null;
                if ($isAcid) {
                    $key = $batchAcidCondition?->stock_code ?? $detail->stock_code;
                } else {
                    $key = $detail->ulab_type ?: $detail->stock_code;
                }
                if (!$key)
                    continue;
                $netWt = (float) $detail->net_weight;
                if ($netWt <= 0)
                    continue;
                $groupedOutputs[$key] = ($groupedOutputs[$key] ?? 0.0) + $netWt;
            }

            foreach ($groupedOutputs as $materialKey => $totalNetWeight) {
                $material = Material::where('stock_code', $materialKey)->lockForUpdate()->first()
                    ?? Material::where('material_code', $materialKey)->lockForUpdate()->first();

                if ($material) {
                    $currentBalance = (float) $material->available_qty;
                    if ($currentBalance < $totalNetWeight) {
                        return response()->json([
                            'status' => 'error',
                            'message' => "Cannot cancel — Reversal of {$totalNetWeight} KG would cause negative stock balance for output material '{$material->secondary_name}' (Current balance: {$currentBalance}).",
                        ], 422);
                    }
                }
            }

            // 4. Reverse stock ledger transactions via InventoryService
            $this->inventoryService->revertTransaction('AcidTesting', $header->id, $user->id);

            // 5. Update status back to Draft (0)
            $header->update([
                'status' => 0,
                'updated_by' => $user->id,
            ]);

            // 6. Record cancellation event in workflow_logs
            WorkflowService::recordEvent(
                'acid_testing',
                $header->id,
                $header->lot_number,
                'cancelled',
                $reason,
                $user->id
            );

            return response()->json([
                'status' => 'ok',
                'message' => 'Acid test record cancelled successfully and returned to Draft.',
                'data' => $header->fresh(['supplier', 'details']),
            ]);
        });
    }

    /**
     * GET /api/acid-testings/{id}/workflow
     * Retrieve the workflow timeline history for this acid testing record.
     */
    public function workflow($id)
    {
        $header = AcidTesting::findOrFail($id);
        $timeline = WorkflowService::getTimeline('acid_testing', $header->id);

        return response()->json([
            'status' => 'ok',
            'data' => $timeline,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/acid-testings/{id}/print
    // ─────────────────────────────────────────────────────────────
    public function printView($id)
    {
        $test = AcidTesting::where('is_active', 1)
            ->with([
                'details' => fn($q) => $q->where('is_active', 1),
                'createdBy',
                'updatedBy',
                'supplier',
            ])
            ->findOrFail($id);

        if ((int) $test->status < 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only submitted records can be printed.',
            ], 422);
        }

        $company = Company::first();

        return response()->json([
            'status' => 'ok',
            'data' => [
                'acidTesting' => $test,
                'company' => $company,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // PRIVATE: Sync / replace detail rows
    //
    // ulab_type = '5'  (acid / wet battery):
    //   stock_code / ulab_type / remarks resolved from batch net avg acid%
    //   (NOT per-pallet acid%). All acid pallets in the same batch share
    //   the same stock_code because categorisation is batch-level.
    //
    // ulab_type ∈ non-acid codes:
    //   stock_code → null
    //   ulab_type  → stored as-is (used as material key at stock-in time)
    //   remarks    → description fetched from AcidStockCondition
    // ─────────────────────────────────────────────────────────────
    private function syncDetails(
        AcidTesting $header,
        array $details,
        float $netAvgAcidPct
    ): void {
        // Soft-delete existing active rows
        AcidTestPercentageDetail::where('acid_test_id', $header->id)
            ->update(['is_active' => 0]);

        // Pre-load non-acid descriptions in one query
        $nonAcidStockCodes = collect($details)
            ->pluck('ulab_type')
            ->map(fn($v) => (string) $v)
            ->filter(fn($v) => $v !== '5')
            ->unique()
            ->values()
            ->toArray();

        $nonAcidDescriptions = [];
        if (!empty($nonAcidStockCodes)) {
            AcidStockCondition::where('is_active', true)
                ->whereIn('stock_code', $nonAcidStockCodes)
                ->get(['stock_code', 'description'])
                ->each(function ($c) use (&$nonAcidDescriptions) {
                    $nonAcidDescriptions[$c->stock_code] = $c->description;
                });
        }

        $batchAcidCondition = $this->resolveCondition($netAvgAcidPct);

        foreach ($details as $row) {
            $frontUlabType = (string) ($row['ulab_type'] ?? '');
            $gross = (float) ($row['gross_weight'] ?? 0);
            $isAcid = ($frontUlabType === '5');
            $isTraction = ($frontUlabType === '1000025');

            $initial = ($isAcid || $isTraction) ? (float) ($row['initial_weight'] ?? 0) : 0.0;
            $drained = ($isAcid || $isTraction) ? (float) ($row['drained_weight'] ?? 0) : 0.0;
            $weightDiff = $initial > 0 ? max(0.0, $initial - $drained) : 0.0;

            // Per-pallet acid% — display/reference only, NOT used for stock_code resolution
            $perPalletAcidPct = $initial > 0
                ? round(($weightDiff / $initial) * 100, 2)
                : 0.0;

            if ($isAcid) {
                $dbUlabType = '5';
                $dbRemarks = $batchAcidCondition?->description ?? 'ULAB - ACID PRESENT';
            } else {
                $dbUlabType = $frontUlabType;
                $dbRemarks = $nonAcidDescriptions[$frontUlabType] ?? null;
            }

            AcidTestPercentageDetail::create([
                'acid_test_id' => $header->id,
                'pallet_no' => $row['pallet_no'],
                'gross_weight' => $gross,
                'net_weight' => (float) ($row['net_weight'] ?? 0),
                'ulab_type' => $dbUlabType,
                'initial_weight' => $initial ?: null,
                'drained_weight' => $drained ?: null,
                'weight_difference' => $weightDiff ?: null,
                'avg_acid_pct' => $perPalletAcidPct ?: null,
                'remarks' => $dbRemarks,
                'status' => 0,
                'is_active' => true,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────────────
    // POST /api/acid-testings/{id}/attachment(s)
    // Upload one or multiple attachments for any acid test record,
    // regardless of status (draft or submitted).
    // ─────────────────────────────────────────────────────────────
    public function uploadAttachment(Request $request, $id)
    {
        $uploadErrors = [];

        foreach ($request->allFiles() as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $file) {
                if ($file instanceof \Illuminate\Http\UploadedFile) {
                    $uploadErrors[$key][] = [
                        'name' => $file->getClientOriginalName(),
                        'error' => $file->getError(),
                        'valid' => $file->isValid(),
                        'size' => $file->getSize(),
                    ];
                }
            }
        }

        \Log::info('Acid attachment upload diagnostic', [
            'content_length' => $request->server('CONTENT_LENGTH'),
            'content_type' => $request->header('Content-Type'),
            'all_file_keys' => array_keys($request->allFiles()),
            'attachments_present' => $request->hasFile('attachments'),
            'attachment_present' => $request->hasFile('attachment'),
            'php_file_errors' => $uploadErrors,
        ]);
        $header = AcidTesting::where('is_active', 1)->findOrFail($id);

        $files = [];

        if ($request->hasFile('attachments')) {
            $f = $request->file('attachments');
            $files = is_array($f) ? $f : [$f];
        } elseif ($request->hasFile('attachments[]')) {
            $f = $request->file('attachments[]');
            $files = is_array($f) ? $f : [$f];
        } elseif ($request->hasFile('attachment')) {
            $files = [$request->file('attachment')];
        }

        if (empty($files)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please select at least one valid file to upload.',
            ], 422);
        }

        $uploaded = [];
        foreach ($files as $file) {
            // max 50 MB per file
            if ($file->getSize() > 52428800) {
                return response()->json([
                    'status' => 'error',
                    'message' => "File {$file->getClientOriginalName()} exceeds the 20 MB limit.",
                ], 422);
            }

            $originalName = $file->getClientOriginalName();
            $path = $file->storeAs(
                'acid-test-attachments/' . $header->id,
                time() . '_' . uniqid() . '_' . $originalName
            );

            $att = \App\Models\AcidTestAttachment::create([
                'acid_test_id' => $header->id,
                'file_path' => $path,
                'file_name' => $originalName,
                'file_size' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
                'created_by' => auth()->id(),
            ]);

            $uploaded[] = $att;
        }

        // Sync latest attachment on the header record as fallback
        $latest = $header->attachments()->first();
        $header->update([
            'attachment_path' => $latest?->file_path,
            'attachment_name' => $latest?->file_name,
            'updated_by' => auth()->id(),
        ]);

        return response()->json([
            'status' => 'ok',
            'message' => count($uploaded) > 1
                ? count($uploaded) . ' attachments uploaded successfully.'
                : 'Attachment uploaded successfully.',
            'data' => [
                'attachments' => $header->attachments()->get(),
                'count' => $header->attachments()->count(),
                'has_attachment' => true,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // DELETE /api/acid-testings/{id}/attachment/{attachmentId?}
    // Remove one specific attachment (or all attachments if none specified)
    // for any acid test record, regardless of status (draft or submitted).
    // ─────────────────────────────────────────────────────────────
    public function removeAttachment(Request $request, $id, $attachmentId = null)
    {
        $header = AcidTesting::where('is_active', 1)->findOrFail($id);

        $targetId = $attachmentId ?: $request->attachment_id;

        if ($targetId) {
            $att = \App\Models\AcidTestAttachment::where('acid_test_id', $header->id)
                ->findOrFail($targetId);

            if (\Illuminate\Support\Facades\Storage::exists($att->file_path)) {
                \Illuminate\Support\Facades\Storage::delete($att->file_path);
            }
            $att->delete();
        } else {
            // Remove all attachments
            $allAtts = \App\Models\AcidTestAttachment::where('acid_test_id', $header->id)->get();
            foreach ($allAtts as $att) {
                if (\Illuminate\Support\Facades\Storage::exists($att->file_path)) {
                    \Illuminate\Support\Facades\Storage::delete($att->file_path);
                }
                $att->delete();
            }

            if ($header->attachment_path && \Illuminate\Support\Facades\Storage::exists($header->attachment_path)) {
                \Illuminate\Support\Facades\Storage::delete($header->attachment_path);
            }
        }

        // Re-sync header with newest remaining attachment or null
        $latest = $header->attachments()->first();
        $header->update([
            'attachment_path' => $latest?->file_path,
            'attachment_name' => $latest?->file_name,
            'updated_by' => auth()->id(),
        ]);

        $remainingCount = $header->attachments()->count();

        return response()->json([
            'status' => 'ok',
            'message' => 'Attachment removed successfully.',
            'data' => [
                'attachments' => $header->attachments()->get(),
                'count' => $remainingCount,
                'has_attachment' => $remainingCount > 0,
            ],
        ]);
    }

}