<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcidTesting;
use App\Models\AcidStockCondition;
use App\Models\AcidTestPercentageDetail;
use App\Models\Receiving;
use App\Models\Supplier;
use App\Models\Material;
use App\Models\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;



class ReportController extends Controller
{
    // ═════════════════════════════════════════════════════════════
    // MATERIAL INWARD REPORT
    // ═════════════════════════════════════════════════════════════

    public function materialInward(Request $request)
    {
        $allowedSorts = [
            'receipt_date',
            'lot_no',
            'driver_name',
            'supplier_name',
            'material_name',
            'received_qty',
            'invoice_qty',
        ];

        $sortBy = in_array($request->sort_by, $allowedSorts) ? $request->sort_by : 'receipt_date';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        $query = Receiving::with(['supplier', 'material'])
            ->when($request->date_from, fn($q) => $q->whereDate('receipt_date', '>=', $request->date_from))
            ->when($request->date_to, fn($q) => $q->whereDate('receipt_date', '<=', $request->date_to))
            ->when($request->supplier_id, fn($q) => $q->where('supplier_id', $request->supplier_id))
            ->when($request->material_id, fn($q) => $q->where('material_id', $request->material_id))
            ->when($request->lot_no, fn($q) => $q->where('lot_no', 'like', "%{$request->lot_no}%"))
            ->when($request->driver_name, fn($q) => $q->where('driver_name', 'like', "%{$request->driver_name}%"))
            ->when($request->filled('category'), fn($q) => $q->whereHas(
                'material',
                fn($mq) =>
                    $mq->where('category', $request->category)
            ));

        $nativeSort = in_array($sortBy, ['receipt_date', 'lot_no', 'driver_name', 'received_qty', 'invoice_qty']);
        $query->orderBy($nativeSort ? $sortBy : 'receipt_date', $nativeSort ? $sortDir : 'desc');

        $paginated = $query->paginate($perPage);

        $rows = collect($paginated->items())->map(fn($r) => [
            'id' => $r->id,
            'receipt_date' => $r->receipt_date
                ? Carbon::parse($r->receipt_date)->format('d/m/Y')
                : ($r->created_at?->format('d/m/Y') ?? '—'),
            'receipt_date_raw' => $r->receipt_date ?? $r->created_at?->toDateString(),
            'lot_no' => $r->lot_no ?? '—',
            'driver_name' => $r->driver_name ?? '—',
            'supplier_name' => $r->supplier->supplier_name ?? '—',
            'material_name' => $r->material->material_name ?? $r->material->name ?? '—',
            'received_qty' => (float) ($r->received_qty ?? 0),
            'invoice_qty' => (float) ($r->invoice_qty ?? 0),
            'unit' => $r->material->unit ?? $r->material->uom ?? 'KG',
            'category' => $r->material->category ?? $r->material->material_category ?? '—',
            'status' => (int) ($r->status ?? 0),
        ]);

        if (!$nativeSort) {
            $rows = $sortDir === 'asc'
                ? $rows->sortBy($sortBy)->values()
                : $rows->sortByDesc($sortBy)->values();
        }

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // DASHBOARD
    // ─────────────────────────────────────────────────────────────
    public function materialInwardDashboard(Request $request)
    {
        try {
            $now = Carbon::now();

            // ── Resolve period label & month badge ──────────────────────
            $from = $request->date_from
                ? Carbon::parse($request->date_from)->format('d M Y') : null;
            $to = $request->date_to
                ? Carbon::parse($request->date_to)->format('d M Y') : null;

            $periodLabel = match (true) {
                (bool) $from && (bool) $to => "{$from} → {$to}",
                (bool) $from => "From {$from}",
                (bool) $to => "Up to {$to}",
                default => 'Current Month',
            };

            // Month badge shown inside score-card headers
            $monthLabel = ($from || $to)
                ? ($from && $to ? "{$from} → {$to}" : ($from ?? $to))
                : $now->format('F Y');

            // ── Shared filter closure (date + supplier + material) ───────
            // Used for EVERY score-card query — so all cards respect filters
            $applyFilters = function ($query) use ($request, $now) {
                // If NO date filter supplied → default to current month
                if (!$request->date_from && !$request->date_to) {
                    $query->whereRaw(
                        'MONTH(COALESCE(receipt_date, created_at)) = ? AND YEAR(COALESCE(receipt_date, created_at)) = ?',
                        [$now->month, $now->year]
                    );
                } else {
                    if ($request->date_from) {
                        $query->whereDate(
                            DB::raw('COALESCE(receipt_date, DATE(created_at))'),
                            '>=',
                            $request->date_from
                        );
                    }
                    if ($request->date_to) {
                        $query->whereDate(
                            DB::raw('COALESCE(receipt_date, DATE(created_at))'),
                            '<=',
                            $request->date_to
                        );
                    }
                }
                if ($request->supplier_id) {
                    $query->where('supplier_id', $request->supplier_id);
                }
                if ($request->material_id) {
                    $query->where('material_id', $request->material_id);
                }
                return $query;
            };

            // ── Main dataset (all score-cards use this) ──────────────────
            $mainRows = $applyFilters(
                Receiving::with(['supplier', 'material'])
                    ->orderByRaw('COALESCE(receipt_date, DATE(created_at)) DESC')
            )->get();

            // ── Known categories ─────────────────────────────────────────
            $knownCategories = ['ULAB', 'ULAB PLATES / TERMINALS', 'DROSS', 'CHEMICAL / METALS', 'RML'];

            $resolveCategory = function ($r) use ($knownCategories) {
                $cat = $r->material->category
                    ?? $r->material->material_category
                    ?? null;
                return ($cat && in_array($cat, $knownCategories)) ? $cat : 'Others';
            };

            // ══════════════════════════════════════════════════════════════
            // 1. CATEGORY SCORECARD — rounded, filter-aware
            // ══════════════════════════════════════════════════════════════
            $byCategory = $mainRows
                ->groupBy(fn($r) => $resolveCategory($r))
                ->map(fn($group, $cat) => [
                    'category' => $cat,
                    'unit' => $group->first()->material->unit
                        ?? $group->first()->material->uom
                        ?? 'KG',
                    'total_qty' => (int) round($group->sum('received_qty')), // ← whole number
                    'record_count' => $group->count(),
                ])
                ->sortByDesc('total_qty')
                ->values();

            // ══════════════════════════════════════════════════════════════
            // 2. MATERIAL SCORECARD — rounded, filter-aware
            // ══════════════════════════════════════════════════════════════
            $byMaterial = $mainRows
                ->groupBy('material_id')
                ->map(fn($group) => [
                    'material_name' => $group->first()->material->material_name
                        ?? $group->first()->material->name
                        ?? 'Unknown',
                    'category' => $resolveCategory($group->first()),
                    'unit' => $group->first()->material->unit
                        ?? $group->first()->material->uom
                        ?? 'KG',
                    'total_qty' => (int) round($group->sum('received_qty')), // ← whole number
                    'record_count' => $group->count(),
                ])
                ->sortByDesc('total_qty')
                ->values();

            // ══════════════════════════════════════════════════════════════
            // 3. SUPPLIER WISE ACCUMULATION — rounded, filter-aware
            // ══════════════════════════════════════════════════════════════
            $supplierAccumulation = $mainRows
                ->groupBy(fn($r) => ($r->supplier_id ?? 0) . '_' . ($r->material_id ?? 0))
                ->map(fn($group) => [
                    'supplier_name' => $group->first()->supplier->supplier_name
                        ?? $group->first()->supplier->name
                        ?? 'Unknown',
                    'material_name' => $group->first()->material->material_name
                        ?? $group->first()->material->name
                        ?? '—',
                    'unit' => $group->first()->material->unit
                        ?? $group->first()->material->uom
                        ?? 'KG',
                    'total_qty' => (int) round($group->sum('received_qty')), // ← whole number
                ])
                ->sortByDesc('total_qty')
                ->values();

            // ══════════════════════════════════════════════════════════════
            // 4. LAST DAY INWARDS — from the same filtered dataset
            // ══════════════════════════════════════════════════════════════
            $lastDay = collect();
            $lastDayDate = '';

            if ($mainRows->isNotEmpty()) {
                $lastDate = $mainRows->map(
                    fn($r) => $r->receipt_date
                        ? Carbon::parse($r->receipt_date)->toDateString()
                        : $r->created_at?->toDateString()
                )->filter()->max();

                if ($lastDate) {
                    $lastDayDate = Carbon::parse($lastDate)->format('d M Y');

                    $lastDay = $mainRows
                        ->filter(fn($r) => (
                            ($r->receipt_date
                                ? Carbon::parse($r->receipt_date)->toDateString()
                                : $r->created_at?->toDateString()
                            ) === $lastDate
                        ))
                        ->sortByDesc('received_qty')
                        ->values()
                        ->map(fn($r) => [
                            'supplier_name' => $r->supplier->supplier_name ?? '—',
                            'material_name' => $r->material->material_name
                                ?? $r->material->name
                                ?? '—',
                            'received_qty' => (int) round($r->received_qty ?? 0), // ← whole number
                            'unit' => $r->material->unit
                                ?? $r->material->uom
                                ?? 'KG',
                            'section' => $resolveCategory($r),
                        ]);
                }
            }

            return response()->json([
                'status' => 'ok',
                'data' => [
                    'by_category' => $byCategory,
                    'by_material' => $byMaterial,
                    'supplier_accumulation' => $supplierAccumulation,
                    'last_day' => $lastDay,
                    'last_day_date' => $lastDayDate,
                    'period_label' => $periodLabel,
                    'month_label' => $monthLabel,
                ],
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Dashboard error', [
                'msg' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'data' => [
                    'by_category' => [],
                    'by_material' => [],
                    'supplier_accumulation' => [],
                    'last_day' => [],
                    'last_day_date' => '',
                    'period_label' => 'Error: ' . $e->getMessage(),
                    'month_label' => now()->format('F Y'),
                ],
            ], 200);
        }
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/reports/material-inward/filters
    // ─────────────────────────────────────────────────────────────
    public function materialInwardFilters()
    {
        $suppliers = Supplier::where('is_active', true)
            ->orderBy('supplier_name')
            ->get(['id', 'supplier_name']);

        $materials = Material::where('is_active', true)
            ->orderBy('material_name')
            ->get()
            ->map(fn($m) => [
                'id' => $m->id,
                'name' => $m->material_name ?? $m->name ?? '—',
                'unit' => $m->unit ?? $m->uom ?? 'KG',
                'category' => $m->category ?? $m->material_category ?? '—',
            ]);

        // Pull distinct, non-null categories directly from materials table
        $categories = Material::where('is_active', true)
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->filter()
            ->values();

        return response()->json([
            'status' => 'ok',
            'data' => compact('suppliers', 'materials', 'categories'),
        ]);
    }


    public function acidTestStatus(Request $request)
    {
        $allowedSorts = ['lot_number', 'supplier_name', 'vehicle_number', 'test_date'];
        $sortBy = in_array($request->sort_by, $allowedSorts) ? $request->sort_by : 'test_date';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        // ── 1. All submitted Receiving lots ──────────────────────────────────────
        $recvQuery = Receiving::with('supplier')
            ->where('status', 1)
            ->when(
                $request->filled('supplier_id'),
                fn($q) => $q->where('supplier_id', $request->supplier_id)
            )
            ->when(
                $request->filled('lot_no'),
                fn($q) => $q->where('lot_no', 'like', "%{$request->lot_no}%")
            )
            ->when(
                $request->filled('vehicle_no'),
                fn($q) => $q->where('vehicle_number', 'like', "%{$request->vehicle_no}%")
            );

        $allReceiving = $recvQuery->get();
        $recvLotNos = $allReceiving->pluck('lot_no')->filter()->unique();

        // ── 2. AcidTesting records keyed by lot_number ───────────────────────────
        $acidByLot = AcidTesting::with(['supplier', 'details' => fn($q) => $q->where('is_active', 1)])
            ->where('is_active', true)
            ->whereIn('lot_number', $recvLotNos->toArray())
            ->get()
            ->keyBy('lot_number');

        // AcidTesting records with NO matching Receiving row (manually entered)
        $acidOnly = AcidTesting::with(['supplier', 'details' => fn($q) => $q->where('is_active', 1)])
            ->where('is_active', true)
            ->whereNotIn('lot_number', $recvLotNos->toArray())
            ->when(
                $request->filled('supplier_id'),
                fn($q) => $q->where('supplier_id', $request->supplier_id)
            )
            ->when(
                $request->filled('lot_no'),
                fn($q) => $q->where('lot_number', 'like', "%{$request->lot_no}%")
            )
            ->when(
                $request->filled('vehicle_no'),
                fn($q) => $q->where('vehicle_number', 'like', "%{$request->vehicle_no}%")
            )
            ->get();

        // ── 3. Build unified row collection ──────────────────────────────────────
        $rows = collect();

        foreach ($allReceiving as $recv) {
            $at = $acidByLot->get($recv->lot_no);

            if (!$at) {
                // ── Not Started ──────────────────────────────────────────────────
                $rows->push([
                    'acid_test_id' => null,
                    'lot_number' => $recv->lot_no ?? '—',
                    'vehicle_number' => $recv->vehicle_number ?? '—',
                    'supplier_name' => $recv->supplier->supplier_name ?? '—',
                    'test_date' => '—',
                    'test_date_raw' => null,
                    'received_qty' => (float) ($recv->received_qty ?? 0),
                    'avg_pf_weight' => 0,
                    'pallet_count' => 0,
                    'test_status_key' => 0,
                    'test_status' => 'Not Started',
                ]);
            } elseif ((int) $at->status < 1) {
                // ── In Progress (draft) ──────────────────────────────────────────
                $rows->push([
                    'acid_test_id' => $at->id,
                    'lot_number' => $recv->lot_no ?? '—',
                    'vehicle_number' => $at->vehicle_number ?? $recv->vehicle_number ?? '—',
                    'supplier_name' => $at->supplier->supplier_name ?? $recv->supplier->supplier_name ?? '—',
                    'test_date' => $at->test_date ? \Carbon\Carbon::parse($at->test_date)->format('d/m/Y') : '—',
                    'test_date_raw' => $at->test_date,
                    'received_qty' => (float) ($at->received_qty ?? $recv->received_qty ?? 0),
                    'avg_pf_weight' => (float) ($at->avg_pallet_and_foreign_weight ?? 0),
                    'pallet_count' => $at->details->count(),
                    'test_status_key' => 1,
                    'test_status' => 'In Progress',
                ]);
            } else {
                // ── Testing Done (submitted) ─────────────────────────────────────
                $rows->push([
                    'acid_test_id' => $at->id,
                    'lot_number' => $recv->lot_no ?? '—',
                    'vehicle_number' => $at->vehicle_number ?? $recv->vehicle_number ?? '—',
                    'supplier_name' => $at->supplier->supplier_name ?? $recv->supplier->supplier_name ?? '—',
                    'test_date' => $at->test_date ? \Carbon\Carbon::parse($at->test_date)->format('d/m/Y') : '—',
                    'test_date_raw' => $at->test_date,
                    'received_qty' => (float) ($at->received_qty ?? $recv->received_qty ?? 0),
                    'avg_pf_weight' => (float) ($at->avg_pallet_and_foreign_weight ?? 0),
                    'pallet_count' => $at->details->count(),
                    'test_status_key' => 2,
                    'test_status' => 'Testing Done',
                ]);
            }
        }

        // Acid-only (no receiving record)
        foreach ($acidOnly as $at) {
            $key = (int) $at->status < 1 ? 1 : 2;
            $label = $key === 1 ? 'In Progress' : 'Testing Done';
            $rows->push([
                'acid_test_id' => $at->id,
                'lot_number' => $at->lot_number ?? '—',
                'vehicle_number' => $at->vehicle_number ?? '—',
                'supplier_name' => $at->supplier->supplier_name ?? '—',
                'test_date' => $at->test_date ? \Carbon\Carbon::parse($at->test_date)->format('d/m/Y') : '—',
                'test_date_raw' => $at->test_date,
                'received_qty' => (float) ($at->received_qty ?? 0),
                'avg_pf_weight' => (float) ($at->avg_pallet_and_foreign_weight ?? 0),
                'pallet_count' => $at->details->count(),
                'test_status_key' => $key,
                'test_status' => $label,
            ]);
        }

        // ── 4. Status filter ─────────────────────────────────────────────────────
        if ($request->filled('test_status')) {
            $ts = (int) $request->test_status;
            $rows = $rows->filter(fn($r) => $r['test_status_key'] === $ts)->values();
        }

        // ── 5. Date range filter (works on raw date) ─────────────────────────────
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $rows = $rows->filter(function ($r) use ($request) {
                $raw = $r['test_date_raw'];
                if (!$raw)
                    return false;
                $d = \Carbon\Carbon::parse($raw)->toDateString();
                if ($request->filled('date_from') && $d < $request->date_from)
                    return false;
                if ($request->filled('date_to') && $d > $request->date_to)
                    return false;
                return true;
            })->values();
        }

        // ── 6. Sort ───────────────────────────────────────────────────────────────
        $rows = $sortDir === 'asc'
            ? $rows->sortBy($sortBy, SORT_NATURAL | SORT_FLAG_CASE)->values()
            : $rows->sortByDesc($sortBy, SORT_NATURAL | SORT_FLAG_CASE)->values();

        // ── 7. Manual pagination ─────────────────────────────────────────────────
        $total = $rows->count();
        $currentPage = max(1, (int) ($request->page ?? 1));
        $offset = ($currentPage - 1) * $perPage;
        $pageRows = $rows->slice($offset, $perPage)->values();
        $lastPage = max(1, (int) ceil($total / $perPage));

        return response()->json([
            'status' => 'ok',
            'data' => $pageRows,
            'meta' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $currentPage,
                'last_page' => $lastPage,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────────

    public function acidTestStatusFilters()
    {
        $recvSupIds = Receiving::where('status', 1)->pluck('supplier_id')->filter()->unique();
        $acidSupIds = AcidTesting::where('is_active', true)->pluck('supplier_id')->filter()->unique();

        $suppliers = Supplier::whereIn('id', $recvSupIds->merge($acidSupIds)->unique())
            ->orderBy('supplier_name')
            ->get(['id', 'supplier_name']);

        return response()->json([
            'status' => 'ok',
            'data' => compact('suppliers'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────────

    public function acidTestStatusDetail($id)
    {
        $test = AcidTesting::where('is_active', 1)
            ->with([
                'details' => fn($q) => $q->where('is_active', 1),
                'supplier',
                'createdBy',
            ])
            ->findOrFail($id);

        if ((int) $test->status < 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Details are only available for submitted records.',
            ], 422);
        }

        $company = \App\Models\Company::first();
        $details = $test->details ?? collect();
        $avgPF = (float) ($test->avg_pallet_and_foreign_weight ?? 0);

        $totalGross = $details->sum('gross_weight');
        $totalNet = $details->sum('net_weight');
        $totalAvgPF = $avgPF * max($details->count(), 1);

        $acidRows = $details->filter(fn($d) => ($d->initial_weight ?? 0) > 0)->values();
        $totalInitial = $acidRows->sum('initial_weight');
        $totalDrained = $acidRows->sum('drained_weight');
        $totalWtDiff = $acidRows->sum('weight_difference');
        $netAvgAcid = $totalInitial > 0
            ? round(($totalWtDiff / $totalInitial) * 100, 2)
            : 0;

        return response()->json([
            'status' => 'ok',
            'data' => [
                'test' => [
                    'id' => $test->id,
                    'lot_number' => $test->lot_number,
                    'test_date' => $test->test_date
                        ? \Carbon\Carbon::parse($test->test_date)->format('d/m/Y') : '—',
                    'supplier_name' => $test->supplier->supplier_name ?? '—',
                    'vehicle_number' => $test->vehicle_number ?? '—',
                    'invoice_qty' => (float) ($test->invoice_qty ?? 0),
                    'received_qty' => (float) ($test->received_qty ?? 0),
                    'foreign_material_weight' => (float) ($test->foreign_material_weight ?? 0),
                    'avg_pallet_weight' => (float) ($test->avg_pallet_weight ?? 0),
                    'avg_pallet_and_foreign_weight' => $avgPF,
                    'created_by_name' => optional($test->createdBy)->name ?? '—',
                ],
                'company' => [
                    'company_name' => $company->company_name ?? '',
                    'legal_name' => $company->legal_name ?? $company->company_name ?? '',
                    'plot_number' => $company->plot_number ?? '',
                    'zone' => $company->zone ?? '',
                    'city' => $company->city ?? '',
                    'country' => $company->country ?? '',
                    'contact_phone' => $company->contact_phone ?? '',
                    'contact_email' => $company->contact_email ?? '',
                    'logo_path' => $company->logo_path ?? '',
                    'document_prefix' => $company->document_prefix ?? 'DBR',
                ],
                'pallets' => $details->values()->map(fn($d, $i) => [
                    'sr' => $i + 1,
                    'pallet_no' => $d->pallet_no,
                    'gross_weight' => (float) ($d->gross_weight ?? 0),
                    'net_weight' => (float) ($d->net_weight ?? 0),
                    'avg_pf' => $avgPF,
                    'remarks' => $d->remarks ?? '',
                ]),
                'acid_rows' => $acidRows->map(fn($d, $j) => [
                    'sr' => $j + 1,
                    'pallet_no' => $d->pallet_no,
                    'initial_weight' => (float) ($d->initial_weight ?? 0),
                    'drained_weight' => (float) ($d->drained_weight ?? 0),
                    'weight_difference' => (float) ($d->weight_difference
                        ?? max(0, ($d->initial_weight ?? 0) - ($d->drained_weight ?? 0))),
                    'avg_acid_pct' => (float) ($d->avg_acid_pct ?? 0),
                    'ulab_type' => $d->ulab_type ?? '—',
                    'remarks' => $d->remarks ?? '',
                ])->values(),
                'totals' => [
                    'gross' => $totalGross,
                    'net' => $totalNet,
                    'avg_pf_total' => $totalAvgPF,
                    'initial' => $totalInitial,
                    'drained' => $totalDrained,
                    'wt_diff' => $totalWtDiff,
                    'net_avg_acid' => $netAvgAcid,
                ],
            ],
        ]);
    }

    public function bbsuFilters(Request $request)
    {
        // Existing categories
        $categories = DB::table('bbsu_batches')
            ->where('is_active', 1)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        // NEW: build available months list from actual data
        // Returns [{value:'2026-04', label:'April 2026'}, ...]
        $months = DB::table('bbsu_batches')
            ->where('is_active', 1)
            ->whereNotNull('doc_date')
            ->selectRaw("DATE_FORMAT(doc_date, '%Y-%m') as ym,
                          MAX(doc_date) as sample_date")
            ->groupBy(DB::raw("DATE_FORMAT(doc_date, '%Y-%m')"))
            ->orderByDesc('ym')
            ->get()
            ->map(fn($r) => [
                'value' => $r->ym,   // '2026-04'
                'label' => Carbon::parse($r->sample_date)->format('F Y'), // 'April 2026'
            ]);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'categories' => $categories,
                'available_months' => $months,
            ],
        ]);
    }

    public function bbsuDashboard(Request $request)
    {
        try {
            $now = Carbon::now();

            $selectedYear = (int) ($request->input('year', $now->year));
            $selectedMonth = (int) ($request->input('month', $now->month));

            $selectedDate = Carbon::createFromDate($selectedYear, $selectedMonth, 1);
            $prevMonthDate = $selectedDate->copy()->subMonth();
            $prevMonth = $prevMonthDate->month;
            $prevMonthYear = $prevMonthDate->year;

            $inputBase = fn() => DB::table('bbsu_input_details as bi')
                ->join('bbsu_batches as bb', 'bb.id', '=', 'bi.bbsu_batch_id')
                ->where('bb.is_active', 1)
                ->where('bi.is_active', 1);

            $lastMonthTotal = $inputBase()
                ->whereMonth('bb.doc_date', $prevMonth)
                ->whereYear('bb.doc_date', $prevMonthYear)
                ->sum('bi.quantity');

            $lastMonthByCategory = $inputBase()
                ->whereMonth('bb.doc_date', $prevMonth)
                ->whereYear('bb.doc_date', $prevMonthYear)
                ->select('bb.category', DB::raw('SUM(bi.quantity) as total_qty'), DB::raw('COUNT(DISTINCT bb.id) as batch_count'))
                ->groupBy('bb.category')->orderByDesc('total_qty')->get();

            $currentMonthTotal = $inputBase()
                ->whereMonth('bb.doc_date', $selectedMonth)
                ->whereYear('bb.doc_date', $selectedYear)
                ->sum('bi.quantity');

            $currentMonthByCategory = $inputBase()
                ->whereMonth('bb.doc_date', $selectedMonth)
                ->whereYear('bb.doc_date', $selectedYear)
                ->select('bb.category', DB::raw('SUM(bi.quantity) as total_qty'), DB::raw('COUNT(DISTINCT bb.id) as batch_count'))
                ->groupBy('bb.category')->orderByDesc('total_qty')->get();

            $yearTotal = $inputBase()
                ->whereYear('bb.doc_date', $selectedYear)
                ->sum('bi.quantity');

            // ── 2. AVG HR / MT (BBSU category only, no bi join to avoid row-multiplication) ──
            $batchHours = DB::table('bbsu_batches')
                ->where('is_active', 1)
                ->where('category', 'BBSU')
                ->whereMonth('doc_date', $selectedMonth)
                ->whereYear('doc_date', $selectedYear)
                ->whereNotNull('start_time')
                ->whereNotNull('end_time')
                ->selectRaw('SUM(TIMESTAMPDIFF(SECOND, start_time, end_time)) as total_seconds')
                ->value('total_seconds');

            $batchInputKg = DB::table('bbsu_input_details as bi')
                ->join('bbsu_batches as bb', 'bb.id', '=', 'bi.bbsu_batch_id')
                ->where('bb.is_active', 1)
                ->where('bb.category', 'BBSU')
                ->where('bi.is_active', 1)
                ->whereMonth('bb.doc_date', $selectedMonth)
                ->whereYear('bb.doc_date', $selectedYear)
                ->sum('bi.quantity');

            $totalHours = ($batchHours ?? 0) / 3600;
            $totalInputMT = $batchInputKg / 1000;
            $avgHrPerMT = ($totalInputMT > 0 && $totalHours > 0)
                ? round($totalHours / $totalInputMT, 4) : 0;

            // ── 3. WEIGHTED AVG ACID % ────────────────────────────────
            $batchData = DB::table('bbsu_batches as bb')
                ->leftJoin('bbsu_input_details as bi', fn($j) =>
                    $j->on('bi.bbsu_batch_id', '=', 'bb.id')->where('bi.is_active', 1))
                ->where('bb.is_active', 1)
                ->where('bb.category', 'BBSU')
                ->whereMonth('bb.doc_date', $selectedMonth)
                ->whereYear('bb.doc_date', $selectedYear)
                ->select(
                    'bb.id',
                    DB::raw('SUM(bi.quantity) as total_qty'),
                    DB::raw('SUM(bi.quantity * bi.acid_percentage) / NULLIF(SUM(bi.quantity), 0) as avg_acid_pct')
                )
                ->groupBy('bb.id')->get();

            $acidNumerator = $batchData->sum(fn($r) => $r->total_qty * $r->avg_acid_pct);
            $totalQty = $batchData->sum('total_qty');
            $avgAcidPct = ($totalQty > 0) ? round($acidNumerator / $totalQty, 4) : 0;

            // ── 4. OUTPUT MATERIAL TOTALS ─────────────────────────────
            $outputMaterials = DB::table('bbsu_output_materials as bo')
                ->join('bbsu_batches as bb', 'bb.id', '=', 'bo.bbsu_batch_id')
                ->leftJoin('materials as m', 'm.material_code', '=', 'bo.material_code')
                ->whereMonth('bb.doc_date', $selectedMonth)
                ->whereYear('bb.doc_date', $selectedYear)
                ->where('bb.is_active', 1)->where('bo.is_active', 1)
                ->select(
                    'bo.material_code',
                    DB::raw("COALESCE(NULLIF(TRIM(m.secondary_name),''),NULLIF(TRIM(m.material_name),''),bo.material_code) as material_display_name"),
                    DB::raw('SUM(bo.qty) as total_qty')
                )
                ->groupBy('bo.material_code', 'm.secondary_name', 'm.material_name')
                ->orderBy('bo.material_code')->get()
                ->map(fn($r) => [
                    'material_code' => $r->material_code,
                    'material_name' => $r->material_display_name,
                    'total_qty' => round((float) $r->total_qty, 3),
                ]);

            // ── 5. LAST DAY BATCHES (within selected month) ───────────
            $lastDocDate = DB::table('bbsu_batches')
                ->where('is_active', 1)
                ->whereMonth('doc_date', $selectedMonth)
                ->whereYear('doc_date', $selectedYear)
                ->max('doc_date');

            $lastDayBatches = collect();
            $lastDayDate = '';

            if ($lastDocDate) {
                $lastDayDate = Carbon::parse($lastDocDate)->format('d M Y');
                $lastDayBatches = DB::table('bbsu_batches as bb')
                    ->leftJoin('bbsu_input_details as bi', fn($j) =>
                        $j->on('bi.bbsu_batch_id', '=', 'bb.id')->where('bi.is_active', 1))
                    ->where('bb.doc_date', $lastDocDate)->where('bb.is_active', 1)
                    ->select(
                        'bb.batch_no',
                        'bb.category',
                        'bb.start_time',
                        'bb.end_time',
                        'bb.status',
                        DB::raw('SUM(bi.quantity) as total_input'),
                        DB::raw('SUM(bi.quantity * bi.acid_percentage) / NULLIF(SUM(bi.quantity),0) as avg_acid'),
                        DB::raw('ROUND(TIMESTAMPDIFF(SECOND, bb.start_time, bb.end_time) / 3600, 3) as total_hrs')
                    )
                    ->groupBy('bb.id', 'bb.batch_no', 'bb.category', 'bb.start_time', 'bb.end_time', 'bb.status')
                    ->orderBy('bb.start_time')->get();
            }

            $monthLabel = $selectedDate->format('F Y');
            $lastMonthLabel = $prevMonthDate->format('F Y');

            return response()->json([
                'status' => 'ok',
                'data' => [
                    'selected_month' => $selectedMonth,
                    'selected_year' => $selectedYear,
                    'last_month_total' => round($lastMonthTotal, 2),
                    'last_month_label' => $lastMonthLabel,
                    'last_month_by_category' => $lastMonthByCategory,
                    'current_month_total' => round($currentMonthTotal, 2),
                    'current_month_by_category' => $currentMonthByCategory,
                    'year_total' => round($yearTotal, 2),
                    'avg_hr_per_mt' => $avgHrPerMT,
                    'avg_acid_pct' => $avgAcidPct,
                    'output_materials' => $outputMaterials,
                    'last_day_batches' => $lastDayBatches,
                    'last_day_date' => $lastDayDate,
                    'month_label' => $monthLabel,
                ],
            ]);

        } catch (\Throwable $e) {
            \Log::error('BBSU Dashboard error', ['msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'data' => [
                    'last_month_total' => 0,
                    'last_month_by_category' => [],
                    'current_month_total' => 0,
                    'current_month_by_category' => [],
                    'year_total' => 0,
                    'avg_hr_per_mt' => 0,
                    'avg_acid_pct' => 0,
                    'output_materials' => [],
                    'last_day_batches' => [],
                    'last_day_date' => '',
                    'month_label' => now()->format('F Y'),
                ]
            ], 200);
        }
    }

    public function bbsuChart(Request $request)
    {
        $mode = $request->input('mode', 'weekly');
        $months = min((int) $request->input('months', 1), 3);
        $now = Carbon::now();

        $selectedYear = (int) ($request->input('year', $now->year));
        $selectedMonth = (int) ($request->input('month', $now->month));
        $selectedDate = Carbon::createFromDate($selectedYear, $selectedMonth, 1);

        $datasets = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $target = $selectedDate->copy()->subMonths($i);
            $monthStart = $target->copy()->startOfMonth();
            $monthEnd = $target->copy()->endOfMonth();
            $label = $target->format('M Y');

            if ($mode === 'weekly') {
                $buckets = [];
                $cur = $monthStart->copy();
                $wk = 1;
                while ($cur->lte($monthEnd)) {
                    $wEnd = $cur->copy()->endOfWeek()->min($monthEnd);
                    $qty = DB::table('bbsu_input_details as bi')
                        ->join('bbsu_batches as bb', 'bb.id', '=', 'bi.bbsu_batch_id')
                        ->whereBetween('bb.doc_date', [$cur->toDateString(), $wEnd->toDateString()])
                        ->where('bb.is_active', 1)->where('bi.is_active', 1)->sum('bi.quantity');
                    $buckets["Week $wk"] = round($qty, 2);
                    $cur = $wEnd->copy()->addDay();
                    $wk++;
                }
                $datasets[] = ['label' => $label, 'data' => $buckets];
            } else {
                $buckets = [];
                $cur = $monthStart->copy();
                while ($cur->lte($monthEnd)) {
                    $qty = DB::table('bbsu_input_details as bi')
                        ->join('bbsu_batches as bb', 'bb.id', '=', 'bi.bbsu_batch_id')
                        ->where('bb.doc_date', $cur->toDateString())
                        ->where('bb.is_active', 1)->where('bi.is_active', 1)->sum('bi.quantity');
                    $buckets[$cur->format('d')] = round($qty, 2);
                    $cur->addDay();
                }
                $datasets[] = ['label' => $label, 'data' => $buckets];
            }
        }

        $daysInMonth = $selectedDate->copy()->daysInMonth;

        // ── Hrs/MT: Step 1 — batch duration per day (bbsu_batches only, BBSU category) ──
        $hoursPerDay = DB::table('bbsu_batches')
            ->where('is_active', 1)
            ->where('category', 'BBSU')
            ->whereMonth('doc_date', $selectedMonth)
            ->whereYear('doc_date', $selectedYear)
            ->whereNotNull('start_time')
            ->whereNotNull('end_time')
            ->selectRaw('DAY(doc_date) as day, SUM(TIMESTAMPDIFF(SECOND, start_time, end_time)) as total_seconds')
            ->groupBy(DB::raw('DAY(doc_date)'))
            ->get()->keyBy('day');

        // ── Hrs/MT: Step 2 — input qty per day (BBSU category only) ──
        $inputPerDay = DB::table('bbsu_input_details as bi')
            ->join('bbsu_batches as bb', 'bb.id', '=', 'bi.bbsu_batch_id')
            ->where('bb.is_active', 1)
            ->where('bb.category', 'BBSU')
            ->where('bi.is_active', 1)
            ->whereMonth('bb.doc_date', $selectedMonth)
            ->whereYear('bb.doc_date', $selectedYear)
            ->selectRaw('DAY(bb.doc_date) as day, SUM(bi.quantity) as total_qty')
            ->groupBy(DB::raw('DAY(bb.doc_date)'))
            ->get()->keyBy('day');

        // ── Hrs/MT: Step 3 — compute Hrs/MT = total_hrs / (input_kg / 1000) ──
        $rawHours = collect();
        foreach ($hoursPerDay as $day => $row) {
            $hrs = ($row->total_seconds ?? 0) / 3600;
            $inputMT = ($inputPerDay->get($day)?->total_qty ?? 0) / 1000;
            $rawHours->put($day, (object) [
                'avg_hrs' => ($inputMT > 0 && $hrs > 0) ? round($hrs / $inputMT, 4) : 0,
            ]);
        }

        // Build full-month array (zero-fill days with no data)
        $avgHoursPerDay = collect(range(1, $daysInMonth))->map(fn($d) => [
            'day' => $d,
            'avg_hrs' => $rawHours->get($d)?->avg_hrs ?? 0,
        ]);

        // ── PWR/MT: Step 1 — sum total_power_consumption per day ──
        // Join only bbsu_power_consumption — NO bbsu_input_details join here
        // (joining both tables in one query inflates both sums via row multiplication)
        $pwrPerDayRaw = DB::table('bbsu_batches as bb')
            ->join('bbsu_power_consumption as bp', fn($j) =>
                $j->on('bp.bbsu_batch_id', '=', 'bb.id')->where('bp.is_active', 1))
            ->where('bb.is_active', 1)
            ->where('bb.category', 'BBSU')
            ->whereMonth('bb.doc_date', $selectedMonth)
            ->whereYear('bb.doc_date', $selectedYear)
            ->selectRaw('DAY(bb.doc_date) as day, SUM(bp.total_power_consumption) as total_pwr')
            ->groupBy(DB::raw('DAY(bb.doc_date)'))
            ->get()->keyBy('day');

        // ── PWR/MT: Step 2 — compute PWR/MT = total_power_consumption / (input_kg / 1000) ──
        // Reuses $inputPerDay (BBSU category, same month) already built above
        $rawPwr = collect();
        foreach ($pwrPerDayRaw as $day => $row) {
            $pwr = (float) ($row->total_pwr ?? 0);
            $inputMT = ($inputPerDay->get($day)?->total_qty ?? 0) / 1000;
            $rawPwr->put($day, (object) [
                'pwr_per_mt' => ($inputMT > 0 && $pwr > 0) ? round($pwr / $inputMT, 4) : 0,
            ]);
        }

        // ── PWR/MT: Step 3 — build full-month array (zero-fill days with no data) ──
        $pwrPerDay = collect(range(1, $daysInMonth))->map(fn($d) => [
            'day' => $d,
            'pwr_per_mt' => $rawPwr->get($d)?->pwr_per_mt ?? 0,
        ]);

        return response()->json([
            'status' => 'ok',
            'mode' => $mode,
            'datasets' => $datasets,
            'avg_hours_per_day' => $avgHoursPerDay,
            'pwr_per_day' => $pwrPerDay,
        ]);
    }

    public function bbsuReport(Request $request)
    {
        $allowedSorts = ['doc_date', 'batch_no', 'category', 'start_time', 'end_time', 'total_input_qty', 'avg_acid_pct', 'total_power_hrs'];
        $sortBy = in_array($request->sort_by, $allowedSorts) ? $request->sort_by : 'doc_date';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        $query = DB::table('bbsu_batches as bb')
            ->leftJoin('bbsu_input_details as bi', function ($j) {
                $j->on('bi.bbsu_batch_id', '=', 'bb.id')->where('bi.is_active', 1);
            })
            ->leftJoin('bbsu_power_consumption as bp', function ($j) {
                $j->on('bp.bbsu_batch_id', '=', 'bb.id')->where('bp.is_active', 1);
            })
            ->where('bb.is_active', 1)
            ->select(
                'bb.id',
                'bb.batch_no',
                'bb.doc_date',
                'bb.category',
                'bb.period',
                'bb.start_time',
                'bb.end_time',
                'bb.status',
                DB::raw('SUM(bi.quantity)                as total_input_qty'),
                DB::raw('AVG(bi.acid_percentage)         as avg_acid_pct'),
                DB::raw('MAX(bp.initial_power)           as initial_power'),
                DB::raw('MAX(bp.final_power)             as final_power'),
                DB::raw('MAX(bp.total_power_consumption) as total_power_hrs')
            )
            ->groupBy('bb.id', 'bb.batch_no', 'bb.doc_date', 'bb.category', 'bb.period', 'bb.start_time', 'bb.end_time', 'bb.status');

        if ($request->filled('date_from'))
            $query->whereDate('bb.doc_date', '>=', $request->date_from);
        if ($request->filled('date_to'))
            $query->whereDate('bb.doc_date', '<=', $request->date_to);
        if ($request->filled('category'))
            $query->where('bb.category', $request->category);
        if ($request->filled('batch_no'))
            $query->where('bb.batch_no', 'like', '%' . $request->batch_no . '%');
        if ($request->filled('period'))
            $query->where('bb.period', 'like', '%' . $request->period . '%');
        if ($request->filled('status'))
            $query->where('bb.status', $request->status);

        $nativeSorts = ['doc_date', 'batch_no', 'category', 'start_time', 'end_time'];
        if (in_array($sortBy, $nativeSorts)) {
            $query->orderBy('bb.' . $sortBy, $sortDir);
        } else {
            $query->orderBy($sortBy, $sortDir);
        }

        $paginated = $query->paginate($perPage);
        $batchIds = collect($paginated->items())->pluck('id')->toArray();

        $outputMatsRaw = DB::table('bbsu_output_materials as bo')
            ->leftJoin('materials as m', 'm.material_code', '=', 'bo.material_code')
            ->whereIn('bo.bbsu_batch_id', $batchIds)
            ->where('bo.is_active', 1)
            ->select(
                'bo.bbsu_batch_id',
                'bo.material_code',
                DB::raw("COALESCE(
                    NULLIF(TRIM(m.secondary_name), ''),
                    NULLIF(TRIM(m.material_name), ''),
                    bo.material_code
                ) as material_name"),
                'bo.qty',
                'bo.yield_pct'
            )
            ->get()
            ->groupBy('bbsu_batch_id');

        $statusMap = [0 => 'Draft', 1 => 'Submitted', 2 => 'Submitted', 3 => 'Completed', 4 => 'Cancelled'];

        $rows = collect($paginated->items())->map(function ($r) use ($outputMatsRaw, $statusMap) {
            return [
                'id' => $r->id,
                'batch_no' => $r->batch_no,
                'doc_date' => $r->doc_date
                    ? Carbon::parse($r->doc_date)->format('d/m/Y') : '—',
                'doc_date_raw' => $r->doc_date,
                'category' => $r->category ?? '—',
                'start_time' => $r->start_time
                    ? Carbon::parse($r->start_time)->format('H:i') : '—',
                'end_time' => $r->end_time
                    ? Carbon::parse($r->end_time)->format('H:i') : '—',
                'status' => (int) ($r->status ?? 0),
                'status_label' => $statusMap[$r->status] ?? '—',
                'total_input_qty' => round((float) ($r->total_input_qty ?? 0), 3),
                'avg_acid_pct' => round((float) ($r->avg_acid_pct ?? 0), 2),
                'initial_power' => round((float) ($r->initial_power ?? 0), 3),
                'final_power' => round((float) ($r->final_power ?? 0), 3),
                'total_power_hrs' => round((float) ($r->total_power_hrs ?? 0), 3),
                'output_materials' => ($outputMatsRaw[$r->id] ?? collect())->map(fn($m) => [
                    'material_code' => $m->material_code,
                    'material_name' => $m->material_name,
                    'qty' => round((float) $m->qty, 3),
                    'yield_pct' => round((float) $m->yield_pct, 2),
                ])->values(),
            ];
        });

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    public function bbsuDrilldown(Request $request)
    {
        $date = $request->input('date');
        if (!$date) {
            return response()->json(['status' => 'error', 'message' => 'Date required'], 422);
        }

        $batches = DB::table('bbsu_batches as bb')
            ->leftJoin('bbsu_input_details as bi', 'bi.bbsu_batch_id', '=', 'bb.id')
            ->leftJoin('bbsu_power_consumption as bp', 'bp.bbsu_batch_id', '=', 'bb.id')
            ->where('bb.doc_date', $date)
            ->where('bb.is_active', 1)
            ->select(
                'bb.id',
                'bb.batch_no',
                'bb.category',
                'bb.period',
                'bb.start_time',
                'bb.end_time',
                DB::raw('SUM(bi.quantity)                as total_input'),
                DB::raw('AVG(bi.acid_percentage)         as avg_acid'),
                DB::raw('MAX(bp.total_power_consumption) as total_hrs')
            )
            ->groupBy('bb.id', 'bb.batch_no', 'bb.category', 'bb.start_time', 'bb.end_time')
            ->orderBy('bb.start_time')
            ->get();

        $batchIds = $batches->pluck('id')->toArray();
        $outputMats = DB::table('bbsu_output_materials')
            ->whereIn('bbsu_batch_id', $batchIds)
            ->where('is_active', 1)
            ->select('bbsu_batch_id', 'material_code', 'qty', 'yield_pct')
            ->get()
            ->groupBy('bbsu_batch_id');

        foreach ($batches as $batch) {
            $batch->start_time = $batch->start_time
                ? Carbon::parse($batch->start_time)->format('H:i') : '—';
            $batch->end_time = $batch->end_time
                ? Carbon::parse($batch->end_time)->format('H:i') : '—';
            $batch->total_input = round((float) ($batch->total_input ?? 0), 3);
            $batch->avg_acid = round((float) ($batch->avg_acid ?? 0), 2);
            $batch->total_hrs = round((float) ($batch->total_hrs ?? 0), 3);
            $batch->output_materials = ($outputMats[$batch->id] ?? collect())->values();
        }

        return response()->json([
            'status' => 'ok',
            'date' => Carbon::parse($date)->format('d M Y'),
            'batches' => $batches,
        ]);
    }

    // ════════════════════════════════════════════════════════════
    // FILTERS  GET /api/reports/smelting/filters
    // ════════════════════════════════════════════════════════════
    public function smeltingReportFilters(): \Illuminate\Http\JsonResponse
    {
        $rotaries = \App\Models\SmeltingBatch::where('is_active', 1)
            ->distinct()->orderBy('rotary_no')->pluck('rotary_no');

        $months = \App\Models\SmeltingBatch::where('is_active', 1)
            ->whereNotNull('date')
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, MAX(date) as sample_date")
            ->groupBy(\DB::raw("DATE_FORMAT(date, '%Y-%m')"))
            ->orderByDesc('ym')
            ->get()
            ->map(fn($r) => [
                'value' => $r->ym,
                'label' => \Carbon\Carbon::parse($r->sample_date)->format('F Y'),
                'month' => (int) \Carbon\Carbon::parse($r->sample_date)->format('m'),
                'year' => (int) \Carbon\Carbon::parse($r->sample_date)->format('Y'),
            ]);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'rotaries' => $rotaries,
                'available_months' => $months,
            ],
        ]);
    }

    // ════════════════════════════════════════════════════════════
    // DASHBOARD  GET /api/reports/smelting/dashboard
    //            ?month=4&year=2026
    // ════════════════════════════════════════════════════════════
    public function smeltingDashboard(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $now = \Carbon\Carbon::now();

            $selYear = (int) ($request->input('year', $now->year));
            $selMonth = (int) ($request->input('month', $now->month));

            $selDate = \Carbon\Carbon::createFromDate($selYear, $selMonth, 1)->startOfMonth();
            $curStart = $selDate->copy()->toDateString();
            $curEnd = $selDate->copy()->endOfMonth()->toDateString();

            $prevDate = $selDate->copy()->subMonth();
            $prevStart = $prevDate->copy()->startOfMonth()->toDateString();
            $prevEnd = $prevDate->copy()->endOfMonth()->toDateString();

            $yearStart = \Carbon\Carbon::createFromDate($selYear, 1, 1)->toDateString();
            $yearEnd = $curEnd;

            $outBetween = fn($f, $t) => round(
                \App\Models\SmeltingBatch::where('is_active', 1)->whereBetween('date', [$f, $t])->sum('output_qty'),
                3
            );

            $currentMonthTotal = $outBetween($curStart, $curEnd);
            $previousMonthTotal = $outBetween($prevStart, $prevEnd);
            $yearTotal = $outBetween($yearStart, $yearEnd);

            // Day-wise comparison (3 months)
            $dayWise = [];
            for ($i = 0; $i <= 2; $i++) {
                $m = \Carbon\Carbon::createFromDate($selYear, $selMonth, 1)->subMonths($i);
                $from = $m->copy()->startOfMonth()->toDateString();
                $to = $m->copy()->endOfMonth()->toDateString();

                $rows = \App\Models\SmeltingBatch::where('is_active', 1)
                    ->whereBetween('date', [$from, $to])
                    ->select(\DB::raw('DAY(date) as day'), \DB::raw('SUM(output_qty) as total_qty'))
                    ->groupBy(\DB::raw('DAY(date)'))
                    ->orderBy(\DB::raw('DAY(date)'))
                    ->get()->keyBy('day');

                $daysIn = $m->copy()->endOfMonth()->day;
                $daily = [];
                for ($d = 1; $d <= $daysIn; $d++) {
                    $daily[] = ['day' => $d, 'label' => 'D' . $d, 'qty' => round($rows->get($d)?->total_qty ?? 0, 3)];
                }
                $dayWise[] = [
                    'key' => 'month_' . $i,
                    'label' => $m->format('M Y'),
                    'month' => $m->month,
                    'year' => $m->year,
                    'data' => $daily,
                    'total' => round(collect($daily)->sum('qty'), 3),
                ];
            }

            // Yield data
            $yieldData = $this->smeltingYieldComparison($curStart, $curEnd);
            $yieldMonths = [];
            for ($i = 0; $i <= 5; $i++) {
                $m = \Carbon\Carbon::createFromDate($selYear, $selMonth, 1)->subMonths($i);
                $yieldMonths[] = [
                    'label' => $m->format('F Y'),
                    'from' => $m->copy()->startOfMonth()->toDateString(),
                    'to' => $m->copy()->endOfMonth()->toDateString(),
                ];
            }

            $avgHrsCur = $this->smeltingAvgHrs($curStart, $curEnd);
            $avgHrsPrev = $this->smeltingAvgHrs($prevStart, $prevEnd);
            $avgLpgCur = $this->smeltingAvgConsPerUnit('lpg', $curStart, $curEnd);
            $avgLpgPrev = $this->smeltingAvgConsPerUnit('lpg', $prevStart, $prevEnd);
            $avgO2Cur = $this->smeltingAvgConsPerUnit('o2', $curStart, $curEnd);
            $avgO2Prev = $this->smeltingAvgConsPerUnit('o2', $prevStart, $prevEnd);

            $trendBase = \Carbon\Carbon::createFromDate($selYear, $selMonth, 1);
            $lpgTrend = $this->smeltingMonthlyTrend('lpg', $trendBase, 6);
            $o2Trend = $this->smeltingMonthlyTrend('o2', $trendBase, 6);

            $tempData = $this->smeltingTempGraph($curStart, $curEnd);

            $rotaryBreakdown = \App\Models\SmeltingBatch::where('is_active', 1)
                ->whereBetween('date', [$curStart, $curEnd])
                ->select('rotary_no', \DB::raw('SUM(output_qty) as total_qty'), \DB::raw('COUNT(*) as batch_count'))
                ->groupBy('rotary_no')
                ->get();

            return response()->json([
                'status' => 'ok',
                'data' => [
                    'selected_month' => $selMonth,
                    'selected_year' => $selYear,
                    'current_month_total' => $currentMonthTotal,
                    'previous_month_total' => $previousMonthTotal,
                    'year_total' => $yearTotal,
                    'day_wise' => $dayWise,
                    'yield_data' => $yieldData,
                    'yield_months' => $yieldMonths,
                    'avg_hrs_cur' => $avgHrsCur,
                    'avg_hrs_prev' => $avgHrsPrev,
                    'avg_lpg_cur' => $avgLpgCur,
                    'avg_lpg_prev' => $avgLpgPrev,
                    'avg_o2_cur' => $avgO2Cur,
                    'avg_o2_prev' => $avgO2Prev,
                    'lpg_trend' => $lpgTrend,
                    'o2_trend' => $o2Trend,
                    'temp_data' => $tempData,
                    'rotary_breakdown' => $rotaryBreakdown,
                    'month_label' => $selDate->format('F Y'),
                    'prev_label' => $prevDate->format('F Y'),
                    'year_label' => (string) $selYear,
                ],
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Smelting Dashboard error', [
                'msg' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // ════════════════════════════════════════════════════════════
    // YIELD DRILLDOWN  GET /api/reports/smelting/yield
    // ════════════════════════════════════════════════════════════
    public function smeltingYieldDrilldown(Request $request): \Illuminate\Http\JsonResponse
    {
        $from = $request->from ?? \Carbon\Carbon::now()->startOfMonth()->toDateString();
        $to = $request->to ?? \Carbon\Carbon::now()->endOfMonth()->toDateString();
        return response()->json(['status' => 'ok', 'data' => $this->smeltingYieldComparison($from, $to)]);
    }

    // ════════════════════════════════════════════════════════════
    // REPORT  GET /api/reports/smelting/report
    // ════════════════════════════════════════════════════════════
    public function smeltingReport(Request $request): \Illuminate\Http\JsonResponse
    {
        $sortBy = in_array(
            $request->sort_by,
            ['date', 'batch_no', 'charge_no', 'rotary_no', 'output_qty', 'lpg_consumption', 'o2_consumption']
        ) ? $request->sort_by : 'date';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        $query = \App\Models\SmeltingBatch::with([
            'rawMaterials',
            'fluxChemicals',
            'processDetails',
            'temperatureRecords',
            'outputBlocks',
            'createdBy:id,name,username',
            'updatedBy:id,name,username',
        ])
            ->where('is_active', 1)
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('date', '<=', $request->date_to))
            ->when($request->filled('rotary_no'), fn($q) => $q->where('rotary_no', $request->rotary_no))
            ->when($request->filled('batch_no'), fn($q) => $q->where('batch_no', 'like', "%{$request->batch_no}%"))
            ->when($request->filled('charge_no'), fn($q) => $q->where('charge_no', 'like', "%{$request->charge_no}%"))
            ->when($request->filled('period'), fn($q) => $q->where('period', 'like', "%{$request->period}%"))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->orderBy($sortBy, $sortDir);

        $paginated = $query->paginate($perPage);
        $rows = collect($paginated->items())->map(fn($b) => $this->smeltingMapRow($b));

        return response()->json([
            'status' => 'ok',
            'data' => $rows->values(),
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'summary' => [
                    'total_output_qty' => round($rows->sum('output_qty'), 3),
                    'total_raw_qty' => round($rows->sum('total_raw_qty'), 3),
                    'avg_yield_pct' => round($rows->avg('avg_yield_pct'), 2),
                    'total_lpg' => round($rows->sum('lpg_consumption'), 3),
                    'total_o2' => round($rows->sum('o2_consumption'), 3),
                    'total_id_fan' => round($rows->sum('id_fan_consumption'), 3),
                    'total_rotary_power' => round($rows->sum('rotary_power_consumption'), 3),
                ],
            ],
        ]);
    }

    // ════════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ════════════════════════════════════════════════════════════

    private function smeltingBatchHours($b): float
    {
        if (!$b->start_time || !$b->end_time)
            return 0;
        $mins = \Carbon\Carbon::parse($b->start_time)->diffInMinutes(\Carbon\Carbon::parse($b->end_time), false);
        if ($mins < 0)
            $mins += 1440;
        return round($mins / 60, 4);
    }

    private function smeltingAvgHrs(string $from, string $to): float
    {
        $batches = \App\Models\SmeltingBatch::with('processDetails')
            ->where('is_active', 1)
            ->whereBetween('date', [$from, $to])
            ->where('output_qty', '>', 0)
            ->get();

        if ($batches->isEmpty())
            return 0;

        $totalProcessHrs = $batches->sum(function ($b) {
            return $b->processDetails->sum('total_time') / 60;
        });

        $totalOutputMT = $batches->sum('output_qty') / 1000;
        return $totalOutputMT > 0 ? round($totalProcessHrs / $totalOutputMT, 4) : 0;
    }

    private function smeltingAvgConsPerUnit(string $type, string $from, string $to): float
    {
        $col = $type === 'lpg' ? 'lpg_consumption' : 'o2_consumption';
        $rows = \App\Models\SmeltingBatch::where('is_active', 1)
            ->whereBetween('date', [$from, $to])
            ->whereNotNull($col)
            ->where('output_qty', '>', 0)
            ->get([$col, 'output_qty']);

        if ($rows->isEmpty())
            return 0;

        $totalOutputMT = $rows->sum('output_qty') / 1000;
        if ($totalOutputMT <= 0)
            return 0;

        if ($type === 'lpg') {
            return round(($rows->sum($col) * 4.2) / $totalOutputMT, 4);
        } else {
            return round(($rows->sum($col) * 1.429) / $totalOutputMT, 4);
        }
    }

    private function smeltingMonthlyTrend(string $type, \Carbon\Carbon $baseDate, int $months): array
    {
        $col = $type === 'lpg' ? 'lpg_consumption' : 'o2_consumption';
        $result = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $m = \Carbon\Carbon::createFromDate($baseDate->year, $baseDate->month, 1)->subMonths($i);
            $from = $m->copy()->startOfMonth()->toDateString();
            $to = $m->copy()->endOfMonth()->toDateString();

            $result[] = [
                'month' => $m->format('M Y'),
                'month_num' => $m->month,
                'year' => $m->year,
                'avg_per_mt' => $this->smeltingAvgConsPerUnit($type, $from, $to),
                'total' => round(\App\Models\SmeltingBatch::where('is_active', 1)->whereBetween('date', [$from, $to])->sum($col), 3),
                'output_qty' => round(\App\Models\SmeltingBatch::where('is_active', 1)->whereBetween('date', [$from, $to])->sum('output_qty'), 3),
            ];
        }
        return $result;
    }

    private function smeltingYieldComparison(string $from, string $to): array
    {
        $batches = \App\Models\SmeltingBatch::with(['rawMaterials'])
            ->where('is_active', 1)
            ->whereBetween('date', [$from, $to])
            ->get();

        $daily = $batches->groupBy(fn($b) => \Carbon\Carbon::parse($b->date)->format('d M'))
            ->map(fn($grp, $day) => [
                'day' => $day,
                'date' => \Carbon\Carbon::parse($grp->first()->date)->toDateString(),
                'expected_qty' => round($grp->sum(fn($b) => $b->rawMaterials->sum('expected_output_qty')), 3),
                'actual_qty' => round($grp->sum('output_qty'), 3),
            ])->values();

        $totalExp = round($daily->sum('expected_qty'), 3);
        $totalAct = round($daily->sum('actual_qty'), 3);

        return [
            'daily' => $daily,
            'total_expected' => $totalExp,
            'total_actual' => $totalAct,
            'diff_pct' => $totalExp > 0 ? round((($totalAct - $totalExp) / $totalExp) * 100, 2) : 0,
            'period' => \Carbon\Carbon::parse($from)->format('d M Y') . ' – ' . \Carbon\Carbon::parse($to)->format('d M Y'),
        ];
    }

    private function smeltingTempGraph(string $from, string $to): array
    {
        $records = \App\Models\SmeltingTemperatureRecord::join(
            'smelting_batches',
            'smelting_batches.id',
            '=',
            'smelting_temperature_records.smelting_batch_id'
        )
            ->where('smelting_batches.is_active', 1)
            ->whereBetween('smelting_batches.date', [$from, $to])
            ->where('smelting_temperature_records.is_active', 1)
            ->select(
                'smelting_batches.date',
                'smelting_temperature_records.inside_temp_before_charging',
                'smelting_temperature_records.process_gas_chamber_temp',
                'smelting_temperature_records.shell_temp',
                'smelting_temperature_records.bag_house_temp'
            )
            ->orderBy('smelting_batches.date')
            ->get();

        return $records->groupBy(fn($r) => \Carbon\Carbon::parse($r->date)->format('d M'))
            ->map(fn($grp, $day) => [
                'day' => $day,
                'inside_temp' => round($grp->avg('inside_temp_before_charging'), 2),
                'pgc_temp' => round($grp->avg('process_gas_chamber_temp'), 2),
                'shell_temp' => round($grp->whereNotNull('shell_temp')
                    ->filter(fn($r) => is_numeric($r->shell_temp))
                    ->avg(fn($r) => (float) $r->shell_temp), 2),
                'bag_house_temp' => round($grp->whereNotNull('bag_house_temp')
                    ->filter(fn($r) => is_numeric($r->bag_house_temp))
                    ->avg(fn($r) => (float) $r->bag_house_temp), 2),
            ])->values()->toArray();
    }

    private function smeltingMapRow(\App\Models\SmeltingBatch $b): array
    {
        $rawMats = $b->rawMaterials;
        $fluxChems = $b->fluxChemicals;
        $procDets = $b->processDetails;
        $tempRecs = $b->temperatureRecords;

        return [
            'id' => $b->id,
            'date' => $b->date ? Carbon::parse($b->date)->format('d/m/Y') : '—',
            'date_raw' => $b->date ? Carbon::parse($b->date)->toDateString() : '',
            'batch_no' => $b->batch_no,
            'charge_no' => $b->charge_no ?? '—',
            'period' => $b->period ?? '—',
            'rotary_no' => $b->rotary_no,
            'start_time' => $b->start_time?->format('H:i') ?? '—',
            'end_time' => $b->end_time?->format('H:i') ?? '—',
            'duration_hours' => round($this->smeltingBatchHours($b), 3),
            'total_raw_qty' => round($rawMats->sum('raw_material_qty'), 3),
            'expected_output_qty' => round($rawMats->sum('expected_output_qty'), 3),
            'avg_yield_pct' => round($rawMats->avg('raw_material_yield_pct') ?? 0, 2),
            'total_flux_qty' => round($fluxChems->sum('qty'), 3),
            'output_qty' => (float) ($b->output_qty ?? 0),
            'output_material' => $b->output_material ?? '—',
            'lpg_consumption' => (float) ($b->lpg_consumption ?? 0),
            'o2_consumption' => (float) ($b->o2_consumption ?? 0),
            'id_fan_initial' => (float) ($b->id_fan_initial ?? 0),
            'id_fan_final' => (float) ($b->id_fan_final ?? 0),
            'id_fan_consumption' => (float) ($b->id_fan_consumption ?? 0),
            'rotary_power_initial' => (float) ($b->rotary_power_initial ?? 0),
            'rotary_power_final' => (float) ($b->rotary_power_final ?? 0),
            'rotary_power_consumption' => (float) ($b->rotary_power_consumption ?? 0),
            'total_process_mins' => round($procDets->sum('total_time'), 2),
            'avg_inside_temp' => round($tempRecs->avg('inside_temp_before_charging') ?? 0, 2),
            'avg_pgc_temp' => round($tempRecs->avg('process_gas_chamber_temp') ?? 0, 2),
            'remarks' => $b->remarks ?? '—',
            'status' => $b->status,
            'raw_materials' => $rawMats->map(fn($r) => [
                'material' => optional($r->material)->material_name ?? optional($r->material)->name ?? '—',
                'bbsu_no' => $r->bbsu_batch_no ?? '—',
                'qty' => $r->raw_material_qty,
                'yield_pct' => $r->raw_material_yield_pct,
                'expected' => $r->expected_output_qty,
            ])->values(),
            'process_details' => $procDets->map(fn($p) => [
                'process' => $p->process_name,
                'start' => $p->start_time?->format('H:i') ?? '—',
                'end' => $p->end_time?->format('H:i') ?? '—',
                'total_time' => $p->total_time,
                'firing_mode' => $p->firing_mode ?? '—',
            ])->values(),
            'flux_chemicals' => $fluxChems->map(fn($f) => [
                'chemical' => $f->chemical_name                              // direct column
                    ?? optional($f->chemical)->chemical_name                 // relation -> chemical_name
                    ?? optional($f->chemical)->name                          // relation -> name
                    ?? optional($f->chemical)->material_name                 // relation -> material_name
                    ?? ($f->name ?? ($f->material_name ?? '—')),             // own name/material_name
                'qty' => $f->qty,
            ])->values(),
            'created_by' => $b->createdBy ? [
                'id' => $b->createdBy->id,
                'name' => $b->createdBy->name,
                'username' => $b->createdBy->username,
            ] : null,
            'updated_by' => $b->updatedBy ? [
                'id' => $b->updatedBy->id,
                'name' => $b->updatedBy->name,
                'username' => $b->updatedBy->username,
            ] : null,
            'created_at' => $b->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $b->updated_at?->format('Y-m-d H:i:s'),
            'status_label' => match ((int) $b->status) {
                0 => 'Draft',
                1, 2 => 'Submitted',
                3 => 'Completed',
                4 => 'Cancelled',
                default => 'Draft',
            },
        ];
    }
    public function refiningDashboard(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $now = \Carbon\Carbon::now();

            // ── Selected month/year ───────────────────────────────
            $selYear = (int) ($request->input('year', $now->year));
            $selMonth = (int) ($request->input('month', $now->month));
            $selDate = \Carbon\Carbon::createFromDate($selYear, $selMonth, 1)->startOfMonth();

            $curStart = $selDate->copy()->toDateString();
            $curEnd = $selDate->copy()->endOfMonth()->toDateString();

            $prevDate = $selDate->copy()->subMonth();
            $prevStart = $prevDate->copy()->startOfMonth()->toDateString();
            $prevEnd = $prevDate->copy()->endOfMonth()->toDateString();

            $yearStart = \Carbon\Carbon::createFromDate($selYear, 1, 1)->toDateString();
            $yearEnd = $curEnd;

            // ── Helper: total FG output ───────────────────────────
            $fgBetween = fn($from, $to) => round(
                \App\Models\RefiningFinishedGoodsSummary::join(
                    'refining_batches',
                    'refining_batches.id',
                    '=',
                    'refining_finished_goods_summary.refining_batch_id'
                )
                    ->where('refining_batches.is_active', 1)
                    ->whereBetween('refining_batches.date', [$from, $to])
                    ->where('refining_finished_goods_summary.is_active', 1)
                    ->sum('refining_finished_goods_summary.total_qty'),
                3
            );

            // ── 1. SCORECARDS ─────────────────────────────────────
            $currentMonthTotal = $fgBetween($curStart, $curEnd);
            $lastMonthTotal = $fgBetween($prevStart, $prevEnd);
            $yearTotal = $fgBetween($yearStart, $yearEnd);

            // ── 2. CATEGORY OUTPUT (for existing category doughnut)
            $categoryOutput = \App\Models\RefiningFinishedGoodsSummary::join(
                'refining_batches',
                'refining_batches.id',
                '=',
                'refining_finished_goods_summary.refining_batch_id'
            )
                ->join('materials', 'materials.id', '=', 'refining_finished_goods_summary.material_id')
                ->where('refining_batches.is_active', 1)
                ->whereBetween('refining_batches.date', [$curStart, $curEnd])
                ->where('refining_finished_goods_summary.is_active', 1)
                ->select(
                    \DB::raw('COALESCE(materials.category, "Uncategorised") as category'),
                    \DB::raw('COALESCE(materials.material_name, materials.secondary_name, "Unknown") as material_name'),
                    \DB::raw('SUM(refining_finished_goods_summary.total_qty) as total_qty')
                )
                ->groupBy('materials.id', 'materials.category', 'materials.material_name', 'materials.secondary_name')
                ->orderByDesc('total_qty')
                ->get();

            $byCategory = $categoryOutput
                ->groupBy('category')
                ->map(fn($g, $cat) => ['category' => $cat, 'total_qty' => round($g->sum('total_qty'), 3)])
                ->sortByDesc('total_qty')
                ->values();

            // ── 3. MATERIAL-WISE FG DOUGHNUT (new) ───────────────
            // Shows each individual material's total_qty in selected month
            $materialDoughnut = \App\Models\RefiningFinishedGoodsSummary::join(
                'refining_batches',
                'refining_batches.id',
                '=',
                'refining_finished_goods_summary.refining_batch_id'
            )
                ->join('materials', 'materials.id', '=', 'refining_finished_goods_summary.material_id')
                ->where('refining_batches.is_active', 1)
                ->whereBetween('refining_batches.date', [$curStart, $curEnd])
                ->where('refining_finished_goods_summary.is_active', 1)
                ->select(
                    'materials.id as material_id',
                    \DB::raw('COALESCE(materials.secondary_name, materials.material_name, "Unknown") as material_name'),
                    \DB::raw('COALESCE(materials.category, "Uncategorised") as category'),
                    \DB::raw('SUM(refining_finished_goods_summary.total_qty) as total_qty')
                )
                ->groupBy('materials.id', 'materials.secondary_name', 'materials.material_name', 'materials.category')
                ->orderByDesc('total_qty')
                ->get()
                ->map(fn($r) => [
                    'material_id' => $r->material_id,
                    'material_name' => $r->material_name,
                    'category' => $r->category,
                    'total_qty' => round((float) $r->total_qty, 3),
                ]);

            // ── 4. DROSS-WISE DOUGHNUT (new) ──────────────────────
            // Shows each dross material's total_qty in selected month
            $drossDoughnut = \App\Models\RefiningDrossSummary::join(
                'refining_batches',
                'refining_batches.id',
                '=',
                'refining_dross_summary.refining_batch_id'
            )
                ->join('materials', 'materials.id', '=', 'refining_dross_summary.material_id')
                ->where('refining_batches.is_active', 1)
                ->whereBetween('refining_batches.date', [$curStart, $curEnd])
                ->select(
                    'materials.id as material_id',
                    \DB::raw('COALESCE(materials.secondary_name, materials.material_name, "Unknown") as material_name'),
                    \DB::raw('COALESCE(materials.category, "Uncategorised") as category'),
                    \DB::raw('SUM(refining_dross_summary.total_qty) as total_qty')
                )
                ->groupBy('materials.id', 'materials.secondary_name', 'materials.material_name', 'materials.category')
                ->orderByDesc('total_qty')
                ->get()
                ->map(fn($r) => [
                    'material_id' => $r->material_id,
                    'material_name' => $r->material_name,
                    'category' => $r->category,
                    'total_qty' => round((float) $r->total_qty, 3),
                ]);

            // ── 5. POT PRODUCTION ─────────────────────────────────
            $potBatches = \App\Models\RefiningBatch::with([
                'finishedGoodsSummary.material',
                'rawMaterials.material'
            ])
                ->where('is_active', 1)
                ->whereBetween('date', [$curStart, $curEnd])
                ->whereNotNull('pot_no')
                ->get();

            $potProduction = $potBatches->groupBy('pot_no')
                ->map(fn($batches, $pot) => [
                    'pot_no' => $pot,
                    'batch_count' => $batches->count(),
                    'total_fg_qty' => round($batches->flatMap->finishedGoodsSummary->sum('total_qty'), 3),
                    'total_raw_qty' => round($batches->flatMap->rawMaterials->sum('qty'), 3),
                    'materials' => $batches->flatMap->finishedGoodsSummary
                        ->groupBy('material_id')
                        ->map(fn($g) => [
                            'material_name' => $g->first()->material->material_name
                                ?? $g->first()->material->name ?? '—',
                            'category' => $g->first()->material->category ?? '—',
                            'total_qty' => round($g->sum('total_qty'), 3),
                        ])->sortByDesc('total_qty')->values(),
                ])
                ->sortByDesc('total_fg_qty')
                ->values()
                ->take(4);

            // ── 6. METRICS ────────────────────────────────────────
            $curBatches = \App\Models\RefiningBatch::where('is_active', 1)
                ->whereBetween('date', [$curStart, $curEnd])->get();
            $totalFgQty = $curBatches->flatMap->finishedGoodsSummary->sum('total_qty');
            $totalProcMins = $curBatches->sum('total_process_time');

            // FIX: Avg HR/MT = (total_process_time in min / 60) / (total_fg_qty / 1000)
            $totalOutputMT = $totalFgQty / 1000;
            $avgHrPerUnit = $totalOutputMT > 0
                ? round(($totalProcMins / 60) / $totalOutputMT, 4)
                : 0;

            // Category-wise avg hr
            $avgHrByCategory = $curBatches->flatMap(
                fn($b) => $b->finishedGoodsSummary->map(fn($fg) => [
                    'category' => $fg->material->category ?? '—',
                    'fg_qty' => $fg->total_qty,
                    'proc_hrs' => $b->total_process_time ? $b->total_process_time / 60 : 0,
                ])
            )->groupBy('category')->map(fn($g, $cat) => [
                    'category' => $cat,
                    'avg_hr_unit' => ($g->sum('fg_qty') / 1000) > 0
                        ? round($g->sum('proc_hrs') / ($g->sum('fg_qty') / 1000), 4) : 0,
                    'total_qty' => round($g->sum('fg_qty'), 3),
                ])->sortByDesc('total_qty')->values();

            $totalLpgLtr = $curBatches->sum(function ($b) {
                $ltr = (float) ($b->lpg_consumption_ltr ?? 0);
                if ($ltr > 0)
                    return $ltr;
                return (float) ($b->lpg_consumption ?? 0) * 4.2;
            });
            $totalLpg2Ltr = $curBatches->sum(function ($b) {
                $ltr = (float) ($b->lpg2_consumption_ltr ?? 0);
                if ($ltr > 0)
                    return $ltr;
                return (float) ($b->lpg2_consumption ?? 0) * 4.2;
            });
            $avgLpgPerUnit = $totalOutputMT > 0 ? round($totalLpgLtr / $totalOutputMT, 4) : 0;

            // ── 7. DAILY FG OUTPUT ────────────────────────────────
            $dailyOutput = \App\Models\RefiningFinishedGoodsSummary::join(
                'refining_batches',
                'refining_batches.id',
                '=',
                'refining_finished_goods_summary.refining_batch_id'
            )
                ->where('refining_batches.is_active', 1)
                ->whereBetween('refining_batches.date', [$curStart, $curEnd])
                ->select(
                    \DB::raw('DAY(refining_batches.date) as day'),
                    \DB::raw('SUM(refining_finished_goods_summary.total_qty) as total_qty')
                )
                ->groupBy(\DB::raw('DAY(refining_batches.date)'))
                ->orderBy(\DB::raw('DAY(refining_batches.date)'))
                ->get()->keyBy('day');

            $daysIn = $selDate->copy()->endOfMonth()->day;
            $dailyArr = [];
            for ($d = 1; $d <= $daysIn; $d++) {
                $dailyArr[] = ['day' => $d, 'label' => 'D' . $d, 'qty' => round($dailyOutput->get($d)?->total_qty ?? 0, 3)];
            }

            // ── 8. DROSS TOTAL ────────────────────────────────────
            $drossTotal = round(
                \App\Models\RefiningDrossSummary::join(
                    'refining_batches',
                    'refining_batches.id',
                    '=',
                    'refining_dross_summary.refining_batch_id'
                )
                    ->where('refining_batches.is_active', 1)
                    ->whereBetween('refining_batches.date', [$curStart, $curEnd])
                    ->sum('refining_dross_summary.total_qty'),
                3
            );

            return response()->json([
                'status' => 'ok',
                'data' => [
                    'selected_month' => $selMonth,
                    'selected_year' => $selYear,
                    'current_month_total' => $currentMonthTotal,
                    'last_month_total' => $lastMonthTotal,
                    'year_total' => $yearTotal,
                    'by_category' => $byCategory,
                    'category_output' => $categoryOutput,
                    'material_doughnut' => $materialDoughnut,   // NEW
                    'dross_doughnut' => $drossDoughnut,      // NEW
                    'pot_production' => $potProduction,
                    'avg_hr_per_unit' => $avgHrPerUnit,        // FIXED formula
                    'avg_hr_by_category' => $avgHrByCategory,    // FIXED formula
                    'avg_lpg_per_unit' => $avgLpgPerUnit,      // FIXED formula
                    // O2/MT removed from scorecards — kept for reference only
                    'avg_o2_per_unit' => $totalOutputMT > 0
                        ? round($curBatches->sum('oxygen_consumption') / $totalOutputMT, 4) : 0,
                    'daily_output' => $dailyArr,
                    'dross_total' => $drossTotal,
                    'month_label' => $selDate->format('F Y'),
                    'prev_label' => $prevDate->format('F Y'),
                    'year_label' => (string) $selYear,
                ],
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Refining Dashboard error', ['msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // ════════════════════════════════════════════════════════════
    // REFINING REPORT
    // GET /api/reports/refining/report
    // ════════════════════════════════════════════════════════════
    public function refiningReport(Request $request): \Illuminate\Http\JsonResponse
    {
        $allowedSorts = [
            'date',
            'batch_no',
            'pot_no',
            'lpg_consumption',
            'lpg2_consumption',
            'electricity_consumption',
            'oxygen_consumption',
            'total_process_time'
        ];
        $sortBy = in_array($request->sort_by, $allowedSorts) ? $request->sort_by : 'date';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        $query = \App\Models\RefiningBatch::with([
            'material',
            'rawMaterials.material',
            'rawMaterials.refBatch',
            'chemicals',
            'chemicals.refBatch',
            'processDetails',
            'finishedGoodsSummary.material',
            'drossSummary.material',
            'createdBy:id,name,username',
            'updatedBy:id,name,username',
        ])
            ->where('is_active', 1)
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('date', '<=', $request->date_to))
            ->when($request->filled('pot_no'), fn($q) => $q->where('pot_no', $request->pot_no))
            ->when($request->filled('batch_no'), fn($q) => $q->where('batch_no', 'like', "%{$request->batch_no}%"))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('material_id'), fn($q) => $q->where('material_id', $request->material_id))
            ->orderBy($sortBy, $sortDir);

        $paginated = $query->paginate($perPage);
        $rows = collect($paginated->items())->map(fn($b) => $this->refiningMapRow($b));

        return response()->json([
            'status' => 'ok',
            'data' => $rows->values(),
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'summary' => [
                    'total_fg_qty' => round($rows->sum('total_fg_qty'), 3),
                    'total_dross_qty' => round($rows->sum('total_dross_qty'), 3),
                    'total_raw_qty' => round($rows->sum('total_raw_qty'), 3),
                    'total_lpg' => round($rows->sum('lpg_consumption'), 3),
                    'total_lpg2' => round($rows->sum('lpg2_consumption'), 3),
                    'total_electricity' => round($rows->sum('electricity_consumption'), 3),
                    'total_oxygen' => round($rows->sum('oxygen_consumption'), 3),
                ],
            ],
        ]);
    }

    // ────────────────────────────────────────────────────────────
    // REFINING REPORT FILTERS  GET /api/reports/refining/filters
    // ────────────────────────────────────────────────────────────
    public function refiningReportFilters(): \Illuminate\Http\JsonResponse
    {
        $pots = \App\Models\RefiningBatch::where('is_active', 1)
            ->whereNotNull('pot_no')->distinct()->orderBy('pot_no')->pluck('pot_no');

        $materials = Material::where('is_active', 1)
            ->orderBy('material_name')
            ->get(['id', 'material_name', 'secondary_name'])
            ->map(fn($m) => [
                'id' => $m->id,
                'name' => $m->material_name ?? $m->secondary_name ?? '—'
            ]);

        // Available months from actual refining batch dates
        $months = \App\Models\RefiningBatch::where('is_active', 1)
            ->whereNotNull('date')
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, MAX(date) as sample_date")
            ->groupBy(\DB::raw("DATE_FORMAT(date, '%Y-%m')"))
            ->orderByDesc('ym')
            ->get()
            ->map(fn($r) => [
                'value' => $r->ym,
                'label' => \Carbon\Carbon::parse($r->sample_date)->format('F Y'),
                'month' => (int) \Carbon\Carbon::parse($r->sample_date)->format('m'),
                'year' => (int) \Carbon\Carbon::parse($r->sample_date)->format('Y'),
            ]);

        return response()->json([
            'status' => 'ok',
            'data' => compact('pots', 'materials', 'months'),
        ]);
    }

    // ════════════════════════════════════════════════════════════
    // PRIVATE HELPERS — prefixed refiningXxx
    // ════════════════════════════════════════════════════════════
    private function refiningMapRow(\App\Models\RefiningBatch $b): array
    {
        $rawMats = $b->rawMaterials;
        $chems = $b->chemicals;
        $procDets = $b->processDetails;
        $fgSumm = $b->finishedGoodsSummary;
        $drossSumm = $b->drossSummary;

        // LPG ltr: use stored value, fallback to m³ × 4.2
        $lpgLtr = (float) ($b->lpg_consumption_ltr ?? 0);
        if ($lpgLtr <= 0)
            $lpgLtr = round((float) ($b->lpg_consumption ?? 0) * 4.2, 3);

        $lpg2Ltr = (float) ($b->lpg2_consumption_ltr ?? 0);
        if ($lpg2Ltr <= 0)
            $lpg2Ltr = round((float) ($b->lpg2_consumption ?? 0) * 4.2, 3);

        return [
            'id' => $b->id,
            'date' => $b->date ? Carbon::parse($b->date)->format('d/m/Y') : '—',
            'date_raw' => $b->date ? Carbon::parse($b->date)->toDateString() : '',
            'batch_no' => $b->batch_no,
            'pot_no' => $b->pot_no ?? '—',
            'material_name' => $b->material->material_name ?? $b->material->name ?? '—',
            // Input
            'total_raw_qty' => round($rawMats->sum('qty'), 3),
            'total_chemical_qty' => round($chems->sum('qty'), 3),
            // FG Output
            'total_fg_qty' => round($fgSumm->sum('total_qty'), 3),
            'fg_details' => $fgSumm->map(fn($fg) => [
                'material' => $fg->material->material_name ?? $fg->material->secondary_name ?? $fg->material->name ?? '—',
                'category' => $fg->material->category ?? '—',
                'qty' => round($fg->total_qty, 3),
            ])->values(),
            // Dross
            'total_dross_qty' => round($drossSumm->sum('total_qty'), 3),
            'dross_details' => $drossSumm->map(fn($dr) => [
                'material' => $dr->material->material_name ?? $dr->material->secondary_name ?? $dr->material->name ?? '—',
                'qty' => round($dr->total_qty, 3),
            ])->values(),
            // LPG 1
            'lpg_initial' => (float) ($b->lpg_initial ?? 0),
            'lpg_final' => (float) ($b->lpg_final ?? 0),
            'lpg_consumption' => (float) ($b->lpg_consumption ?? 0),
            'lpg_consumption_ltr' => $lpgLtr,
            // LPG 2
            'lpg2_initial' => (float) ($b->lpg2_initial ?? 0),
            'lpg2_final' => (float) ($b->lpg2_final ?? 0),
            'lpg2_consumption' => (float) ($b->lpg2_consumption ?? 0),
            'lpg2_consumption_ltr' => $lpg2Ltr,
            // Electricity
            'electricity_initial' => (float) ($b->electricity_initial ?? 0),
            'electricity_final' => (float) ($b->electricity_final ?? 0),
            'electricity_consumption' => (float) ($b->electricity_consumption ?? 0),
            // Oxygen
            'oxygen_flow_nm3' => (float) ($b->oxygen_flow_nm3 ?? 0),
            'oxygen_flow_kg' => (float) ($b->oxygen_flow_kg ?? 0),
            'oxygen_flow_time' => (float) ($b->oxygen_flow_time ?? 0),
            'oxygen_consumption' => (float) ($b->oxygen_consumption ?? 0),
            // Process
            'total_process_time' => (float) ($b->total_process_time ?? 0),
            'process_details' => $procDets->map(fn($p) => [
                'process' => $p->refining_process,
                'start' => $p->start_time ? \Carbon\Carbon::parse($p->start_time)->format('H:i') : '—',
                'end' => $p->end_time ? \Carbon\Carbon::parse($p->end_time)->format('H:i') : '—',
                'total_time' => $p->total_time,
            ])->values(),
            // Raw materials — try all common relationship accessor names
            'raw_materials' => $rawMats->map(fn($r) => [
                'material' => optional($r->material)->material_name
                    ?? optional($r->material)->secondary_name
                    ?? optional($r->material)->name
                    ?? optional($r->rawMaterial)->material_name
                    ?? optional($r->rawMaterial)->secondary_name
                    ?? optional($r->rawMaterial)->name
                    ?? '—',
                'ref_batch_no' => $r->ref_batch_no ?: optional($r->refBatch)->batch_no ?: '—',
                'qty' => round($r->qty, 3),
            ])->values(),
            'chemicals' => $chems->map(fn($c) => [
                'chemical' => (function () use ($c) {
                    foreach (['chemical', 'material', 'chemicalMaterial'] as $rel) {
                        try {
                            $related = $c->$rel ?? null;
                            if ($related) {
                                return $related->chemical_name
                                    ?? $related->material_name
                                    ?? $related->secondary_name
                                    ?? $related->name
                                    ?? null;
                            }
                        } catch (\Throwable $e) {
                            continue; }
                    }
                    return $c->chemical_name
                        ?? $c->material_name
                        ?? $c->name
                        ?? '—';
                })(),
                'ref_batch_no' => $c->ref_batch_no ?: optional($c->refBatch)->batch_no ?: '—',
                'qty' => round($c->qty, 3),
            ])->values(),
            'remarks' => $b->remarks ?? '—',
            'status' => $b->status,
            'created_by' => $b->createdBy ? [
                'id' => $b->createdBy->id,
                'name' => $b->createdBy->name,
                'username' => $b->createdBy->username,
            ] : null,
            'updated_by' => $b->updatedBy ? [
                'id' => $b->updatedBy->id,
                'name' => $b->updatedBy->name,
                'username' => $b->updatedBy->username,
            ] : null,
            'created_at' => $b->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $b->updated_at?->format('Y-m-d H:i:s'),
            'status_label' => match ((int) $b->status) {
                0 => 'Draft',
                1, 2 => 'Submitted',
                3 => 'Completed',
                4 => 'Cancelled',
                default => 'Draft',
            },
        ];
    }
    public function userActivityReport(Request $request)
    {
        $allowedSorts = ['logged_at', 'user_id', 'action', 'name', 'username', 'department'];
        $sortBy = in_array($request->sort_by, $allowedSorts) ? $request->sort_by : 'logged_at';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        $query = \DB::table('user_activity_logs as al')
            ->join('users as u', 'u.id', '=', 'al.user_id')
            ->select(
                'al.id',
                'al.user_id',
                'al.action',
                'al.ip_address',
                'al.session_id',
                'al.logged_at',
                'u.name',
                'u.username',
                'u.email',
                'u.role',
                'u.department',
                'u.is_active'
            );

        // ── Filters ──────────────────────────────────────────────────
        if ($request->filled('user_id'))
            $query->where('al.user_id', $request->user_id);

        if ($request->filled('action'))
            $query->where('al.action', $request->action);

        if ($request->filled('role'))
            $query->where('u.role', $request->role);

        if ($request->filled('department'))
            $query->where('u.department', $request->department);

        if ($request->filled('date_from'))
            $query->whereDate('al.logged_at', '>=', $request->date_from);

        if ($request->filled('date_to'))
            $query->whereDate('al.logged_at', '<=', $request->date_to);

        if ($request->filled('search'))
            $query->where(function ($q) use ($request) {
                $q->where('u.name', 'like', '%' . $request->search . '%')
                    ->orWhere('u.username', 'like', '%' . $request->search . '%')
                    ->orWhere('u.email', 'like', '%' . $request->search . '%');
            });

        // ── Sorting ───────────────────────────────────────────────────
        $nativeUserCols = ['name', 'username', 'department', 'role'];
        if (in_array($sortBy, $nativeUserCols)) {
            $query->orderBy('u.' . $sortBy, $sortDir);
        } elseif ($sortBy === 'logged_at' || $sortBy === 'action') {
            $query->orderBy('al.' . $sortBy, $sortDir);
        } else {
            $query->orderBy('al.logged_at', 'desc');
        }

        $paginated = $query->paginate($perPage);

        // ── Pair logins with next logout for session duration ─────────
        // Build paired sessions per user
        $rows = collect($paginated->items())->map(function ($r) {
            return [
                'id' => $r->id,
                'user_id' => $r->user_id,
                'name' => $r->name,
                'username' => $r->username,
                'email' => $r->email,
                'role' => $r->role,
                'department' => $r->department ?? '—',
                'is_active' => $r->is_active,
                'action' => $r->action,
                'ip_address' => $r->ip_address ?? '—',
                'logged_at' => $r->logged_at
                    ? \Carbon\Carbon::parse($r->logged_at)->format('d/m/Y H:i:s')
                    : '—',
                'logged_at_raw' => $r->logged_at,
                'session_id' => $r->session_id
                    ? substr($r->session_id, 0, 8) . '…'
                    : '—',
            ];
        });

        // ── Summary stats for the filtered period ────────────────────
        $statsQuery = \DB::table('user_activity_logs as al')
            ->join('users as u', 'u.id', '=', 'al.user_id');

        if ($request->filled('user_id'))
            $statsQuery->where('al.user_id', $request->user_id);
        if ($request->filled('role'))
            $statsQuery->where('u.role', $request->role);
        if ($request->filled('department'))
            $statsQuery->where('u.department', $request->department);
        if ($request->filled('date_from'))
            $statsQuery->whereDate('al.logged_at', '>=', $request->date_from);
        if ($request->filled('date_to'))
            $statsQuery->whereDate('al.logged_at', '<=', $request->date_to);

        $totalLogins = (clone $statsQuery)->where('al.action', 'login')->count();
        $totalLogouts = (clone $statsQuery)->where('al.action', 'logout')->count();
        $uniqueUsers = (clone $statsQuery)->where('al.action', 'login')->distinct('al.user_id')->count('al.user_id');

        // ── Dropdown data for filters ─────────────────────────────────
        $users = \DB::table('users')->select('id', 'name', 'username')->where('is_active', 1)->orderBy('name')->get();
        $departments = \DB::table('users')->whereNotNull('department')->distinct()->pluck('department');

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
            'summary' => [
                'total_logins' => $totalLogins,
                'total_logouts' => $totalLogouts,
                'unique_users' => $uniqueUsers,
            ],
            'filters' => [
                'users' => $users,
                'departments' => $departments,
            ],
        ]);
    }
    // ═════════════════════════════════════════════════════════════
    // STOCK LEDGER REPORT
    // GET /api/reports/stock-ledger
    // ═════════════════════════════════════════════════════════════
    public function stockLedger(Request $request)
    {
        $allowedSorts = ['created_at', 'doc_no', 'in_qty', 'out_qty', 'balance_qty'];
        $sortBy = in_array($request->sort_by, $allowedSorts) ? $request->sort_by : 'created_at';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        $clean = fn($v) => array_values(array_filter((array) $v, fn($x) => $x !== '' && $x !== null));
        $materialIds = $clean($request->input('material_id', []));
        $processTypes = $clean($request->input('process_type', []));

        $base = StockLedger::query()
            ->where('is_active', true)
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('created_at', '<=', $request->date_to))
            ->when(count($materialIds), fn($q) => $q->whereIn('material_id', $materialIds))
            ->when(count($processTypes), fn($q) => $q->whereIn('process_type', $processTypes))
            ->when($request->filled('doc_no'), fn($q) => $q->where('doc_no', 'like', '%' . $request->doc_no . '%'));

        // Totals for the WHOLE filtered result (not just the current page)
        $totals = (clone $base)
            ->selectRaw('COALESCE(SUM(in_qty),0) as total_in, COALESCE(SUM(out_qty),0) as total_out')
            ->first();

        // Closing balance is only meaningful when exactly one material is selected
        $closingBalance = null;
        if (count($materialIds) === 1) {
            $closingBalance = (clone $base)
                ->orderByDesc('created_at')->orderByDesc('id')
                ->value('balance_qty');
        }

        $paginated = (clone $base)
            ->with('material')
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', $sortDir)
            ->paginate($perPage);

        $rows = collect($paginated->items())->map(fn($r) => [
            'id' => $r->id,
            'date' => $r->created_at ? $r->created_at->format('d/m/Y') : '—',
            'date_raw' => $r->created_at ? $r->created_at->toDateString() : null,
            'doc_no' => $r->doc_no ?? '—',
            'process_type' => $r->process_type ?? '—',
            'material_code' => $r->material->material_code ?? '',
            'material_name' => $r->material->material_name ?? $r->material->name ?? '—',
            'material_desc' => $r->material->secondary_name ?? '',
            'unit' => $r->material->unit ?? $r->material->uom ?? 'KG',
            'in_qty' => (float) ($r->in_qty ?? 0),
            'out_qty' => (float) ($r->out_qty ?? 0),
            'balance_qty' => (float) ($r->balance_qty ?? 0),
            'is_cancelled' => (int) ($r->is_cancelled ?? 0),
        ]);

        return response()->json([
            'status' => 'ok',
            'data' => $rows->values(),
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'summary' => [
                    'total_in' => round((float) ($totals->total_in ?? 0), 3),
                    'total_out' => round((float) ($totals->total_out ?? 0), 3),
                    'net' => round((float) ($totals->total_in ?? 0) - (float) ($totals->total_out ?? 0), 3),
                    'closing_balance' => $closingBalance !== null ? round((float) $closingBalance, 3) : null,
                ],
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // GET /api/reports/stock-ledger/filters
    // ─────────────────────────────────────────────────────────────
    public function stockLedgerFilters()
    {
        $ledgerMaterialIds = StockLedger::where('is_active', true)
            ->whereNotNull('material_id')->distinct()->pluck('material_id');

        $materials = Material::whereIn('id', $ledgerMaterialIds)
            ->orderBy('material_name')
            ->get()
            ->map(function ($m) {
                $name = $m->material_name ?? $m->name ?? '—';
                $code = $m->material_code ?? '';
                return [
                    'id' => $m->id,
                    'label' => $code ? "{$code} - {$name}" : $name,
                    'description' => $m->secondary_name ?? '',
                ];
            })->values();

        $processTypes = StockLedger::where('is_active', true)
            ->whereNotNull('process_type')->distinct()->orderBy('process_type')
            ->pluck('process_type')
            ->map(fn($p) => ['value' => $p, 'label' => \Illuminate\Support\Str::headline($p)])
            ->values();

        return response()->json([
            'status' => 'ok',
            'data' => compact('materials', 'processTypes'),
        ]);
    }
    // ═════════════════════════════════════════════════════════════
    // ACID TEST — CATEGORY-WISE BREAKDOWN
    // GET /api/reports/acid-category-breakdown
    // ═════════════════════════════════════════════════════════════
    public function acidCategoryBreakdown(Request $request)
    {
        $sortMap = [
            'lot_number' => null,                                   // numeric-aware, handled below
            'arrival_date' => 'arrival_date',
            'received_qty' => 'acid_test_header.received_qty',
            'net_avg_acid_pct' => 'acid_test_header.net_avg_acid_pct',
        ];
        $sortBy = in_array($request->sort_by, array_keys($sortMap), true) ? $request->sort_by : 'lot_number';
        $sortDir = $request->sort_dir === 'desc' ? 'desc' : 'asc';
        $perPage = min((int) ($request->per_page ?? 50), 500);

        // Date of Arrival = receiving receipt date (fallback: receiving created date, then test date)
        $arrival = "COALESCE(
        (SELECT r.receipt_date FROM receivings r WHERE r.lot_no = acid_test_header.lot_number ORDER BY r.id LIMIT 1),
        (SELECT DATE(r2.created_at) FROM receivings r2 WHERE r2.lot_no = acid_test_header.lot_number ORDER BY r2.id LIMIT 1),
        acid_test_header.test_date)";

        $acidOps = ['lte' => '<=', 'gte' => '>=', 'lt' => '<', 'gt' => '>', 'eq' => '='];
        $acidOp = $acidOps[$request->acid_op] ?? '<=';

        // Submitted acid tests only
        $base = AcidTesting::query()
            ->where('acid_test_header.is_active', true)
            ->where('acid_test_header.status', '>=', 1)
            ->when($request->filled('supplier_id'), fn($q) => $q->where('acid_test_header.supplier_id', $request->supplier_id))
            ->when($request->filled('lot_no'), fn($q) => $q->where('acid_test_header.lot_number', 'like', '%' . $request->lot_no . '%'))
            ->when($request->filled('date_from'), fn($q) => $q->whereRaw("DATE({$arrival}) >= ?", [$request->date_from]))
            ->when($request->filled('date_to'), fn($q) => $q->whereRaw("DATE({$arrival}) <= ?", [$request->date_to]))
            ->when(
                $request->filled('acid_value') && is_numeric($request->acid_value),
                fn($q) => $q->whereRaw("ROUND(acid_test_header.net_avg_acid_pct, 2) {$acidOp} ?", [(float) $request->acid_value])
            );

        // ── Category columns come from the Acid Stock Conditions master ──
        $allConditions = AcidStockCondition::where('is_active', true)->get();

        // Ranged (acid %) conditions: ascending by min %, then by max % (max 0 = open-ended, goes last).
        // Deterministic order so a 0.5% lot always lands in "below 1%" and not "below 2%".
        $ranged = $allConditions
            ->filter(fn($c) => (float) $c->min_pct > 0 || (float) $c->max_pct > 0)
            ->sortBy(function ($c) {
                $min = (float) $c->min_pct;
                $max = (float) $c->max_pct > 0 ? (float) $c->max_pct : 999999;
                return sprintf('%012.4f-%012.4f', $min, $max);
            })
            ->values();

        // Then the non-range categories in a fixed order
        $fixedOrder = ['1000028', '1000024', '1000025', '1000026']; // Industrial, Gel, Traction, MC
        $rest = $allConditions
            ->reject(fn($c) => $ranged->contains('id', $c->id))
            ->sortBy(function ($c) use ($fixedOrder) {
                $i = array_search((string) $c->stock_code, $fixedOrder, true);
                return sprintf('%02d-%s', $i === false ? 99 : $i, $c->stock_code);
            })
            ->values();

        $ordered = $ranged->concat($rest)->values();
        $validCodes = $ordered->pluck('stock_code')->map(fn($v) => (string) $v)->all();

        // ── Breakdown for ALL filtered lots (needed for the totals row) ──
        $allHeaders = (clone $base)->get([
            'acid_test_header.id',
            'acid_test_header.net_avg_acid_pct',
            'acid_test_header.received_qty',
        ]);
        $breakdown = $this->acidCategoryBuild($allHeaders, $ranged, $validCodes);

        $totals = ['received_qty' => 0.0, 'total_net' => 0.0, 'cats' => []];
        foreach ($allHeaders as $h) {
            $totals['received_qty'] += (float) $h->received_qty;
            $b = $breakdown[$h->id] ?? null;
            if (!$b) {
                continue;
            }
            $totals['total_net'] += $b['total_net'];
            foreach ($b['cats'] as $code => $w) {
                $totals['cats'][$code] = ($totals['cats'][$code] ?? 0) + $w;
            }
        }

        $columns = $ordered->map(fn($c) => [
            'code' => (string) $c->stock_code,
            'label' => $c->description,
        ])->values()->all();
        if (($totals['cats']['other'] ?? 0) > 0) {
            $columns[] = ['code' => 'other', 'label' => 'Other / Unclassified'];
        }

        // ── The page of lots ──
        $pageQuery = (clone $base)
            ->selectRaw("acid_test_header.*, {$arrival} as arrival_date")
            ->with('supplier:id,supplier_name');

        if ($sortBy === 'lot_number') {
            $pageQuery->orderByRaw("CAST(acid_test_header.lot_number AS UNSIGNED) {$sortDir}")
                ->orderBy('acid_test_header.lot_number', $sortDir);
        } else {
            $pageQuery->orderBy($sortMap[$sortBy], $sortDir)
                ->orderBy('acid_test_header.id', $sortDir);
        }

        $paginated = $pageQuery->paginate($perPage);

        $rows = $paginated->getCollection()->map(function ($h) use ($breakdown) {
            $b = $breakdown[$h->id] ?? ['total_net' => 0, 'cats' => []];
            return [
                'id' => $h->id,
                'lot_number' => $h->lot_number ?? '—',
                'supplier_name' => $h->supplier->supplier_name ?? '—',
                'arrival_date' => $h->arrival_date ? Carbon::parse($h->arrival_date)->format('d/m/Y') : '—',
                'received_qty' => round((float) $h->received_qty, 3),
                'total_net' => round((float) $b['total_net'], 3),
                'acid_pct' => round((float) $h->net_avg_acid_pct, 2),
                'cats' => array_map(fn($v) => round($v, 3), $b['cats']),
            ];
        });

        return response()->json([
            'status' => 'ok',
            'data' => $rows->values(),
            'columns' => $columns,
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'totals' => [
                    'received_qty' => round($totals['received_qty'], 3),
                    'total_net' => round($totals['total_net'], 3),
                    'cats' => array_map(fn($v) => round($v, 3), $totals['cats']),
                ],
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────
// GET /api/reports/acid-category-breakdown/filters
// ─────────────────────────────────────────────────────────────
    public function acidCategoryBreakdownFilters()
    {
        $supplierIds = AcidTesting::where('is_active', true)
            ->where('status', '>=', 1)
            ->pluck('supplier_id')->filter()->unique();

        $suppliers = Supplier::whereIn('id', $supplierIds)
            ->orderBy('supplier_name')
            ->get(['id', 'supplier_name']);

        return response()->json([
            'status' => 'ok',
            'data' => compact('suppliers'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────
// PRIVATE: same range rule as AcidTestingController::resolveCondition
// $ranged must be sorted by min_pct, then max_pct (see above).
// pct = 0 is valid: it matches the range that starts at 0 (ULAB - DRY below 1%).
// ─────────────────────────────────────────────────────────────
    private function acidCategoryResolve($ranged, float $pct)
    {
        foreach ($ranged as $c) {
            $min = (float) $c->min_pct;
            $max = (float) $c->max_pct;

            if ($pct < $min) {
                continue;
            }
            if ($max > 0 && $pct > $max) {
                continue;
            }
            return $c;
        }
        return null;
    }

    // ─────────────────────────────────────────────────────────────
// PRIVATE: net weight per category for each lot.
// Mirrors the stock-IN posting in AcidTestingController::updateStatus():
//   • acid pallets (ULAB type / pallets with acid readings) → the lot's
//     acid category, resolved from the lot's net average acid %
//     (INCLUDING 0% → "ULAB - DRY (acid content below 1%)")
//   • all other pallets → their own stock code (gel, traction, MC, industrial…)
// ─────────────────────────────────────────────────────────────
    private function acidCategoryBuild($headers, $ranged, array $validCodes): array
    {
        $out = [];
        if ($headers->isEmpty()) {
            return $out;
        }

        $acidCodes = ['1000001', '1000002', '1000003', '1000022', '1000052'];

        // Resolve every lot's acid category, including lots whose net avg acid % is 0
        $batchCode = [];
        foreach ($headers as $h) {
            $pct = (float) $h->net_avg_acid_pct;
            $cond = $this->acidCategoryResolve($ranged, $pct);
            $batchCode[$h->id] = $cond ? (string) $cond->stock_code : null;
            $out[$h->id] = ['total_net' => 0.0, 'cats' => []];
        }

        foreach ($headers->pluck('id')->chunk(1000) as $chunk) {
            $groups = AcidTestPercentageDetail::query()
                ->whereIn('acid_test_id', $chunk->all())
                ->where('is_active', 1)
                ->where('net_weight', '>', 0)
                ->selectRaw('acid_test_id, ulab_type, (avg_acid_pct > 0) as has_acid, SUM(net_weight) as net')
                ->groupBy('acid_test_id', 'ulab_type', DB::raw('(avg_acid_pct > 0)'))
                ->get();

            foreach ($groups as $g) {
                $ulab = trim((string) $g->ulab_type);

                // 1000025 = USED TRACTION BATTERY: has acid readings but stays in its own Traction category
                if ($ulab === '1000025') {
                    $isAcidRow = false;
                } else {
                    $isAcidRow = $ulab === '5'
                        || (int) $g->has_acid === 1
                        || in_array($ulab, $acidCodes, true)
                        // ULAB type that is not a known category code → treat as acid pallet,
                        // so it follows the lot's acid category instead of "Other"
                        || !in_array($ulab, $validCodes, true);
                }

                $key = $isAcidRow ? ($batchCode[$g->acid_test_id] ?? $ulab) : $ulab;

                if (!in_array($key, $validCodes, true)) {
                    $key = 'other';
                }

                $net = (float) $g->net;
                $out[$g->acid_test_id]['total_net'] += $net;
                $out[$g->acid_test_id]['cats'][$key] = ($out[$g->acid_test_id]['cats'][$key] ?? 0) + $net;
            }
        }

        return $out;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // SMELTING ANALYSIS REPORT
    // ═══════════════════════════════════════════════════════════════════════
    public function smeltingAnalysisFilters(): \Illuminate\Http\JsonResponse
    {
        $materials = DB::table('smelting_raw_materials as srm')
            ->join('materials as m', 'm.id', '=', 'srm.raw_material_id')
            ->select('m.id', DB::raw('COALESCE(m.material_name, m.secondary_name, CONCAT("Material #", m.id)) as name'))
            ->distinct()
            ->orderBy('name')
            ->get();

        $fluxes = DB::table('smelting_flux_chemicals as sfc')
            ->join('materials as m', 'm.id', '=', 'sfc.chemical_id')
            ->select('m.id', DB::raw('COALESCE(m.material_name, m.secondary_name, CONCAT("Flux #", m.id)) as name'))
            ->distinct()
            ->orderBy('name')
            ->get();

        $rotaries = \App\Models\SmeltingBatch::where('is_active', true)
            ->whereNotNull('rotary_no')
            ->distinct()
            ->orderBy('rotary_no')
            ->pluck('rotary_no');

        return response()->json([
            'status' => 'ok',
            'data' => [
                'materials' => $materials,
                'fluxes' => $fluxes,
                'rotaries' => $rotaries,
            ],
        ]);
    }

    public function smeltingAnalysis(Request $request): \Illuminate\Http\JsonResponse
    {
        $groupBy = $request->get('group_by', 'batch');
        $allowedGroups = ['batch', 'date', 'month', 'rotary', 'material', 'flux', 'material_date', 'flux_date'];
        if (!in_array($groupBy, $allowedGroups, true)) {
            $groupBy = 'batch';
        }

        $materialIds = array_values(array_filter(array_map('intval', (array) $request->input('material_ids', []))));
        $fluxIds = array_values(array_filter(array_map('intval', (array) $request->input('flux_ids', []))));

        $query = \App\Models\SmeltingBatch::with(['rawMaterials.material', 'fluxChemicals.chemical'])
            ->where('is_active', true);

        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }
        if ($request->filled('rotary_no')) {
            $query->where('rotary_no', (int) $request->rotary_no);
        }
        if ($request->filled('batch_no')) {
            $query->where('batch_no', 'like', '%' . $request->batch_no . '%');
        }
        if ($request->filled('charge_no')) {
            $query->where('charge_no', 'like', '%' . $request->charge_no . '%');
        }
        if ($request->filled('status') && $request->status !== '') {
            if ((int) $request->status === 0) {
                $query->where('status', 0);
            } else {
                $query->where('status', '>=', 1);
            }
        }
        if ($request->filled('lot_no')) {
            $lotNo = $request->lot_no;
            $query->whereHas('rawMaterials', fn($q) => $q->where('lot_no', 'like', '%' . $lotNo . '%'));
        }
        if (!empty($materialIds)) {
            $query->whereHas('rawMaterials', fn($q) => $q->whereIn('raw_material_id', $materialIds));
        }
        if (!empty($fluxIds)) {
            $query->whereHas('fluxChemicals', fn($q) => $q->whereIn('chemical_id', $fluxIds));
        }

        $sortBy = $request->get('sort_by', 'date');
        $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        if ($groupBy === 'batch' && in_array($sortBy, ['date', 'batch_no'], true)) {
            $query->orderBy($sortBy, $sortDir);
        } else {
            $query->orderByDesc('date')->orderByDesc('id');
        }

        $batches = $query->get();

        // Collect flux columns in priority order
        $priorityFluxes = ['SODA ASH', 'MILL SCALE', 'ANTHRACITE COAL', 'COKE'];
        $fluxNameMap = [];
        foreach ($batches as $b) {
            foreach ($b->fluxChemicals as $fc) {
                if (!empty($fluxIds) && !in_array((int) $fc->chemical_id, $fluxIds, true)) {
                    continue;
                }
                $fname = trim((string) (optional($fc->chemical)->material_name ?? optional($fc->chemical)->secondary_name ?? ('Flux #' . $fc->chemical_id)));
                if ($fname !== '') {
                    $fluxNameMap[strtoupper($fname)] = $fname;
                }
            }
        }
        $fluxColumns = [];
        foreach ($priorityFluxes as $pf) {
            if (isset($fluxNameMap[$pf])) {
                $fluxColumns[] = $fluxNameMap[$pf];
                unset($fluxNameMap[$pf]);
            }
        }
        $remainingFluxes = array_values($fluxNameMap);
        sort($remainingFluxes, SORT_NATURAL | SORT_FLAG_CASE);
        $fluxColumns = array_merge($fluxColumns, $remainingFluxes);

        // Cards summary
        $totalRawAll = 0.0;
        $totalExpAll = 0.0;
        foreach ($batches as $b) {
            foreach ($b->rawMaterials as $rm) {
                if (!empty($materialIds) && !in_array((int) $rm->raw_material_id, $materialIds, true)) {
                    continue;
                }
                $totalRawAll += (float) $rm->raw_material_qty;
                $totalExpAll += (float) $rm->expected_output_qty;
            }
        }
        $cards = [
            'total_raw' => round($totalRawAll, 3),
            'total_expected' => round($totalExpAll, 3),
            'weighted_yield' => $totalRawAll > 0 ? round(($totalExpAll / $totalRawAll) * 100, 2) : 0.0,
            'batches' => $batches->count(),
        ];

        $columns = [];
        $rows = [];
        $totals = [];

        if ($groupBy === 'batch') {
            $columns = [
                ['key' => 'date', 'label' => 'Date', 'type' => 'text'],
                ['key' => 'batch_no', 'label' => 'Batch No', 'type' => 'text'],
                ['key' => 'charge_no', 'label' => 'Charge No', 'type' => 'text'],
                ['key' => 'rotary_no', 'label' => 'Rotary', 'type' => 'text'],
                ['key' => 'start_time', 'label' => 'Start', 'type' => 'text'],
                ['key' => 'end_time', 'label' => 'End', 'type' => 'text'],
                ['key' => 'output_qty', 'label' => 'Output (KG)', 'type' => 'num'],
                ['key' => 'expected_qty', 'label' => 'Expected (KG)', 'type' => 'num'],
                ['key' => 'yield_pct', 'label' => 'Yield %', 'type' => 'pct'],
                ['key' => 'raw_input', 'label' => 'Raw Input (KG)', 'type' => 'num'],
            ];
            foreach ($fluxColumns as $fcName) {
                $columns[] = ['key' => 'flux_' . md5($fcName), 'label' => $fcName . ' (KG)', 'type' => 'num'];
            }
            $columns[] = ['key' => 'lpg_m3', 'label' => 'LPG (m³)', 'type' => 'num'];
            $columns[] = ['key' => 'o2_m3', 'label' => 'O₂ (m³)', 'type' => 'num'];
            $columns[] = ['key' => 'remarks', 'label' => 'Remarks', 'type' => 'text'];
            $columns[] = ['key' => 'status', 'label' => 'Status', 'type' => 'status'];

            $totOut = 0.0; $totExp = 0.0; $totRaw = 0.0; $totLpg = 0.0; $totO2 = 0.0;
            $totFluxes = array_fill_keys($fluxColumns, 0.0);

            foreach ($batches as $b) {
                $rawInput = 0.0;
                $expectedQty = 0.0;
                foreach ($b->rawMaterials as $rm) {
                    $rawInput += (float) $rm->raw_material_qty;
                    $expectedQty += (float) $rm->expected_output_qty;
                }
                $fluxMap = array_fill_keys($fluxColumns, 0.0);
                foreach ($b->fluxChemicals as $fc) {
                    $fname = trim((string) (optional($fc->chemical)->material_name ?? optional($fc->chemical)->secondary_name ?? ('Flux #' . $fc->chemical_id)));
                    if (array_key_exists($fname, $fluxMap)) {
                        $fluxMap[$fname] += (float) $fc->qty;
                    }
                }
                $outQty = (float) ($b->output_qty ?? 0);
                $lpg = (float) ($b->lpg_consumption ?? 0);
                $o2 = (float) ($b->o2_consumption ?? 0);
                $yieldPct = $rawInput > 0 ? round(($expectedQty / $rawInput) * 100, 2) : 0.0;

                $row = [
                    'id' => $b->id,
                    'date' => $b->date ? \Carbon\Carbon::parse($b->date)->format('d/m/Y') : '—',
                    'batch_no' => $b->batch_no ?? '—',
                    'charge_no' => $b->charge_no ?? '—',
            'period' => $b->period ?? '—',
                    'rotary_no' => $b->rotary_no ? 'R' . $b->rotary_no : '—',
                    'start_time' => $b->start_time ? \Carbon\Carbon::parse($b->start_time)->format('H:i') : '—',
                    'end_time' => $b->end_time ? \Carbon\Carbon::parse($b->end_time)->format('H:i') : '—',
                    'output_qty' => round($outQty, 3),
                    'expected_qty' => round($expectedQty, 3),
                    'yield_pct' => $yieldPct,
                    'raw_input' => round($rawInput, 3),
                    'fluxes' => $fluxMap,
                    'lpg_m3' => round($lpg, 3),
                    'o2_m3' => round($o2, 3),
                    'remarks' => $b->remarks ?? '—',
                    'status' => (int) $b->status,
                ];
                foreach ($fluxColumns as $fcName) {
                    $row['flux_' . md5($fcName)] = round($fluxMap[$fcName], 3);
                    $totFluxes[$fcName] += $fluxMap[$fcName];
                }
                $rows[] = $row;

                $totOut += $outQty;
                $totExp += $expectedQty;
                $totRaw += $rawInput;
                $totLpg += $lpg;
                $totO2 += $o2;
            }

            $totals = [
                'date' => 'TOTAL',
                'output_qty' => round($totOut, 3),
                'expected_qty' => round($totExp, 3),
                'yield_pct' => $totRaw > 0 ? round(($totExp / $totRaw) * 100, 2) : 0.0,
                'raw_input' => round($totRaw, 3),
                'lpg_m3' => round($totLpg, 3),
                'o2_m3' => round($totO2, 3),
            ];
            foreach ($fluxColumns as $fcName) {
                $totals['flux_' . md5($fcName)] = round($totFluxes[$fcName], 3);
            }
        } elseif (in_array($groupBy, ['date', 'month', 'rotary'], true)) {
            $firstColLabel = $groupBy === 'date' ? 'Date' : ($groupBy === 'month' ? 'Month' : 'Rotary');
            $columns = [
                ['key' => 'group_label', 'label' => $firstColLabel, 'type' => 'text'],
                ['key' => 'batches', 'label' => 'Batches', 'type' => 'int'],
                ['key' => 'output_qty', 'label' => 'Output (KG)', 'type' => 'num'],
                ['key' => 'expected_qty', 'label' => 'Expected (KG)', 'type' => 'num'],
                ['key' => 'raw_input', 'label' => 'Raw Input (KG)', 'type' => 'num'],
                ['key' => 'yield_pct', 'label' => 'Yield %', 'type' => 'pct'],
            ];
            foreach ($fluxColumns as $fcName) {
                $columns[] = ['key' => 'flux_' . md5($fcName), 'label' => $fcName . ' (KG)', 'type' => 'num'];
            }
            $columns[] = ['key' => 'lpg_m3', 'label' => 'LPG (m³)', 'type' => 'num'];
            $columns[] = ['key' => 'o2_m3', 'label' => 'O₂ (m³)', 'type' => 'num'];
            if ($groupBy === 'rotary') {
                $columns[] = ['key' => 'avg_hrs_per_mt', 'label' => 'Avg Hrs / MT', 'type' => 'num'];
            }

            $groups = [];
            foreach ($batches as $b) {
                $dt = $b->date ? \Carbon\Carbon::parse($b->date) : null;
                if ($groupBy === 'date') {
                    $key = $dt ? $dt->format('Y-m-d') : 'unknown';
                    $label = $dt ? $dt->format('d/m/Y') : '—';
                } elseif ($groupBy === 'month') {
                    $key = $dt ? $dt->format('Y-m') : 'unknown';
                    $label = $dt ? $dt->format('M Y') : '—';
                } else {
                    $key = (string) ($b->rotary_no ?? 'unknown');
                    $label = $b->rotary_no ? 'Rotary ' . $b->rotary_no : '—';
                }

                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'group_label' => $label,
                        'batch_ids' => [],
                        'output_qty' => 0.0,
                        'expected_qty' => 0.0,
                        'raw_input' => 0.0,
                        'fluxes' => array_fill_keys($fluxColumns, 0.0),
                        'lpg_m3' => 0.0,
                        'o2_m3' => 0.0,
                        'total_hrs' => 0.0,
                    ];
                }
                $groups[$key]['batch_ids'][] = $b->id;
                $groups[$key]['output_qty'] += (float) ($b->output_qty ?? 0);
                foreach ($b->rawMaterials as $rm) {
                    $groups[$key]['raw_input'] += (float) $rm->raw_material_qty;
                    $groups[$key]['expected_qty'] += (float) $rm->expected_output_qty;
                }
                foreach ($b->fluxChemicals as $fc) {
                    $fname = trim((string) (optional($fc->chemical)->material_name ?? optional($fc->chemical)->secondary_name ?? ('Flux #' . $fc->chemical_id)));
                    if (array_key_exists($fname, $groups[$key]['fluxes'])) {
                        $groups[$key]['fluxes'][$fname] += (float) $fc->qty;
                    }
                }
                $groups[$key]['lpg_m3'] += (float) ($b->lpg_consumption ?? 0);
                $groups[$key]['o2_m3'] += (float) ($b->o2_consumption ?? 0);
                if ($b->start_time && $b->end_time) {
                    $st = \Carbon\Carbon::parse($b->start_time);
                    $et = \Carbon\Carbon::parse($b->end_time);
                    if ($et->lessThan($st)) {
                        $et->addDay();
                    }
                    $groups[$key]['total_hrs'] += $st->diffInMinutes($et) / 60;
                }
            }

            $totBatches = 0; $totOut = 0.0; $totExp = 0.0; $totRaw = 0.0; $totLpg = 0.0; $totO2 = 0.0; $totHrs = 0.0;
            $totFluxes = array_fill_keys($fluxColumns, 0.0);

            foreach ($groups as $g) {
                $bCount = count($g['batch_ids']);
                $row = [
                    'group_label' => $g['group_label'],
                    'batch_ids' => $g['batch_ids'],
                    'batches' => $bCount,
                    'output_qty' => round($g['output_qty'], 3),
                    'expected_qty' => round($g['expected_qty'], 3),
                    'raw_input' => round($g['raw_input'], 3),
                    'yield_pct' => $g['raw_input'] > 0 ? round(($g['expected_qty'] / $g['raw_input']) * 100, 2) : 0.0,
                    'lpg_m3' => round($g['lpg_m3'], 3),
                    'o2_m3' => round($g['o2_m3'], 3),
                ];
                foreach ($fluxColumns as $fcName) {
                    $row['flux_' . md5($fcName)] = round($g['fluxes'][$fcName], 3);
                    $totFluxes[$fcName] += $g['fluxes'][$fcName];
                }
                if ($groupBy === 'rotary') {
                    $mt = $g['output_qty'] / 1000;
                    $row['avg_hrs_per_mt'] = $mt > 0 ? round($g['total_hrs'] / $mt, 2) : 0.0;
                }
                $rows[] = $row;

                $totBatches += $bCount;
                $totOut += $g['output_qty'];
                $totExp += $g['expected_qty'];
                $totRaw += $g['raw_input'];
                $totLpg += $g['lpg_m3'];
                $totO2 += $g['o2_m3'];
                $totHrs += $g['total_hrs'];
            }

            $totals = [
                'group_label' => 'TOTAL',
                'batches' => $totBatches,
                'output_qty' => round($totOut, 3),
                'expected_qty' => round($totExp, 3),
                'raw_input' => round($totRaw, 3),
                'yield_pct' => $totRaw > 0 ? round(($totExp / $totRaw) * 100, 2) : 0.0,
                'lpg_m3' => round($totLpg, 3),
                'o2_m3' => round($totO2, 3),
            ];
            foreach ($fluxColumns as $fcName) {
                $totals['flux_' . md5($fcName)] = round($totFluxes[$fcName], 3);
            }
            if ($groupBy === 'rotary') {
                $mtAll = $totOut / 1000;
                $totals['avg_hrs_per_mt'] = $mtAll > 0 ? round($totHrs / $mtAll, 2) : 0.0;
            }
        } elseif ($groupBy === 'material') {
            $columns = [
                ['key' => 'material', 'label' => 'Raw Material', 'type' => 'text'],
                ['key' => 'batches', 'label' => 'Batches', 'type' => 'int'],
                ['key' => 'total_qty', 'label' => 'Total Qty (KG)', 'type' => 'num'],
                ['key' => 'weighted_yield_pct', 'label' => 'Weighted Yield %', 'type' => 'pct'],
                ['key' => 'expected', 'label' => 'Expected (KG)', 'type' => 'num'],
            ];
            $groups = [];
            foreach ($batches as $b) {
                foreach ($b->rawMaterials as $rm) {
                    if (!empty($materialIds) && !in_array((int) $rm->raw_material_id, $materialIds, true)) {
                        continue;
                    }
                    $mName = optional($rm->material)->material_name ?? optional($rm->material)->secondary_name ?? ('Material #' . $rm->raw_material_id);
                    $mKey = (string) $rm->raw_material_id;
                    if (!isset($groups[$mKey])) {
                        $groups[$mKey] = [
                            'material' => $mName,
                            'batch_ids' => [],
                            'total_qty' => 0.0,
                            'qty_x_yield' => 0.0,
                            'expected' => 0.0,
                        ];
                    }
                    $groups[$mKey]['batch_ids'][$b->id] = $b->id;
                    $q = (float) $rm->raw_material_qty;
                    $y = (float) $rm->raw_material_yield_pct;
                    $groups[$mKey]['total_qty'] += $q;
                    $groups[$mKey]['qty_x_yield'] += ($q * $y);
                    $groups[$mKey]['expected'] += (float) $rm->expected_output_qty;
                }
            }
            $totQty = 0.0; $totQtyYield = 0.0; $totExp = 0.0;
            foreach ($groups as $g) {
                $bIds = array_values($g['batch_ids']);
                $rows[] = [
                    'material' => $g['material'],
                    'batch_ids' => $bIds,
                    'batches' => count($bIds),
                    'total_qty' => round($g['total_qty'], 3),
                    'weighted_yield_pct' => $g['total_qty'] > 0 ? round($g['qty_x_yield'] / $g['total_qty'], 2) : 0.0,
                    'expected' => round($g['expected'], 3),
                ];
                $totQty += $g['total_qty'];
                $totQtyYield += $g['qty_x_yield'];
                $totExp += $g['expected'];
            }
            $totals = [
                'material' => 'TOTAL',
                'batches' => $batches->count(),
                'total_qty' => round($totQty, 3),
                'weighted_yield_pct' => $totQty > 0 ? round($totQtyYield / $totQty, 2) : 0.0,
                'expected' => round($totExp, 3),
            ];
        } elseif ($groupBy === 'flux') {
            $columns = [
                ['key' => 'flux', 'label' => 'Flux / Chemical', 'type' => 'text'],
                ['key' => 'batches', 'label' => 'Batches', 'type' => 'int'],
                ['key' => 'total_qty', 'label' => 'Total Qty (KG)', 'type' => 'num'],
                ['key' => 'avg_per_batch', 'label' => 'Avg / Batch (KG)', 'type' => 'num'],
                ['key' => 'kg_per_mt', 'label' => 'KG / MT Output', 'type' => 'num'],
            ];
            $groups = [];
            foreach ($batches as $b) {
                $bOut = (float) ($b->output_qty ?? 0);
                foreach ($b->fluxChemicals as $fc) {
                    if (!empty($fluxIds) && !in_array((int) $fc->chemical_id, $fluxIds, true)) {
                        continue;
                    }
                    $fName = optional($fc->chemical)->material_name ?? optional($fc->chemical)->secondary_name ?? ('Flux #' . $fc->chemical_id);
                    $fKey = (string) $fc->chemical_id;
                    if (!isset($groups[$fKey])) {
                        $groups[$fKey] = [
                            'flux' => $fName,
                            'batch_ids' => [],
                            'total_qty' => 0.0,
                            'batch_outputs' => [],
                        ];
                    }
                    $groups[$fKey]['batch_ids'][$b->id] = $b->id;
                    $groups[$fKey]['batch_outputs'][$b->id] = $bOut;
                    $groups[$fKey]['total_qty'] += (float) $fc->qty;
                }
            }
            $totQty = 0.0; $totOutAll = 0.0;
            foreach ($batches as $b) {
                $totOutAll += (float) ($b->output_qty ?? 0);
            }
            foreach ($groups as $g) {
                $bIds = array_values($g['batch_ids']);
                $bCount = count($bIds);
                $sumOut = array_sum($g['batch_outputs']);
                $mt = $sumOut / 1000;
                $rows[] = [
                    'flux' => $g['flux'],
                    'batch_ids' => $bIds,
                    'batches' => $bCount,
                    'total_qty' => round($g['total_qty'], 3),
                    'avg_per_batch' => $bCount > 0 ? round($g['total_qty'] / $bCount, 3) : 0.0,
                    'kg_per_mt' => $mt > 0 ? round($g['total_qty'] / $mt, 2) : 0.0,
                ];
                $totQty += $g['total_qty'];
            }
            $mtAll = $totOutAll / 1000;
            $totals = [
                'flux' => 'TOTAL',
                'batches' => $batches->count(),
                'total_qty' => round($totQty, 3),
                'avg_per_batch' => $batches->count() > 0 ? round($totQty / $batches->count(), 3) : 0.0,
                'kg_per_mt' => $mtAll > 0 ? round($totQty / $mtAll, 2) : 0.0,
            ];
        } elseif ($groupBy === 'material_date') {
            $columns = [
                ['key' => 'date', 'label' => 'Date', 'type' => 'text'],
                ['key' => 'material', 'label' => 'Raw Material', 'type' => 'text'],
                ['key' => 'lot_no', 'label' => 'Lot No', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'Qty (KG)', 'type' => 'num'],
                ['key' => 'yield_pct', 'label' => 'Yield %', 'type' => 'pct'],
                ['key' => 'expected', 'label' => 'Expected (KG)', 'type' => 'num'],
            ];
            $totQty = 0.0; $totQtyYield = 0.0; $totExp = 0.0;
            foreach ($batches as $b) {
                $dStr = $b->date ? \Carbon\Carbon::parse($b->date)->format('d/m/Y') : '—';
                foreach ($b->rawMaterials as $rm) {
                    if (!empty($materialIds) && !in_array((int) $rm->raw_material_id, $materialIds, true)) {
                        continue;
                    }
                    $mName = optional($rm->material)->material_name ?? optional($rm->material)->secondary_name ?? ('Material #' . $rm->raw_material_id);
                    $q = (float) $rm->raw_material_qty;
                    $y = (float) $rm->raw_material_yield_pct;
                    $e = (float) $rm->expected_output_qty;
                    $rows[] = [
                        'id' => $b->id,
                        'batch_ids' => [$b->id],
                        'date' => $dStr,
                        'material' => $mName,
                        'lot_no' => $rm->lot_no ?: ($rm->bbsu_batch_no ?: '—'),
                        'qty' => round($q, 3),
                        'yield_pct' => round($y, 2),
                        'expected' => round($e, 3),
                    ];
                    $totQty += $q;
                    $totQtyYield += ($q * $y);
                    $totExp += $e;
                }
            }
            $totals = [
                'date' => 'TOTAL',
                'qty' => round($totQty, 3),
                'yield_pct' => $totQty > 0 ? round($totQtyYield / $totQty, 2) : 0.0,
                'expected' => round($totExp, 3),
            ];
        } elseif ($groupBy === 'flux_date') {
            $columns = [
                ['key' => 'date', 'label' => 'Date', 'type' => 'text'],
                ['key' => 'flux', 'label' => 'Flux / Chemical', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'Qty (KG)', 'type' => 'num'],
                ['key' => 'kg_per_mt', 'label' => 'KG / MT Output', 'type' => 'num'],
            ];
            $totQty = 0.0; $totOutAll = 0.0;
            foreach ($batches as $b) {
                $dStr = $b->date ? \Carbon\Carbon::parse($b->date)->format('d/m/Y') : '—';
                $bOut = (float) ($b->output_qty ?? 0);
                $totOutAll += $bOut;
                $mt = $bOut / 1000;
                foreach ($b->fluxChemicals as $fc) {
                    if (!empty($fluxIds) && !in_array((int) $fc->chemical_id, $fluxIds, true)) {
                        continue;
                    }
                    $fName = optional($fc->chemical)->material_name ?? optional($fc->chemical)->secondary_name ?? ('Flux #' . $fc->chemical_id);
                    $q = (float) $fc->qty;
                    $rows[] = [
                        'id' => $b->id,
                        'batch_ids' => [$b->id],
                        'date' => $dStr,
                        'flux' => $fName,
                        'qty' => round($q, 3),
                        'kg_per_mt' => $mt > 0 ? round($q / $mt, 2) : 0.0,
                    ];
                    $totQty += $q;
                }
            }
            $mtAll = $totOutAll / 1000;
            $totals = [
                'date' => 'TOTAL',
                'qty' => round($totQty, 3),
                'kg_per_mt' => $mtAll > 0 ? round($totQty / $mtAll, 2) : 0.0,
            ];
        }

        // Pagination only in batch / material_date / flux_date modes (unless all=1)
        $isPaginatedMode = in_array($groupBy, ['batch', 'material_date', 'flux_date'], true) && (int) $request->get('all', 0) !== 1;
        $totalRows = count($rows);
        $perPage = max(1, min((int) $request->get('per_page', 50), 500));
        $page = max(1, (int) $request->get('page', 1));
        $lastPage = $isPaginatedMode ? max(1, (int) ceil($totalRows / $perPage)) : 1;
        if ($isPaginatedMode) {
            $rows = array_slice($rows, ($page - 1) * $perPage, $perPage);
        }

        return response()->json([
            'status' => 'ok',
            'columns' => $columns,
            'rows' => array_values($rows),
            'totals' => $totals,
            'flux_columns' => $fluxColumns,
            'cards' => $cards,
            'meta' => [
                'total' => $totalRows,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
                'paginated' => $isPaginatedMode,
            ],
        ]);
    }

    public function smeltingWorkflow($id): \Illuminate\Http\JsonResponse
    {
        $timeline = \App\Services\WorkflowService::getTimeline('smelting', (int) $id);
        return response()->json(['status' => 'ok', 'data' => $timeline]);
    }

    public function refiningWorkflow($id): \Illuminate\Http\JsonResponse
    {
        $timeline = \App\Services\WorkflowService::getTimeline('refining', (int) $id);
        return response()->json(['status' => 'ok', 'data' => $timeline]);
    }

    public function smeltingPrintMeta($id): \Illuminate\Http\JsonResponse
    {
        $c = \App\Models\Company::first();
        return response()->json([
            'status' => 'ok',
            'data' => $c ? $c->only([
                'company_name', 'legal_name', 'plot_number', 'zone',
                'city', 'country', 'contact_phone', 'contact_email', 'document_prefix'
            ]) : null,
        ]);
    }

    public function refiningPrintMeta($id): \Illuminate\Http\JsonResponse
    {
        return $this->smeltingPrintMeta($id);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // LOT FLOW REPORT (Receiving -> Acid Test -> BBSU)
    // ═══════════════════════════════════════════════════════════════════════
    public function lotFlowFilters(): \Illuminate\Http\JsonResponse
    {
        $suppliers = DB::table('suppliers')
            ->select('id', 'supplier_name as name')
            ->where('is_active', 1)
            ->orderBy('supplier_name')
            ->get();

        $materials = DB::table('materials')
            ->select('id', DB::raw('COALESCE(material_name, secondary_name, CONCAT("Material #", id)) as name'))
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        $categories = DB::table('acid_stock_conditions')
            ->select('stock_code', 'description')
            ->orderBy('stock_code')
            ->get();

        $stages = [
            'Manual Test',
            'Receiving (Draft)',
            'Awaiting Test',
            'Testing In Progress',
            'Ready (Unused)',
            'Partially Used in BBSU',
            'Fully Consumed',
        ];

        return response()->json([
            'status' => 'ok',
            'data' => [
                'suppliers' => $suppliers,
                'materials' => $materials,
                'categories' => $categories,
                'stages' => $stages,
            ],
        ]);
    }

    public function lotFlow(Request $request): \Illuminate\Http\JsonResponse
    {
        $groupBy = $request->get('group_by', 'lot');
        if (!in_array($groupBy, ['lot', 'bbsu_batch'], true)) {
            $groupBy = 'lot';
        }

        if ($groupBy === 'bbsu_batch') {
            $bQuery = DB::table('bbsu_batches as bb')
                ->where('bb.is_active', 1)
                ->where('bb.status', '!=', 4);

            if ($request->filled('bbsu_batch_no')) {
                $bQuery->where('bb.batch_no', 'like', '%' . $request->bbsu_batch_no . '%');
            }
            if ($request->filled('date_from')) {
                $bQuery->whereDate('bb.doc_date', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $bQuery->whereDate('bb.doc_date', '<=', $request->date_to);
            }

            $batches = $bQuery->orderByDesc('bb.doc_date')->orderByDesc('bb.id')->get();
            $batchIds = $batches->pluck('id')->all();

            $inputsByBatch = [];
            if (!empty($batchIds)) {
                $ins = DB::table('bbsu_input_details')
                    ->whereIn('bbsu_batch_id', $batchIds)
                    ->where('is_active', 1)
                    ->get();
                foreach ($ins as $in) {
                    $inputsByBatch[$in->bbsu_batch_id][] = [
                        'lot_no' => (string) $in->lot_no,
                        'qty' => round((float) $in->quantity, 3),
                        'acid_pct' => round((float) $in->acid_percentage, 2),
                    ];
                }
            }

            $lotFilter = $request->filled('lot_no') ? trim((string) $request->lot_no) : '';
            $rows = [];
            $totInput = 0.0;
            foreach ($batches as $b) {
                $lots = $inputsByBatch[$b->id] ?? [];
                if ($lotFilter !== '') {
                    $hasLot = false;
                    foreach ($lots as $l) {
                        if (stripos($l['lot_no'], $lotFilter) !== false) {
                            $hasLot = true;
                            break;
                        }
                    }
                    if (!$hasLot) {
                        continue;
                    }
                }
                $sumQty = array_sum(array_column($lots, 'qty'));
                $totInput += $sumQty;
                $sNum = (int) $b->status;
                $sLbl = match ($sNum) {
                    0 => 'Draft',
                    1, 2 => 'Submitted',
                    3 => 'Completed',
                    4 => 'Cancelled',
                    default => 'Draft',
                };
                $rows[] = [
                    'id' => $b->id,
                    'batch_no' => $b->batch_no,
                    'doc_date' => $b->doc_date ? \Carbon\Carbon::parse($b->doc_date)->format('d/m/Y') : '—',
                    'category' => $b->category ?? '—',
                    'status' => $sNum,
                    'status_label' => $sLbl,
                    'lots_count' => count($lots),
                    'total_input' => round($sumQty, 3),
                    'lots' => $lots,
                ];
            }

            $totalRows = count($rows);
            $perPage = max(1, min((int) $request->get('per_page', 50), 500));
            $page = max(1, (int) $request->get('page', 1));
            $all = (int) $request->get('all', 0) === 1;
            $lastPage = $all ? 1 : max(1, (int) ceil($totalRows / $perPage));
            $pagedRows = $all ? $rows : array_slice($rows, ($page - 1) * $perPage, $perPage);

            return response()->json([
                'status' => 'ok',
                'group_by' => 'bbsu_batch',
                'rows' => array_values($pagedRows),
                'totals' => [
                    'batches' => $totalRows,
                    'total_input' => round($totInput, 3),
                ],
                'cards' => [
                    'total_lots' => $totalRows,
                    'received_qty' => 0,
                    'net_usable' => 0,
                    'used_qty' => round($totInput, 3),
                    'balance_qty' => 0,
                    'fully_consumed_lots' => 0,
                    'over_used_lots' => 0,
                ],
                'meta' => [
                    'total' => $totalRows,
                    'page' => $page,
                    'per_page' => $perPage,
                    'last_page' => $lastPage,
                ],
            ]);
        }

        // ── group_by = lot ──
        // 1. Receivings aggregated per lot_no
        $recRows = DB::table('receivings as r')
            ->leftJoin('suppliers as s', 's.id', '=', 'r.supplier_id')
            ->where('r.is_active', 1)
            ->whereNotNull('r.lot_no')
            ->where('r.lot_no', '!=', '')
            ->select(
                DB::raw('CAST(r.lot_no AS CHAR) as lot_key'),
                DB::raw('SUM(COALESCE(r.received_qty, 0)) as received_qty'),
                DB::raw('MAX(COALESCE(r.receipt_date, r.created_at)) as arrival_date'),
                DB::raw('MIN(r.status) as min_status'),
                DB::raw('MAX(r.supplier_id) as supplier_id'),
                DB::raw('MAX(r.material_id) as material_id'),
                DB::raw('MAX(s.supplier_name) as supplier_name')
            )
            ->groupBy(DB::raw('CAST(r.lot_no AS CHAR)'))
            ->get()
            ->keyBy('lot_key');

        // 2. Acid test headers (is_active = 1)
        $acidHeaders = DB::table('acid_test_header as ah')
            ->leftJoin('suppliers as s', 's.id', '=', 'ah.supplier_id')
            ->where('ah.is_active', 1)
            ->whereNotNull('ah.lot_number')
            ->where('ah.lot_number', '!=', '')
            ->select(
                'ah.id',
                DB::raw('CAST(ah.lot_number AS CHAR) as lot_key'),
                'ah.status',
                'ah.test_date',
                'ah.supplier_id',
                's.supplier_name'
            )
            ->orderByDesc('ah.id')
            ->get()
            ->groupBy('lot_key');

        // 3. Net usable & weighted acid % per acid_test_header (is_active = 1 only)
        $netStats = DB::table('acid_test_percentage_details')
            ->where('is_active', 1)
            ->select(
                'acid_test_id',
                DB::raw('SUM(net_weight) as net_usable'),
                DB::raw('SUM(net_weight * COALESCE(avg_acid_pct, 0)) / NULLIF(SUM(net_weight), 0) as avg_acid_pct')
            )
            ->groupBy('acid_test_id')
            ->get()
            ->keyBy('acid_test_id');

        // 4. BBSU usage per lot_no (active details + active non-cancelled batches)
        $bbsuRows = DB::table('bbsu_input_details as bid')
            ->join('bbsu_batches as bb', 'bb.id', '=', 'bid.bbsu_batch_id')
            ->where('bid.is_active', 1)
            ->where('bb.is_active', 1)
            ->where('bb.status', '!=', 4)
            ->whereNotNull('bid.lot_no')
            ->where('bid.lot_no', '!=', '')
            ->select(
                DB::raw('CAST(bid.lot_no AS CHAR) as lot_key'),
                'bb.id as batch_id',
                'bb.batch_no',
                'bb.doc_date',
                'bid.quantity',
                'bid.acid_percentage'
            )
            ->get()
            ->groupBy('lot_key');

        // Union of all lot keys
        $allKeys = collect()
            ->merge($recRows->keys())
            ->merge($acidHeaders->keys())
            ->unique()
            ->values();

        $lotFilter = $request->filled('lot_no') ? trim((string) $request->lot_no) : '';
        $supFilter = $request->filled('supplier_id') ? (int) $request->supplier_id : null;
        $matFilter = $request->filled('material_id') ? (int) $request->material_id : null;
        $stageFilter = $request->filled('stage') ? (string) $request->stage : '';
        $balFilter = $request->get('balance', 'all');
        $recStatusFilter = $request->filled('receiving_status') && $request->receiving_status !== '' ? (string) $request->receiving_status : '';
        $testStatusFilter = $request->filled('test_status') && $request->test_status !== '' ? (string) $request->test_status : '';
        $bbsuBatchFilter = $request->filled('bbsu_batch_no') ? trim((string) $request->bbsu_batch_no) : '';
        $acidMin = $request->filled('acid_min') ? (float) $request->acid_min : null;
        $acidMax = $request->filled('acid_max') ? (float) $request->acid_max : null;
        $dateFrom = $request->filled('date_from') ? $request->date_from : null;
        $dateTo = $request->filled('date_to') ? $request->date_to : null;

        $rows = [];
        $totRec = 0.0; $totNet = 0.0; $totUsed = 0.0; $totBal = 0.0;
        $fullyConsumedCount = 0; $overUsedCount = 0;

        foreach ($allKeys as $lotKey) {
            $rec = $recRows->get($lotKey);
            $ahList = $acidHeaders->get($lotKey);
            $ah = $ahList ? $ahList->first() : null;
            $bbList = $bbsuRows->get($lotKey, collect());

            $recStatus = $rec ? (int) $rec->min_status : null;
            $recStatusLbl = $recStatus === null ? 'Not in Receiving' : match ($recStatus) {
                0 => 'Draft',
                1, 2 => 'Submitted',
                3 => 'Completed',
                4 => 'Cancelled',
                default => 'Draft',
            };

            $testStatus = $ah ? (int) $ah->status : null;
            $testStatusLbl = $testStatus === null ? 'Not Started' : ($testStatus === 0 ? 'Draft' : 'Submitted');

            $netStat = $ah ? $netStats->get($ah->id) : null;
            $netUsable = $netStat ? round((float) $netStat->net_usable, 3) : 0.0;
            $usedQty = round((float) $bbList->sum('quantity'), 3);
            $balanceQty = max(0.0, round($netUsable - $usedQty, 3));
            $usedPct = $netUsable > 0 ? round(($usedQty / $netUsable) * 100, 1) : 0.0;
            $overUsed = $usedQty > ($netUsable + 0.001);

            if (!$rec) {
                $stage = 'Manual Test';
            } elseif ($recStatus !== 1 && $recStatus !== 2 && $recStatus !== 3) {
                $stage = 'Receiving (Draft)';
            } elseif (!$ah) {
                $stage = 'Awaiting Test';
            } elseif ($testStatus < 1) {
                $stage = 'Testing In Progress';
            } elseif ($usedQty <= 0) {
                $stage = 'Ready (Unused)';
            } elseif ($balanceQty <= 0) {
                $stage = 'Fully Consumed';
            } else {
                $stage = 'Partially Used in BBSU';
            }

            $arrivalRaw = $rec?->arrival_date ?? $ah?->test_date ?? null;
            $arrivalYmd = $arrivalRaw ? \Carbon\Carbon::parse($arrivalRaw)->format('Y-m-d') : null;
            $supId = $rec?->supplier_id ?? $ah?->supplier_id ?? null;
            $matId = $rec?->material_id ?? null;
            $acidPct = $netStat ? round((float) ($netStat->avg_acid_pct ?? 0), 2) : null;

            // Filters
            if ($lotFilter !== '' && stripos($lotKey, $lotFilter) === false) continue;
            if ($supFilter !== null && (int) $supId !== $supFilter) continue;
            if ($matFilter !== null && (int) $matId !== $matFilter) continue;
            if ($stageFilter !== '' && $stage !== $stageFilter) continue;
            if ($balFilter === 'has' && $balanceQty <= 0) continue;
            if ($balFilter === 'zero' && $balanceQty > 0) continue;
            if ($recStatusFilter !== '') {
                if ($recStatusFilter === 'none' && $recStatus !== null) continue;
                if ($recStatusFilter !== 'none' && (string) $recStatus !== $recStatusFilter) continue;
            }
            if ($testStatusFilter !== '') {
                if ($testStatusFilter === 'none' && $testStatus !== null) continue;
                if ($testStatusFilter === '0' && $testStatus !== 0) continue;
                if ($testStatusFilter === '1' && ($testStatus === null || $testStatus < 1)) continue;
            }
            if ($bbsuBatchFilter !== '') {
                $matchBatch = $bbList->contains(fn($x) => stripos((string) $x->batch_no, $bbsuBatchFilter) !== false);
                if (!$matchBatch) continue;
            }
            if ($acidMin !== null && ($acidPct === null || $acidPct < $acidMin)) continue;
            if ($acidMax !== null && ($acidPct === null || $acidPct > $acidMax)) continue;
            if ($dateFrom && (!$arrivalYmd || $arrivalYmd < $dateFrom)) continue;
            if ($dateTo && (!$arrivalYmd || $arrivalYmd > $dateTo)) continue;

            $recQty = $rec ? round((float) $rec->received_qty, 3) : 0.0;
            $totRec += $recQty;
            $totNet += $netUsable;
            $totUsed += $usedQty;
            $totBal += $balanceQty;
            if ($stage === 'Fully Consumed') $fullyConsumedCount++;
            if ($overUsed) $overUsedCount++;

            $rows[] = [
                'lot_no' => $lotKey,
                'supplier_name' => $rec?->supplier_name ?? $ah?->supplier_name ?? '—',
                'arrival_date' => $arrivalRaw ? \Carbon\Carbon::parse($arrivalRaw)->format('d/m/Y') : '—',
                'arrival_sort' => $arrivalYmd ?? '0000-00-00',
                'received_qty' => $recQty,
                'receiving_status' => $recStatus,
                'receiving_status_label' => $recStatusLbl,
                'test_status_label' => $testStatusLbl,
                'test_date' => $ah?->test_date ? \Carbon\Carbon::parse($ah->test_date)->format('d/m/Y') : '—',
                'net_usable' => $netUsable,
                'acid_pct' => $acidPct ?? 0.0,
                'used_qty' => $usedQty,
                'balance_qty' => $balanceQty,
                'used_pct' => $usedPct,
                'stage' => $stage,
                'over_used' => $overUsed,
                'batches_count' => $bbList->pluck('batch_id')->unique()->count(),
                'batch_nos' => $bbList->pluck('batch_no')->unique()->values()->all(),
                'acid_test_id' => $ah?->id,
            ];
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'arrival_date');
        $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        usort($rows, function ($a, $b) use ($sortBy, $sortDir) {
            $key = $sortBy === 'arrival_date' ? 'arrival_sort' : $sortBy;
            $va = $a[$key] ?? '';
            $vb = $b[$key] ?? '';
            $cmp = is_numeric($va) && is_numeric($vb) ? ($va <=> $vb) : strcmp((string) $va, (string) $vb);
            return $sortDir === 'asc' ? $cmp : -$cmp;
        });

        $totalRows = count($rows);
        $perPage = max(1, min((int) $request->get('per_page', 50), 500));
        $page = max(1, (int) $request->get('page', 1));
        $all = (int) $request->get('all', 0) === 1;
        $lastPage = $all ? 1 : max(1, (int) ceil($totalRows / $perPage));
        $pagedRows = $all ? $rows : array_slice($rows, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'status' => 'ok',
            'group_by' => 'lot',
            'rows' => array_values($pagedRows),
            'totals' => [
                'received_qty' => round($totRec, 3),
                'net_usable' => round($totNet, 3),
                'used_qty' => round($totUsed, 3),
                'balance_qty' => round($totBal, 3),
            ],
            'cards' => [
                'total_lots' => $totalRows,
                'received_qty' => round($totRec, 3),
                'net_usable' => round($totNet, 3),
                'used_qty' => round($totUsed, 3),
                'balance_qty' => round($totBal, 3),
                'fully_consumed_lots' => $fullyConsumedCount,
                'over_used_lots' => $overUsedCount,
            ],
            'meta' => [
                'total' => $totalRows,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
            ],
        ]);
    }

    public function lotFlowDetail(string $lotNo): \Illuminate\Http\JsonResponse
    {
        $lotKey = trim($lotNo);

        $rec = DB::table('receivings as r')
            ->leftJoin('suppliers as s', 's.id', '=', 'r.supplier_id')
            ->leftJoin('materials as m', 'm.id', '=', 'r.material_id')
            ->where('r.is_active', 1)
            ->whereRaw('CAST(r.lot_no AS CHAR) = ?', [$lotKey])
            ->select(
                DB::raw('SUM(COALESCE(r.received_qty, 0)) as qty'),
                DB::raw('MAX(COALESCE(r.receipt_date, r.created_at)) as receipt_date'),
                DB::raw('MIN(r.status) as status'),
                DB::raw('MAX(s.supplier_name) as supplier'),
                DB::raw('MAX(COALESCE(m.material_name, m.secondary_name)) as material')
            )
            ->first();

        $ah = DB::table('acid_test_header')
            ->where('is_active', 1)
            ->whereRaw('CAST(lot_number AS CHAR) = ?', [$lotKey])
            ->orderByDesc('id')
            ->first();

        $netUsable = 0.0;
        $pallets = collect();
        if ($ah) {
            $pallets = DB::table('acid_test_percentage_details')
                ->where('acid_test_id', $ah->id)
                ->where('is_active', 1)
                ->get();
            $netUsable = round((float) $pallets->sum('net_weight'), 3);
        }

        $stockDesc = DB::table('acid_stock_conditions')
            ->pluck('description', 'stock_code')
            ->toArray();

        $bbRows = DB::table('bbsu_input_details as bid')
            ->join('bbsu_batches as bb', 'bb.id', '=', 'bid.bbsu_batch_id')
            ->where('bid.is_active', 1)
            ->where('bb.is_active', 1)
            ->where('bb.status', '!=', 4)
            ->whereRaw('CAST(bid.lot_no AS CHAR) = ?', [$lotKey])
            ->select(
                'bb.id as batch_id',
                'bb.batch_no',
                'bb.doc_date',
                'bb.category',
                'bb.status',
                'bid.quantity',
                'bid.material_breakdown'
            )
            ->orderBy('bb.doc_date')
            ->orderBy('bb.id')
            ->get();

        $running = $netUsable;
        $bbsuUsage = [];
        $usedByCode = [];
        foreach ($bbRows as $row) {
            $qtyUsed = round((float) $row->quantity, 3);
            $running = round($running - $qtyUsed, 3);
            $bd = json_decode($row->material_breakdown ?? '[]', true);
            if (!is_array($bd)) $bd = [];
            $bdMapped = [];
            foreach ($bd as $item) {
                $code = (string) ($item['stock_code'] ?? $item['code'] ?? '');
                $q = (float) ($item['qty'] ?? $item['quantity'] ?? 0);
                if ($code !== '') {
                    $usedByCode[$code] = ($usedByCode[$code] ?? 0) + $q;
                }
                $bdMapped[] = [
                    'stock_code' => $code,
                    'description' => $stockDesc[$code] ?? ($item['description'] ?? $code),
                    'qty' => round($q, 3),
                ];
            }
            $sNum = (int) $row->status;
            $bbsuUsage[] = [
                'batch_id' => $row->batch_id,
                'batch_no' => $row->batch_no,
                'doc_date' => $row->doc_date ? \Carbon\Carbon::parse($row->doc_date)->format('d/m/Y') : '—',
                'category' => $row->category ?? '—',
                'status' => $sNum,
                'status_label' => match ($sNum) { 0 => 'Draft', 1, 2 => 'Submitted', 3 => 'Completed', 4 => 'Cancelled', default => 'Draft' },
                'qty_used' => $qtyUsed,
                'material_breakdown' => $bdMapped,
                'running_balance' => $running,
            ];
        }

        // Category balance
        $netByCode = [];
        foreach ($pallets as $p) {
            $code = (string) ($p->stock_code ?? $p->ulab_type ?? 'UNCLASSIFIED');
            $netByCode[$code] = ($netByCode[$code] ?? 0) + (float) $p->net_weight;
        }
        $allCodes = array_unique(array_merge(array_keys($netByCode), array_keys($usedByCode)));
        $catBalance = [];
        foreach ($allCodes as $code) {
            $n = round($netByCode[$code] ?? 0, 3);
            $u = round($usedByCode[$code] ?? 0, 3);
            $catBalance[] = [
                'stock_code' => $code,
                'description' => $stockDesc[$code] ?? $code,
                'net_weight' => $n,
                'used' => $u,
                'balance' => round(max(0, $n - $u), 3),
            ];
        }

        $totalUsed = round((float) $bbRows->sum('quantity'), 3);
        $recStatus = $rec && $rec->status !== null ? (int) $rec->status : null;

        return response()->json([
            'status' => 'ok',
            'data' => [
                'lot_no' => $lotKey,
                'receiving' => $rec && $rec->qty !== null ? [
                    'date' => $rec->receipt_date ? \Carbon\Carbon::parse($rec->receipt_date)->format('d/m/Y') : '—',
                    'qty' => round((float) $rec->qty, 3),
                    'supplier' => $rec->supplier ?? '—',
                    'material' => $rec->material ?? '—',
                    'status' => $recStatus,
                    'status_label' => $recStatus === null ? 'Not in Receiving' : match ($recStatus) { 0 => 'Draft', 1, 2 => 'Submitted', 3 => 'Completed', 4 => 'Cancelled', default => 'Draft' },
                ] : null,
                'acid_test' => $ah ? [
                    'date' => $ah->test_date ? \Carbon\Carbon::parse($ah->test_date)->format('d/m/Y') : '—',
                    'status' => (int) $ah->status,
                    'status_label' => (int) $ah->status >= 1 ? 'Submitted' : 'Draft',
                    'net_usable' => $netUsable,
                    'acid_pct' => $netUsable > 0 ? round($pallets->sum(fn($p) => (float) $p->net_weight * (float) ($p->avg_acid_pct ?? 0)) / $netUsable, 2) : 0,
                ] : null,
                'bbsu_usage' => $bbsuUsage,
                'category_balance' => $catBalance,
                'totals' => [
                    'net_usable' => $netUsable,
                    'used_qty' => $totalUsed,
                    'balance_qty' => round(max(0, $netUsable - $totalUsed), 3),
                ],
                'over_used' => $totalUsed > ($netUsable + 0.001),
            ],
        ]);
    }

    public function lotFlowBatchLots(int $batchId): \Illuminate\Http\JsonResponse
    {
        $batch = DB::table('bbsu_batches')
            ->where('id', $batchId)
            ->where('is_active', 1)
            ->first();

        if (!$batch) {
            return response()->json(['status' => 'error', 'message' => 'BBSU batch not found.'], 404);
        }

        $details = DB::table('bbsu_input_details')
            ->where('bbsu_batch_id', $batchId)
            ->where('is_active', 1)
            ->get();

        $lotKeys = $details->pluck('lot_no')
            ->map(fn($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($lotKeys)) {
            return response()->json([
                'status' => 'ok',
                'data' => [
                    'batch' => [
                        'id' => $batch->id,
                        'batch_no' => $batch->batch_no,
                        'doc_date' => $batch->doc_date ? \Carbon\Carbon::parse($batch->doc_date)->format('d/m/Y') : '—',
                        'category' => $batch->category ?? '—',
                    ],
                    'total_lots' => 0,
                    'total_qty' => 0,
                    'weighted_acid' => 0,
                    'lots' => [],
                ],
            ]);
        }

        $recRows = DB::table('receivings as r')
            ->leftJoin('suppliers as s', 's.id', '=', 'r.supplier_id')
            ->where('r.is_active', 1)
            ->whereIn(DB::raw('CAST(r.lot_no AS CHAR)'), $lotKeys)
            ->select(
                DB::raw('CAST(r.lot_no AS CHAR) as lot_key'),
                DB::raw('MIN(r.status) as min_status'),
                DB::raw('MAX(s.supplier_name) as supplier_name')
            )
            ->groupBy(DB::raw('CAST(r.lot_no AS CHAR)'))
            ->get()
            ->keyBy('lot_key');

        $acidHeaders = DB::table('acid_test_header as ah')
            ->leftJoin('suppliers as s', 's.id', '=', 'ah.supplier_id')
            ->where('ah.is_active', 1)
            ->whereIn(DB::raw('CAST(ah.lot_number AS CHAR)'), $lotKeys)
            ->select('ah.id', DB::raw('CAST(ah.lot_number AS CHAR) as lot_key'), 'ah.status', 's.supplier_name')
            ->orderByDesc('ah.id')
            ->get()
            ->groupBy('lot_key');

        $ahIds = $acidHeaders->flatten(1)->pluck('id')->unique()->values()->all();
        $netByHeader = !empty($ahIds)
            ? DB::table('acid_test_percentage_details')
                ->whereIn('acid_test_id', $ahIds)
                ->where('is_active', 1)
                ->select('acid_test_id', DB::raw('SUM(net_weight) as net_usable'))
                ->groupBy('acid_test_id')
                ->pluck('net_usable', 'acid_test_id')
            : collect();

        $stockDesc = DB::table('acid_stock_conditions')
            ->pluck('description', 'stock_code')
            ->toArray();

        $allUsage = DB::table('bbsu_input_details as bid')
            ->join('bbsu_batches as bb', 'bb.id', '=', 'bid.bbsu_batch_id')
            ->where('bid.is_active', 1)
            ->where('bb.is_active', 1)
            ->where('bb.status', '!=', 4)
            ->whereIn(DB::raw('CAST(bid.lot_no AS CHAR)'), $lotKeys)
            ->select(
                DB::raw('CAST(bid.lot_no AS CHAR) as lot_key'),
                'bb.id as batch_id',
                'bb.doc_date',
                'bid.quantity'
            )
            ->get()
            ->groupBy('lot_key');

        $totalQty = round((float) $details->sum('quantity'), 3);
        $weightedAcidNum = 0.0;
        $lots = [];

        foreach ($details as $d) {
            $lotKey = trim((string) $d->lot_no);
            $qty = round((float) $d->quantity, 3);
            $acid = round((float) ($d->acid_percentage ?? 0), 2);
            $weightedAcidNum += ($qty * $acid);

            $rec = $recRows->get($lotKey);
            $ahList = $acidHeaders->get($lotKey);
            $ah = $ahList ? $ahList->first() : null;
            $netUsable = $ah ? (float) ($netByHeader[$ah->id] ?? 0) : 0.0;

            $lotUsages = $allUsage->get($lotKey, collect());
            $totalUsedAll = (float) $lotUsages->sum('quantity');
            $usedUpToThis = (float) $lotUsages->filter(function ($u) use ($batch) {
                $uDate = (string) ($u->doc_date ?? '');
                $bDate = (string) ($batch->doc_date ?? '');
                return $uDate < $bDate || ($uDate === $bDate && (int) $u->batch_id <= (int) $batch->id);
            })->sum('quantity');

            $balanceAfter = round(max(0.0, $netUsable - $usedUpToThis), 3);
            $balAll = round(max(0.0, $netUsable - $totalUsedAll), 3);

            $recStatus = $rec ? (int) $rec->min_status : null;
            $testStatus = $ah ? (int) $ah->status : null;

            if (!$rec) {
                $stage = 'Manual Test';
            } elseif (!in_array($recStatus, [1, 2, 3], true)) {
                $stage = 'Receiving (Draft)';
            } elseif (!$ah) {
                $stage = 'Awaiting Test';
            } elseif ($testStatus < 1) {
                $stage = 'Testing In Progress';
            } elseif ($totalUsedAll <= 0) {
                $stage = 'Ready (Unused)';
            } elseif ($balAll <= 0) {
                $stage = 'Fully Consumed';
            } else {
                $stage = 'Partially Used in BBSU';
            }

            $bd = json_decode($d->material_breakdown ?? '[]', true);
            if (!is_array($bd)) $bd = [];
            $bdMapped = [];
            foreach ($bd as $item) {
                $code = (string) ($item['stock_code'] ?? $item['code'] ?? '');
                $bdMapped[] = [
                    'stock_code' => $code,
                    'description' => $stockDesc[$code] ?? ($item['description'] ?? $code),
                    'qty' => round((float) ($item['qty'] ?? $item['quantity'] ?? 0), 3),
                ];
            }

            $lots[] = [
                'lot_no' => $lotKey,
                'supplier_name' => $rec?->supplier_name ?? $ah?->supplier_name ?? '—',
                'qty' => $qty,
                'pct_of_batch' => $totalQty > 0 ? round(($qty / $totalQty) * 100, 1) : 0.0,
                'acid_pct' => $acid,
                'material_breakdown' => $bdMapped,
                'stage' => $stage,
                'balance_after' => $balanceAfter,
            ];
        }

        usort($lots, fn($a, $b) => $b['qty'] <=> $a['qty']);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'batch' => [
                    'id' => $batch->id,
                    'batch_no' => $batch->batch_no,
                    'doc_date' => $batch->doc_date ? \Carbon\Carbon::parse($batch->doc_date)->format('d/m/Y') : '—',
                    'category' => $batch->category ?? '—',
                ],
                'total_lots' => count($lots),
                'total_qty' => $totalQty,
                'weighted_acid' => $totalQty > 0 ? round($weightedAcidNum / $totalQty, 2) : 0.0,
                'lots' => $lots,
            ],
        ]);
    }

}