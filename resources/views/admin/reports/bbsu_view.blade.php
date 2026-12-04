@extends('admin.layouts.app')

@section('title', 'BBSU Batch Report')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" style="color:var(--text-muted);text-decoration:none;">Dashboard</a>
    <span style="margin:0 8px;color:var(--border);">/</span>
    <a href="{{ route('admin.reports.bbsu') }}" style="color:var(--text-muted);text-decoration:none;">BBSU Dashboard &amp;
        Report</a>
    <span style="margin:0 8px;color:var(--border);">/</span>
    <strong id="breadcrumbTitle">Batch Report</strong>
@endsection

@push('styles')
    <style>
        .view-page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 22px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .view-page-header h2 {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0 0 4px 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .view-page-header p {
            margin: 0;
            font-size: 13px;
            color: var(--text-muted);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 18px;
            border-radius: 9px;
            font-family: 'Outfit', sans-serif;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: none;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .btn svg {
            width: 15px;
            height: 15px;
            stroke: currentColor;
            flex-shrink: 0;
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .btn-primary {
            background: var(--green);
            color: #fff;
        }

        .btn-primary:hover {
            background: var(--green-dark);
            box-shadow: 0 4px 14px rgba(26, 122, 58, 0.28);
            transform: translateY(-1px);
        }

        .btn-outline {
            background: var(--white);
            color: var(--text-mid);
            border: 1.5px solid var(--border);
        }

        .btn-outline:hover {
            border-color: var(--green);
            color: var(--green);
            background: #f0fdf4;
        }

        .btn-sm {
            padding: 7px 14px;
            font-size: 12.5px;
        }

        /* ── Status pill ── */
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.3px;
        }

        .pill-submitted {
            background: #d1fae5;
            color: #065f46;
        }

        .pill-completed {
            background: #d1fae5;
            color: #065f46;
        }

        .pill-draft {
            background: #e2e8f0;
            color: #475569;
        }

        .pill-cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        /* ── Cards ── */
        .view-card {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 12px;
            margin-bottom: 20px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }

        .view-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 20px;
            background: #f9fafb;
            border-bottom: 1px solid var(--border);
            font-size: 13.5px;
            font-weight: 700;
            color: var(--text-dark);
        }

        .view-card-head-left {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .view-card-head svg {
            width: 17px;
            height: 17px;
            stroke: var(--green);
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .view-card-body {
            padding: 20px;
        }

        /* ── Info Grid (Key-Value) ── */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 16px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .info-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
        }

        .info-value {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--text-dark);
            word-break: break-word;
        }

        .info-value.num {
            font-variant-numeric: tabular-nums;
            font-family: 'Outfit', sans-serif;
        }

        /* ── Two column area ── */
        .cols-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        @media (max-width: 992px) {
            .cols-2 {
                grid-template-columns: 1fr;
            }
        }

        /* ── Tables ── */
        .view-table {
            width: 100%;
            border-collapse: collapse;
        }

        .view-table th {
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: var(--green);
            background: #f0fdf4;
            padding: 9px 12px;
            border-bottom: 2px solid var(--border);
            text-align: left;
            white-space: nowrap;
        }

        .view-table td {
            padding: 9px 12px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 12.5px;
            color: var(--text-dark);
            vertical-align: middle;
        }

        .view-table tfoot td {
            background: #f9fafb;
            font-weight: 700;
            font-size: 12.5px;
            color: var(--green);
            padding: 10px 12px;
            border-top: 2px solid var(--border);
        }

        .view-table .num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        .view-btn {
            width: 26px;
            height: 26px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: #fff;
            color: var(--text-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.15s;
        }

        .view-btn:hover {
            border-color: var(--green);
            color: var(--green);
            background: #f0fdf4;
        }

        .view-btn svg {
            width: 13px;
            height: 13px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2;
        }

        /* ── Recovery Metric Box ── */
        .recovery-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 16px;
        }

        .rec-box {
            background: #f8fafc;
            border: 1px solid var(--border);
            border-radius: 9px;
            padding: 12px 14px;
        }

        .rec-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 4px;
        }

        .rec-val {
            font-size: 16px;
            font-weight: 700;
            color: var(--green);
            font-variant-numeric: tabular-nums;
        }

        .rec-val.actual {
            color: var(--text-dark);
        }

        .rec-val.danger {
            color: #dc2626 !important;
        }

        /* ── Modal for Lot Details ── */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            backdrop-filter: blur(2px);
            z-index: 1050;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.open {
            display: flex;
        }

        .modal-box {
            background: #fff;
            border-radius: 12px;
            width: 100%;
            max-width: 580px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            overflow: hidden;
            animation: modalPop 0.2s ease-out;
        }

        @keyframes modalPop {
            from {
                opacity: 0;
                transform: scale(0.96);
            }

            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        .modal-head {
            padding: 14px 18px;
            background: #f8fafc;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-head h3 {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--text-dark);
        }

        .modal-close {
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 4px;
            display: flex;
        }

        .modal-close:hover {
            color: var(--text-dark);
        }

        .modal-close svg {
            width: 16px;
            height: 16px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2;
        }

        .modal-body {
            padding: 18px;
            max-height: 65vh;
            overflow-y: auto;
        }

        .state-banner {
            padding: 40px 20px;
            text-align: center;
            color: var(--text-muted);
        }

        .state-banner .spinner {
            display: inline-block;
            width: 24px;
            height: 24px;
            border: 3px solid #e5e7eb;
            border-top-color: var(--green);
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
            margin-bottom: 10px;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>
@endpush

@section('content')

    <!-- Loading State -->
    <div id="loadingState" class="state-banner">
        <div class="spinner"></div>
        <p style="font-size:14px;font-weight:600;margin:0;">Loading BBSU Batch Report…</p>
    </div>

    <!-- Error State -->
    <div id="errorState" class="state-banner" style="display:none;">
        <svg viewBox="0 0 24 24" width="42" height="42" stroke="#dc2626" fill="none" stroke-width="2"
            style="margin-bottom:12px;">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
        </svg>
        <h3 id="errorTitle" style="font-size:17px;font-weight:700;color:#dc2626;margin:0 0 6px 0;">Batch Not Available</h3>
        <p id="errorMessage"
            style="font-size:13.5px;color:var(--text-muted);max-width:480px;margin:0 auto 18px auto;line-height:1.5;"></p>
        <a href="{{ route('admin.reports.bbsu') }}" class="btn btn-outline btn-sm">← Back to BBSU Report</a>
    </div>

    <!-- Main View Content -->
    <div id="viewContent" style="display:none;">

        <!-- Header with Back & Print buttons -->
        <div class="view-page-header">
            <div>
                <h2>
                    <span id="headerBatchNo">BBSU Batch Report</span>
                    <span class="status-pill" id="headerStatusPill">Submitted</span>
                </h2>
                <p id="headerSubtext">Read-only production report and material breakdown</p>
            </div>
            <div style="display:flex;gap:10px;align-items:center;">
                <a href="{{ route('admin.reports.bbsu') }}" class="btn btn-outline btn-sm">
                    <svg viewBox="0 0 24 24">
                        <polyline points="15 18 9 12 15 6" />
                    </svg>
                    Back to Report
                </a>
                <a href="{{ url('/admin/reports/bbsu/' . $item_id . '/print') }}" target="_blank"
                    class="btn btn-primary btn-sm">
                    <svg viewBox="0 0 24 24">
                        <polyline points="6 9 6 2 18 2 18 9" />
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                        <rect x="6" y="14" width="12" height="8" />
                    </svg>
                    Print / Save PDF
                </a>
            </div>
        </div>

        <!-- 1. Primary Details -->
        <div class="view-card">
            <div class="view-card-head">
                <div class="view-card-head-left">
                    <svg viewBox="0 0 24 24">
                        <rect x="3" y="4" width="18" height="18" rx="2" />
                        <line x1="16" y1="2" x2="16" y2="6" />
                        <line x1="8" y1="2" x2="8" y2="6" />
                        <line x1="3" y1="10" x2="21" y2="10" />
                    </svg>
                    <span>Primary Details</span>
                </div>
            </div>
            <div class="view-card-body">
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Doc No</span>
                        <span class="info-value" id="f_doc_no">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Date</span>
                        <span class="info-value" id="f_date">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Start Time</span>
                        <span class="info-value" id="f_start_time">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">End Time</span>
                        <span class="info-value" id="f_end_time">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Category</span>
                        <span class="info-value" id="f_category">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Status</span>
                        <span class="info-value" id="f_status_label">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Created By</span>
                        <span class="info-value" id="f_created_by">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Created At</span>
                        <span class="info-value" id="f_created_at">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Updated By</span>
                        <span class="info-value" id="f_updated_by">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Updated At</span>
                        <span class="info-value" id="f_updated_at">—</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Two-Column Layout: Inputs and Outputs -->
        <div class="cols-2">

            <!-- LEFT: Input Lots -->
            <div class="view-card" style="margin-bottom:0;">
                <div class="view-card-head">
                    <div class="view-card-head-left">
                        <svg viewBox="0 0 24 24">
                            <polygon points="12 2 2 7 12 12 22 7 12 2" />
                            <polyline points="2 17 12 22 22 17" />
                            <polyline points="2 12 12 17 22 12" />
                        </svg>
                        <span>Input Lots</span>
                    </div>
                </div>
                <div class="view-card-body" style="padding:0;overflow-x:auto;">
                    <table class="view-table">
                        <thead>
                            <tr>
                                <th style="width:36px;text-align:center;">SR</th>
                                <th>Lot No</th>
                                <th class="num">Qty (KG)</th>
                                <th class="num">Acid %</th>
                                <th style="text-align:center;width:40px;">View</th>
                            </tr>
                        </thead>
                        <tbody id="inputsBody"></tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2" style="text-align:right;">TOTAL</td>
                                <td class="num" id="totalInputQty">—</td>
                                <td class="num" id="totalInputAcid">—</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- RIGHT: Output Materials -->
            <div class="view-card" style="margin-bottom:0;">
                <div class="view-card-head">
                    <div class="view-card-head-left">
                        <svg viewBox="0 0 24 24">
                            <path
                                d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                        </svg>
                        <span>Output Materials</span>
                    </div>
                </div>
                <div class="view-card-body" style="padding:0;overflow-x:auto;">
                    <table class="view-table">
                        <thead>
                            <tr>
                                <th>Output Material</th>
                                <th class="num">Qty (KG)</th>
                                <th class="num">Yield %</th>
                            </tr>
                        </thead>
                        <tbody id="outputsBody"></tbody>
                        <tfoot>
                            <tr>
                                <td style="text-align:right;">TOTAL</td>
                                <td class="num" id="totalOutputQty">—</td>
                                <td class="num" id="totalOutputYield">—</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

        </div>

        <!-- 3. BBSU Recovery -->
        <div class="view-card" id="bbsuRecoveryCard">
            <div class="view-card-head">
                <div class="view-card-head-left">
                    <svg viewBox="0 0 24 24">
                        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
                        <polyline points="3 3 3 8 8 8" />
                    </svg>
                    <span>BBSU Recovery</span>
                </div>
            </div>
            <div class="view-card-body">
                <div class="recovery-grid">
                    <div class="rec-box">
                        <div class="rec-title">Expected Output Qty (KG)</div>
                        <div class="rec-val" id="rec_expected_output">—</div>
                    </div>
                    <div class="rec-box">
                        <div class="rec-title">Lead Paste &amp; Fines (59%)</div>
                        <div class="rec-val" id="rec_expected_paste_fines">—</div>
                    </div>
                    <div class="rec-box">
                        <div class="rec-title">Lead Grids (41%)</div>
                        <div class="rec-val" id="rec_expected_grids">—</div>
                    </div>
                </div>

                <div class="recovery-grid">
                    <div class="rec-box">
                        <div class="rec-title">Actual Output (KG)</div>
                        <div class="rec-val actual" id="rec_actual_output">—</div>
                    </div>
                    <div class="rec-box">
                        <div class="rec-title">Actual Paste &amp; Fines (KG)</div>
                        <div class="rec-val actual" id="rec_actual_paste_fines">—</div>
                    </div>
                    <div class="rec-box">
                        <div class="rec-title">Actual Lead Grids (KG)</div>
                        <div class="rec-val actual" id="rec_actual_grids">—</div>
                    </div>
                </div>

                <div class="recovery-grid" style="margin-bottom:0;">
                    <div class="rec-box">
                        <div class="rec-title">Variance (Output)</div>
                        <div class="rec-val actual" id="rec_variance_output">—</div>
                    </div>
                    <div class="rec-box">
                        <div class="rec-title">Variance (Paste &amp; Fines)</div>
                        <div class="rec-val actual" id="rec_variance_paste_fines">—</div>
                    </div>
                    <div class="rec-box">
                        <div class="rec-title">Variance (Grids)</div>
                        <div class="rec-val actual" id="rec_variance_grids">—</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Power & Time Consumption -->
        <div class="view-card">
            <div class="view-card-head">
                <div class="view-card-head-left">
                    <svg viewBox="0 0 24 24">
                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" />
                    </svg>
                    <span>BBSU Power Consumption</span>
                </div>
            </div>
            <div class="view-card-body">
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Initial Reading</span>
                        <span class="info-value num" id="f_power_initial">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Final Reading</span>
                        <span class="info-value num" id="f_power_final">—</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Total Power Consumption</span>
                        <span class="info-value num" id="f_power_consumption"
                            style="color:var(--green);font-size:16px;">—</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Remarks & Attachments (if any) -->
        <div class="view-card" id="remarksCard" style="display:none;">
            <div class="view-card-head">
                <div class="view-card-head-left">
                    <svg viewBox="0 0 24 24">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                    </svg>
                    <span>Remarks &amp; Attachments</span>
                </div>
            </div>
            <div class="view-card-body">
                <div id="remarksContent" style="font-size:13.5px;color:var(--text-dark);line-height:1.6;">—</div>
                <div id="attachmentsContent" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;"></div>
            </div>
        </div>

        <!-- 6. Document Timeline -->
        <div class="view-card">
            <div class="view-card-head">
                <div class="view-card-head-left">
                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10" />
                        <polyline points="12 6 12 12 16 14" />
                    </svg>
                    <span>Document Timeline</span>
                </div>
            </div>
            <div class="view-card-body">
                <div id="timelineContainer" style="padding-left:10px;">
                    <p style="color:var(--text-muted);font-size:13px;">No history recorded.</p>
                </div>
            </div>
        </div>

    </div>

    <!-- Lot Details Modal -->
    <div class="modal-overlay" id="lotDetailModal">
        <div class="modal-box">
            <div class="modal-head">
                <h3>
                    <svg viewBox="0 0 24 24" width="16" height="16" stroke="var(--green)" fill="none" stroke-width="2">
                        <circle cx="11" cy="11" r="8" />
                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                    </svg>
                    <span id="lotModalTitle">Lot Assignment Details</span>
                </h3>
                <button class="modal-close" onclick="closeLotModal()">
                    <svg viewBox="0 0 24 24">
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>
            </div>
            <div class="modal-body" id="lotModalContent"></div>
        </div>
    </div>

@endsection

@push('scripts')
    <script>
        const BATCH_ID = {!! json_encode((int) $item_id) !!};
        let batchData = null;

        document.addEventListener('DOMContentLoaded', async () => {
            await loadReportView();
        });

        async function loadReportView() {
            try {
                const res = await apiFetch(`/bbsu-batches/${BATCH_ID}/report-view`);
                const json = await res.json();

                if (!res.ok || json.status === 'error') {
                    showError(json.message || 'Failed to load BBSU batch report.');
                    return;
                }

                batchData = json.data;
                renderPage(batchData);
            } catch (err) {
                console.error(err);
                showError('Network error or server error while loading report.');
            }
        }

        function showError(msg) {
            document.getElementById('loadingState').style.display = 'none';
            document.getElementById('errorState').style.display = 'block';
            document.getElementById('errorMessage').textContent = msg;
        }

        function fmtNum(n, d = 2) {
            if (n === null || n === undefined || n === '') return '—';
            const num = parseFloat(n);
            if (isNaN(num)) return '—';
            return num.toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d });
        }

        function fmtDate(str) {
            if (!str) return '—';
            const dt = new Date(str);
            if (isNaN(dt.getTime())) return str;
            return dt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        }

        function fmtTime(str) {
            if (!str) return '—';
            const dt = new Date(str);
            if (isNaN(dt.getTime())) return str;
            return dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true });
        }

        function fmtDateTime(str) {
            if (!str) return '—';
            const dt = new Date(str);
            if (isNaN(dt.getTime())) return str;
            return dt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + ' ' +
                dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true });
        }

        function escHtml(str) {
            if (str === null || str === undefined) return '—';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function renderPage(data) {
            const b = data.batch;

            // Page Header
            document.getElementById('headerBatchNo').textContent = b.batch_no || 'BBSU Batch Report';
            document.getElementById('breadcrumbTitle').textContent = b.batch_no || 'Batch Report';

            const pill = document.getElementById('headerStatusPill');
            const sNum = Number(b.status);
            pill.textContent = b.status_label;
            pill.className = 'status-pill ' + (sNum === 1 || sNum === 2 ? 'pill-submitted' : (sNum === 3 ? 'pill-completed' : (sNum === 4 ? 'pill-cancelled' : 'pill-draft')));

            // Primary Details
            document.getElementById('f_doc_no').textContent = b.batch_no || '—';
            document.getElementById('f_date').textContent = fmtDate(b.doc_date);
            document.getElementById('f_start_time').textContent = fmtDateTime(b.start_time);
            document.getElementById('f_end_time').textContent = fmtDateTime(b.end_time);
            document.getElementById('f_category').textContent = b.category || '—';
            document.getElementById('f_status_label').textContent = b.status_label || '—';

            document.getElementById('f_created_by').textContent = b.created_by?.name || b.created_by?.username || '—';
            document.getElementById('f_created_at').textContent = fmtDateTime(b.created_at);
            document.getElementById('f_updated_by').textContent = b.updated_by?.name || b.updated_by?.username || '—';
            document.getElementById('f_updated_at').textContent = fmtDateTime(b.updated_at);

            // Inputs Table
            const inputsBody = document.getElementById('inputsBody');
            const inputs = data.inputs || [];
            if (!inputs.length) {
                inputsBody.innerHTML = `<tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:18px;">No input lots found.</td></tr>`;
            } else {
                inputsBody.innerHTML = inputs.map((d, idx) => `
                        <tr>
                            <td style="text-align:center;color:var(--text-muted);">${d.sr}</td>
                            <td style="font-weight:700;">${escHtml(d.lot_no)}</td>
                            <td class="num" style="font-weight:600;color:var(--green);">${fmtNum(d.quantity, 3)} KG</td>
                            <td class="num">${fmtNum(d.acid_percentage, 4)}%</td>
                            <td style="text-align:center;">
                                <button type="button" class="view-btn" onclick="openLotModal(${idx})" title="View Lot Material Details">
                                    <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </td>
                        </tr>
                    `).join('');
            }
            document.getElementById('totalInputQty').textContent = fmtNum(data.input_totals?.total_qty, 3) + ' KG';
            document.getElementById('totalInputAcid').textContent = fmtNum(data.input_totals?.weighted_avg_acid_pct, 3) + '%';

            // Outputs Table
            const outputsBody = document.getElementById('outputsBody');
            const outputs = data.outputs || [];
            if (!outputs.length) {
                outputsBody.innerHTML = `<tr><td colspan="3" style="text-align:center;color:var(--text-muted);padding:18px;">No output materials found.</td></tr>`;
            } else {
                outputsBody.innerHTML = outputs.map(m => `
                        <tr>
                            <td style="font-weight:600;">${escHtml(m.material_name)}</td>
                            <td class="num" style="font-weight:600;">${fmtNum(m.qty, 2)}</td>
                            <td class="num" style="color:var(--text-muted);">${fmtNum(m.yield_pct, 2)}%</td>
                        </tr>
                    `).join('');
            }
            document.getElementById('totalOutputQty').textContent = fmtNum(data.output_totals?.total_qty, 2) + ' KG';
            document.getElementById('totalOutputYield').textContent = fmtNum(data.output_totals?.total_yield_pct, 2) + '%';

            // Recovery Box
            const recCard = document.getElementById('bbsuRecoveryCard');
            const catNorm = (b.category || '').trim().toUpperCase();
            if (catNorm === 'MANUAL CUTTING' || catNorm === 'MANUAL_CUTTING') {
                recCard.style.display = 'none';
            } else {
                recCard.style.display = '';
            }
            const rec = data.recovery || {};
            document.getElementById('rec_expected_output').textContent = fmtNum(rec.expected_output_qty, 2);
            document.getElementById('rec_expected_paste_fines').textContent = fmtNum(rec.expected_paste_fines, 2);
            document.getElementById('rec_expected_grids').textContent = fmtNum(rec.expected_grids, 2);

            const elActOut = document.getElementById('rec_actual_output');
            elActOut.textContent = fmtNum(rec.actual_output_qty, 2);
            if (rec.actual_output_qty < rec.expected_output_qty) elActOut.classList.add('danger');

            const elActPaste = document.getElementById('rec_actual_paste_fines');
            elActPaste.textContent = fmtNum(rec.actual_paste_fines, 2);
            if (rec.actual_paste_fines < rec.expected_paste_fines) elActPaste.classList.add('danger');

            const elActGrids = document.getElementById('rec_actual_grids');
            elActGrids.textContent = fmtNum(rec.actual_grids, 2);
            if (rec.actual_grids < rec.expected_grids) elActGrids.classList.add('danger');

            const setVar = (id, val) => {
                const el = document.getElementById(id);
                el.textContent = (val > 0 ? '+' : '') + fmtNum(val, 2);
                if (val < 0) el.classList.add('danger');
            };
            setVar('rec_variance_output', rec.variance_output || 0);
            setVar('rec_variance_paste_fines', rec.variance_paste_fines || 0);
            setVar('rec_variance_grids', rec.variance_grids || 0);

            // Power
            const p = data.power;
            document.getElementById('f_power_initial').textContent = p ? fmtNum(p.initial_power, 2) : '—';
            document.getElementById('f_power_final').textContent = p ? fmtNum(p.final_power, 2) : '—';
            document.getElementById('f_power_consumption').textContent = p ? fmtNum(p.total_power_consumption, 2) + ' kWh' : '—';

            // Remarks / Attachments
            if (b.remarks || (b.attachments && b.attachments.length)) {
                document.getElementById('remarksCard').style.display = 'block';
                document.getElementById('remarksContent').textContent = b.remarks || '—';
            }

            // Timeline
            renderTimeline(data.timeline || []);

            // Reveal Content
            document.getElementById('loadingState').style.display = 'none';
            document.getElementById('viewContent').style.display = 'block';
        }

        function renderTimeline(timeline) {
            const container = document.getElementById('timelineContainer');
            if (!timeline.length) {
                container.innerHTML = `<p style="color:var(--text-muted);font-size:13px;">No workflow history recorded for this batch.</p>`;
                return;
            }

            container.innerHTML = `
                    <div style="position:relative;padding-left:26px;border-left:2px solid #e5e7eb;margin-left:10px;">
                        ${timeline.map(item => `
                            <div style="position:relative;margin-bottom:18px;">
                                <div style="position:absolute;left:-33px;top:2px;width:12px;height:12px;border-radius:50%;background:var(--green);border:2px solid #fff;"></div>
                                <div style="font-size:13px;font-weight:700;color:var(--text-dark);">${escHtml(item.action || item.event)}</div>
                                <div style="font-size:12px;color:var(--text-muted);margin:2px 0;">${fmtDateTime(item.created_at)} by <strong>${escHtml(item.user?.name || item.user_name || 'System')}</strong></div>
                                ${item.remarks ? `<div style="font-size:12.5px;color:var(--text-dark);background:#f9fafb;padding:6px 10px;border-radius:6px;border:1px solid #e5e7eb;margin-top:4px;">${escHtml(item.remarks)}</div>` : ''}
                            </div>
                        `).join('')}
                    </div>
                `;
        }

        function openLotModal(index) {
            if (!batchData || !batchData.inputs || !batchData.inputs[index]) return;
            const input = batchData.inputs[index];
            document.getElementById('lotModalTitle').textContent = `Lot Assignment Details — Lot ${input.lot_no}`;

            const details = input.lot_details || [];
            const container = document.getElementById('lotModalContent');

            if (!details.length) {
                container.innerHTML = `
                        <table class="view-table">
                            <thead>
                                <tr><th>Lot No</th><th>Material Description</th><th class="num">Acid %</th><th class="num">Assigned Qty</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>${escHtml(input.lot_no)}</strong></td>
                                    <td>ULAB scrap battery</td>
                                    <td class="num">${fmtNum(input.acid_percentage, 3)}%</td>
                                    <td class="num" style="font-weight:700;color:var(--green);">${fmtNum(input.quantity, 3)} KG</td>
                                </tr>
                            </tbody>
                        </table>
                    `;
            } else {
                container.innerHTML = `
                        <table class="view-table">
                            <thead>
                                <tr><th>Lot No</th><th>Material Name</th><th class="num">Acid %</th><th class="num">Assigned Qty</th></tr>
                            </thead>
                            <tbody>
                                ${details.map(d => `
                                    <tr>
                                        <td><strong>${escHtml(d.lot_no)}</strong></td>
                                        <td>${escHtml(d.material_name)}</td>
                                        <td class="num">${d.acid_pct > 0 ? fmtNum(d.acid_pct, 2) + '%' : '—'}</td>
                                        <td class="num" style="font-weight:700;color:var(--green);">${fmtNum(d.assigned_qty, 3)} KG</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    `;
            }

            document.getElementById('lotDetailModal').classList.add('open');
        }

        function closeLotModal() {
            document.getElementById('lotDetailModal').classList.remove('open');
        }
    </script>
@endpush