@extends('admin.layouts.app')

@section('title', 'Lot Flow Report')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" style="color:var(--text-muted);text-decoration:none;">Dashboard</a>
    <span style="margin:0 8px;color:var(--border);">/</span>
    <span>Reports</span>
    <span style="margin:0 8px;color:var(--border);">/</span>
    <strong>Lot Flow Report</strong>
@endsection

@push('styles')
    <style>
        .lf-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; flex-wrap:wrap; gap:12px; }
        .lf-header h2 { font-size:20px; font-weight:800; color:var(--text); margin:0 0 3px 0; }
        .lf-header p { font-size:13px; color:var(--text-muted); margin:0; }
        .lf-card { background:var(--white); border:1px solid var(--border); border-radius:12px; margin-bottom:18px; overflow:visible; box-shadow:0 1px 3px rgba(0,0,0,0.04); }
        .lf-card-head { padding:12px 18px; background:var(--green-light,#f0fdf4); border-bottom:1px solid var(--border); font-size:12px; font-weight:700; letter-spacing:0.8px; text-transform:uppercase; color:var(--green); display:flex; align-items:center; justify-content:space-between; }
        .lf-card-body { padding:16px 18px; }
        .lf-filters { display:grid; grid-template-columns:repeat(auto-fill,minmax(165px,1fr)); gap:12px 14px; align-items:end; }
        .lf-field label { display:block; font-size:10.5px; font-weight:700; letter-spacing:0.6px; text-transform:uppercase; color:var(--text-muted); margin-bottom:5px; }
        .lf-field input, .lf-field select { width:100%; padding:7px 10px; border:1.5px solid var(--border); border-radius:8px; background:var(--green-xlight,#f8faf9); font-family:'Outfit',sans-serif; font-size:12.5px; color:var(--text); outline:none; }
        .lf-field input:focus, .lf-field select:focus { border-color:var(--green); background:#fff; }
        .sdd { position:relative; }
        .sdd-trigger { display:flex; align-items:center; justify-content:space-between; gap:6px; padding:7px 10px; border:1.5px solid var(--border); border-radius:8px; background:var(--green-xlight,#f8faf9); font-size:12.5px; cursor:pointer; color:var(--text); }
        .sdd-trigger.open { border-color:var(--green); background:#fff; }
        .sdd-text { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .sdd-menu { display:none; position:absolute; top:calc(100% + 4px); left:0; right:0; background:#fff; border:1.5px solid var(--green); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,0.12); z-index:99; overflow:hidden; }
        .sdd-menu.open { display:block; }
        .sdd-search { width:100%; padding:7px 10px; border:none; border-bottom:1px solid var(--border); font-size:12.5px; outline:none; }
        .sdd-list { max-height:220px; overflow-y:auto; }
        .sdd-opt { padding:7px 10px; font-size:12.5px; cursor:pointer; }
        .sdd-opt:hover, .sdd-opt.active { background:#f0fdf4; color:var(--green); font-weight:600; }
        .lf-actions { display:flex; gap:8px; flex-wrap:wrap; margin-top:14px; }
        .btn { display:inline-flex; align-items:center; gap:6px; padding:8px 15px; border-radius:8px; font-family:'Outfit',sans-serif; font-size:12.5px; font-weight:600; cursor:pointer; border:none; transition:all 0.18s; }
        .btn-primary { background:var(--green); color:#fff; }
        .btn-primary:hover { background:var(--green-dark); }
        .btn-outline { background:#fff; color:var(--text-mid); border:1.5px solid var(--border); }
        .btn-outline:hover { border-color:var(--green); color:var(--green); }
        .lf-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(155px,1fr)); gap:12px; margin-bottom:18px; }
        .lf-kpi { background:var(--white); border:1px solid var(--border); border-radius:12px; padding:12px 14px; }
        .lf-kpi-lbl { font-size:10.5px; font-weight:700; text-transform:uppercase; color:var(--text-muted); margin-bottom:4px; }
        .lf-kpi-val { font-size:18px; font-weight:800; color:var(--green); font-variant-numeric:tabular-nums; }
        .lf-table-wrap { overflow-x:auto; }
        .lf-table { width:100%; border-collapse:collapse; }
        .lf-table th { font-size:10.5px; font-weight:700; letter-spacing:0.6px; text-transform:uppercase; color:var(--green); background:#f0fdf4; padding:9px 10px; border-bottom:2px solid var(--border); text-align:left; white-space:nowrap; }
        .lf-table th.num, .lf-table td.num { text-align:right; font-variant-numeric:tabular-nums; }
        .lf-table th.sortable { cursor:pointer; }
        .lf-table td { padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:12.5px; color:var(--text); white-space:nowrap; }
        .lf-table tfoot td { background:#f0fdf4; font-weight:700; font-size:12.5px; color:var(--green); padding:9px 10px; border-top:2px solid var(--border); }
        .badge { display:inline-block; padding:3px 9px; border-radius:20px; font-size:11px; font-weight:700; }
        .b-green { background:#d1fae5; color:#065f46; }
        .b-amber { background:#fef3c7; color:#92400e; }
        .b-grey { background:#e2e8f0; color:#475569; }
        .b-red { background:#fee2e2; color:#991b1b; }
        .b-blue { background:#dbeafe; color:#1e40af; }
        .prog-wrap { width:72px; height:7px; background:#e2e8f0; border-radius:4px; overflow:hidden; display:inline-block; vertical-align:middle; margin-right:6px; }
        .prog-bar { height:100%; background:var(--green); }
        .btn-view { padding:4px 10px; border-radius:6px; border:1px solid var(--border); background:#fff; color:var(--green); font-size:11.5px; font-weight:600; cursor:pointer; }
        .btn-view:hover { background:var(--green); color:#fff; border-color:var(--green); }
        .pag-bar { display:flex; align-items:center; justify-content:space-between; padding:12px 18px; border-top:1px solid var(--border); font-size:12.5px; }
        .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.45); z-index:1050; display:none; align-items:center; justify-content:center; padding:20px; }
        .modal-overlay.open { display:flex; }
        .modal-box { background:#fff; border-radius:12px; width:100%; max-width:900px; max-height:88vh; display:flex; flex-direction:column; overflow:hidden; }
        .modal-head { padding:14px 18px; background:#f0fdf4; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; }
        .modal-body { padding:18px; overflow-y:auto; }
        .kv-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:12px; margin-bottom:16px; }
        .kv-item .k { font-size:10px; font-weight:700; text-transform:uppercase; color:var(--text-muted); }
        .kv-item .v { font-size:13px; font-weight:600; color:var(--text); }
    </style>
@endpush

@section('content')
    <div class="lf-header">
        <div>
            <h2>Lot Flow Report</h2>
            <p>End-to-end lot traceability: Receiving &rarr; Acid Test &rarr; BBSU</p>
        </div>
    </div>

    <div class="lf-card">
        <div class="lf-card-head"><span>Filters</span></div>
        <div class="lf-card-body">
            <div class="lf-filters">
                <div class="lf-field"><label>Lot No</label><input type="text" id="f_lot_no" placeholder="Search lot…"></div>
                <div class="lf-field"><label>Supplier</label>
                    <div class="sdd" id="sdd_supplier">
                        <div class="sdd-trigger" onclick="toggleSdd('supplier')"><span class="sdd-text" id="sdd_supplier_lbl">All Suppliers</span><span>&#9662;</span></div>
                        <div class="sdd-menu" id="sdd_supplier_menu">
                            <input type="text" class="sdd-search" placeholder="Search…" oninput="filterSdd('supplier', this.value)">
                            <div class="sdd-list" id="sdd_supplier_list"></div>
                        </div>
                        <input type="hidden" id="f_supplier_id" value="">
                    </div>
                </div>
                <div class="lf-field"><label>Material</label>
                    <div class="sdd" id="sdd_material">
                        <div class="sdd-trigger" onclick="toggleSdd('material')"><span class="sdd-text" id="sdd_material_lbl">All Materials</span><span>&#9662;</span></div>
                        <div class="sdd-menu" id="sdd_material_menu">
                            <input type="text" class="sdd-search" placeholder="Search…" oninput="filterSdd('material', this.value)">
                            <div class="sdd-list" id="sdd_material_list"></div>
                        </div>
                        <input type="hidden" id="f_material_id" value="">
                    </div>
                </div>
                <div class="lf-field"><label>Stage</label><select id="f_stage"><option value="">All Stages</option></select></div>
                <div class="lf-field">
                    <label>Receiving Status</label>
                    <select id="f_receiving_status">
                        <option value="">All</option>
                        <option value="0">Draft</option>
                        <option value="1">Submitted</option>
                        <option value="3">Completed</option>
                        <option value="4">Cancelled</option>
                        <option value="none">Not in Receiving</option>
                    </select>
                </div>
                <div class="lf-field">
                    <label>Test Status</label>
                    <select id="f_test_status">
                        <option value="">All</option>
                        <option value="none">Not Started</option>
                        <option value="0">Draft</option>
                        <option value="1">Submitted</option>
                    </select>
                </div>
                <div class="lf-field">
                    <label>Balance</label>
                    <select id="f_balance">
                        <option value="all">All</option>
                        <option value="has">Has Balance (&gt;0)</option>
                        <option value="zero">Zero Balance</option>
                    </select>
                </div>
                <div class="lf-field"><label>Date From</label><input type="date" id="f_date_from"></div>
                <div class="lf-field"><label>Date To</label><input type="date" id="f_date_to"></div>
                <div class="lf-field"><label>BBSU Batch No</label><input type="text" id="f_bbsu_batch_no" placeholder="BBSU-…"></div>
                <div class="lf-field"><label>Acid % Min</label><input type="number" step="0.01" id="f_acid_min" placeholder="0"></div>
                <div class="lf-field"><label>Acid % Max</label><input type="number" step="0.01" id="f_acid_max" placeholder="100"></div>
                <div class="lf-field">
                    <label>Group By</label>
                    <select id="f_group_by">
                        <option value="lot">Lot</option>
                        <option value="bbsu_batch">BBSU Batch</option>
                    </select>
                </div>
            </div>
            <div class="lf-actions">
                <button type="button" class="btn btn-primary" onclick="loadData(1)">Apply</button>
                <button type="button" class="btn btn-outline" onclick="resetFilters()">Reset</button>
                <button type="button" class="btn btn-outline" onclick="exportExcel()">Export Excel</button>
            </div>
        </div>
    </div>

    <div class="lf-kpis">
        <div class="lf-kpi"><div class="lf-kpi-lbl">Total Lots</div><div class="lf-kpi-val" id="cTotal">—</div></div>
        <div class="lf-kpi"><div class="lf-kpi-lbl">Received (KG)</div><div class="lf-kpi-val" id="cRec">—</div></div>
        <div class="lf-kpi"><div class="lf-kpi-lbl">Net Usable (KG)</div><div class="lf-kpi-val" id="cNet">—</div></div>
        <div class="lf-kpi"><div class="lf-kpi-lbl">Used in BBSU (KG)</div><div class="lf-kpi-val" id="cUsed">—</div></div>
        <div class="lf-kpi"><div class="lf-kpi-lbl">Balance (KG)</div><div class="lf-kpi-val" id="cBal">—</div></div>
        <div class="lf-kpi"><div class="lf-kpi-lbl">Fully Consumed</div><div class="lf-kpi-val" id="cFull">—</div></div>
        <div class="lf-kpi"><div class="lf-kpi-lbl">Over-Used Lots</div><div class="lf-kpi-val" id="cOver" style="color:#dc2626">—</div></div>
    </div>

    <div class="lf-card">
        <div class="lf-card-head">
            <span id="tblTitle">Lot Flow</span>
            <span id="tblCaption" style="font-weight:500;text-transform:none;color:var(--text-muted);"></span>
        </div>
        <div class="lf-table-wrap">
            <table class="lf-table">
                <thead id="lfHead"></thead>
                <tbody id="lfBody"><tr><td style="text-align:center;padding:24px;">Loading…</td></tr></tbody>
                <tfoot id="lfFoot"></tfoot>
            </table>
        </div>
        <div class="pag-bar" id="pagBar" style="display:none;">
            <span id="pagInfo"></span>
            <div style="display:flex;gap:8px;">
                <button type="button" class="btn btn-outline" id="btnPrev" onclick="loadData(currentPage - 1)">Prev</button>
                <button type="button" class="btn btn-outline" id="btnNext" onclick="loadData(currentPage + 1)">Next</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="detailModal">
        <div class="modal-box">
            <div class="modal-head">
                <strong id="detailTitle">Lot Flow Detail</strong>
                <div style="display:flex;gap:8px;align-items:center;">
                    <button type="button" class="btn btn-primary" onclick="exportDetailExcel()">Export Excel</button>
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('detailModal').classList.remove('open')">Close</button>
                </div>
            </div>
            <div class="modal-body" id="detailBody"></div>
        </div>
    </div>

    <div class="modal-overlay" id="batchFullModal">
        <div class="modal-box" style="max-width:1100px;">
            <div class="modal-head">
                <strong id="batchFullTitle">Batch Lots</strong>
                <div style="display:flex;gap:8px;align-items:center;">
                    <button type="button" class="btn btn-primary" onclick="exportBatchLotsExcel()">Export Excel</button>
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('batchFullModal').classList.remove('open')">Close</button>
                </div>
            </div>
            <div class="modal-body" id="batchFullBody"></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script>
        let currentPage = 1;
        let sortBy = 'arrival_date';
        let sortDir = 'desc';
        let currentDetailData = null;
        let expandedBatchId = null;
        const batchLotsCache = {};
        const batchUiState = {};
        let fullModalBatchId = null;

        document.addEventListener('DOMContentLoaded', async () => {
            await loadFilters();
            await loadData(1);
        });

        function esc(v) {
            return String(v ?? '—').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
        function fmt(n, d = 2) {
            const num = parseFloat(n);
            if (isNaN(num)) return '0.00';
            return num.toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d });
        }

        const sddData = { supplier: [], material: [] };

        function toggleSdd(key) {
            ['supplier', 'material'].forEach(k => {
                if (k !== key) document.getElementById(`sdd_${k}_menu`)?.classList.remove('open');
            });
            const menu = document.getElementById(`sdd_${key}_menu`);
            const isOpen = menu.classList.toggle('open');
            if (isOpen) {
                const inp = menu.querySelector('.sdd-search');
                inp.value = '';
                filterSdd(key, '');
                setTimeout(() => inp.focus(), 10);
            }
        }

        function filterSdd(key, q) {
            const list = document.getElementById(`sdd_${key}_list`);
            const allLbl = key === 'supplier' ? 'All Suppliers' : 'All Materials';
            const curVal = document.getElementById(key === 'supplier' ? 'f_supplier_id' : 'f_material_id').value;
            const term = (q || '').trim().toLowerCase();
            const items = (sddData[key] || []).filter(i => !term || i.name.toLowerCase().includes(term));
            list.innerHTML = `<div class="sdd-opt ${curVal === '' ? 'active' : ''}" onclick="selectSdd('${key}', '', '${allLbl}')">${allLbl}</div>` +
                items.map(i => `<div class="sdd-opt ${String(curVal) === String(i.id) ? 'active' : ''}" onclick="selectSdd('${key}', '${i.id}', '${esc(i.name).replace(/'/g, "\\'")}')">${esc(i.name)}</div>`).join('');
        }

        function selectSdd(key, val, lbl) {
            document.getElementById(key === 'supplier' ? 'f_supplier_id' : 'f_material_id').value = val;
            document.getElementById(`sdd_${key}_lbl`).textContent = lbl;
            document.getElementById(`sdd_${key}_menu`).classList.remove('open');
        }

        document.addEventListener('click', (e) => {
            if (!e.target.closest('.sdd')) {
                document.querySelectorAll('.sdd-menu.open').forEach(m => m.classList.remove('open'));
            }
        });

        async function loadFilters() {
            const res = await apiFetch('/reports/lot-flow/filters');
            if (!res?.ok) return;
            const d = (await res.json()).data || {};
            sddData.supplier = d.suppliers || [];
            sddData.material = d.materials || [];
            filterSdd('supplier', '');
            filterSdd('material', '');
            document.getElementById('f_stage').innerHTML = '<option value="">All Stages</option>' +
                (d.stages || []).map(st => `<option value="${esc(st)}">${esc(st)}</option>`).join('');
        }

        function buildParams(page = 1, all = false) {
            const p = new URLSearchParams();
            ['lot_no', 'supplier_id', 'material_id', 'stage', 'receiving_status', 'test_status', 'balance', 'date_from', 'date_to', 'bbsu_batch_no', 'acid_min', 'acid_max', 'group_by'].forEach(k => {
                const v = document.getElementById('f_' + k)?.value;
                if (v !== '' && v !== null && v !== undefined) p.set(k, v);
            });
            p.set('sort_by', sortBy);
            p.set('sort_dir', sortDir);
            p.set('page', page);
            p.set('per_page', 50);
            if (all) p.set('all', '1');
            return p.toString();
        }

        async function loadData(page = 1) {
            currentPage = page;
            document.getElementById('lfBody').innerHTML = '<tr><td colspan="15" style="text-align:center;padding:24px;color:var(--text-muted);">Loading…</td></tr>';
            const res = await apiFetch(`/reports/lot-flow?${buildParams(page)}`);
            if (!res?.ok) {
                document.getElementById('lfBody').innerHTML = '<tr><td colspan="15" style="text-align:center;padding:24px;color:#dc2626;">Failed to load data.</td></tr>';
                return;
            }
            const json = await res.json();
            renderCards(json.cards || {});
            renderTable(json);
            renderPagination(json.meta || {});
        }

        function renderCards(c) {
            document.getElementById('cTotal').textContent = (c.total_lots ?? 0).toLocaleString();
            document.getElementById('cRec').textContent = fmt(c.received_qty || 0, 2);
            document.getElementById('cNet').textContent = fmt(c.net_usable || 0, 2);
            document.getElementById('cUsed').textContent = fmt(c.used_qty || 0, 2);
            document.getElementById('cBal').textContent = fmt(c.balance_qty || 0, 2);
            document.getElementById('cFull').textContent = (c.fully_consumed_lots ?? 0).toLocaleString();
            document.getElementById('cOver').textContent = (c.over_used_lots ?? 0).toLocaleString();
        }

        function sortCol(col) {
            if (document.getElementById('f_group_by').value !== 'lot') return;
            if (sortBy === col) sortDir = sortDir === 'asc' ? 'desc' : 'asc';
            else { sortBy = col; sortDir = 'desc'; }
            loadData(1);
        }

        function recBadge(lbl) {
            if (lbl === 'Submitted' || lbl === 'Completed') return `<span class="badge b-green">${esc(lbl)}</span>`;
            if (lbl === 'Cancelled') return `<span class="badge b-red">${esc(lbl)}</span>`;
            if (lbl === 'Not in Receiving') return `<span class="badge b-blue">${esc(lbl)}</span>`;
            return `<span class="badge b-grey">${esc(lbl)}</span>`;
        }

        function stageBadge(st) {
            if (st === 'Ready (Unused)') return `<span class="badge b-green">${esc(st)}</span>`;
            if (st === 'Partially Used in BBSU') return `<span class="badge b-amber">${esc(st)}</span>`;
            if (st === 'Fully Consumed') return `<span class="badge b-grey">${esc(st)}</span>`;
            return `<span class="badge b-blue">${esc(st)}</span>`;
        }

        function renderTable(json) {
            const rows = json.rows || [];
            const totals = json.totals || {};
            const g = json.group_by || 'lot';
            document.getElementById('tblCaption').textContent = `${(json.meta?.total ?? rows.length).toLocaleString()} records`;

            if (g === 'bbsu_batch') {
                document.getElementById('tblTitle').textContent = 'BBSU Batches';
                document.getElementById('lfHead').innerHTML = `<tr><th>Batch No</th><th>Doc Date</th><th>Category</th><th>Status</th><th class="num">Lots</th><th class="num">Total Input (KG)</th><th>Action</th></tr>`;
                if (!rows.length) {
                    document.getElementById('lfBody').innerHTML = '<tr><td colspan="7" style="text-align:center;padding:24px;">No records found.</td></tr>';
                    document.getElementById('lfFoot').innerHTML = '';
                    return;
                }
                document.getElementById('lfBody').innerHTML = rows.map(r => `
                    <tr>
                        <td><strong>${esc(r.batch_no)}</strong></td>
                        <td>${esc(r.doc_date)}</td>
                        <td>${esc(r.category)}</td>
                        <td>${recBadge(r.status_label)}</td>
                        <td class="num">${r.lots_count}</td>
                        <td class="num">${fmt(r.total_input, 3)}</td>
                        <td>${r.lots_count > 0
                            ? `<button type="button" class="btn-view" onclick="toggleBatchLots(${r.id})">Lots (${r.lots_count})</button>`
                            : `<button type="button" class="btn-view" disabled style="opacity:0.5;cursor:not-allowed;">No lots</button>`}</td>
                    </tr>
                    <tr id="blots-${r.id}" style="display:none;background:#f8fafc;">
                        <td colspan="7" id="blots-cell-${r.id}" style="padding:12px 16px;"></td>
                    </tr>
                `).join('');
                document.getElementById('lfFoot').innerHTML = `<tr><td colspan="5">TOTAL</td><td class="num">${fmt(totals.total_input || 0, 3)}</td><td></td></tr>`;
                return;
            }

            document.getElementById('tblTitle').textContent = 'Lot Traceability';
            document.getElementById('lfHead').innerHTML = `<tr>
                <th class="sortable" onclick="sortCol('lot_no')">Lot No</th>
                <th>Supplier</th>
                <th class="sortable" onclick="sortCol('arrival_date')">Arrival Date</th>
                <th class="num">Received (KG)</th>
                <th>Receiving Status</th>
                <th>Test Status</th>
                <th class="num">Net Tested (KG)</th>
                <th class="num">Acid %</th>
                <th class="num sortable" onclick="sortCol('used_qty')">Used in BBSU (KG)</th>
                <th class="num sortable" onclick="sortCol('balance_qty')">Balance (KG)</th>
                <th>Used %</th>
                <th>Stage</th>
                <th class="num">BBSU Batches</th>
                <th style="text-align:center;">View</th>
            </tr>`;

            if (!rows.length) {
                document.getElementById('lfBody').innerHTML = '<tr><td colspan="14" style="text-align:center;padding:24px;">No records found.</td></tr>';
                document.getElementById('lfFoot').innerHTML = '';
                return;
            }

            document.getElementById('lfBody').innerHTML = rows.map(r => `
                <tr>
                    <td><strong>${esc(r.lot_no)}</strong> ${r.over_used ? '<span title="Over-used!" style="color:#dc2626;font-weight:900;">&#9888;</span>' : ''}</td>
                    <td>${esc(r.supplier_name)}</td>
                    <td>${esc(r.arrival_date)}</td>
                    <td class="num">${fmt(r.received_qty, 3)}</td>
                    <td>${recBadge(r.receiving_status_label)}</td>
                    <td>${recBadge(r.test_status_label)}</td>
                    <td class="num">${fmt(r.net_usable, 3)}</td>
                    <td class="num">${fmt(r.acid_pct, 2)}%</td>
                    <td class="num">${fmt(r.used_qty, 3)}</td>
                    <td class="num" style="font-weight:700;color:${r.balance_qty > 0 ? 'var(--green)' : 'var(--text-muted)'}">${fmt(r.balance_qty, 3)}</td>
                    <td><div class="prog-wrap"><div class="prog-bar" style="width:${Math.min(100, r.used_pct)}%"></div></div>${fmt(r.used_pct, 1)}%</td>
                    <td>${stageBadge(r.stage)}</td>
                    <td class="num">${r.batches_count}</td>
                    <td style="text-align:center;"><button type="button" class="btn-view" onclick="openDetail('${esc(r.lot_no)}')">View</button></td>
                </tr>
            `).join('');

            document.getElementById('lfFoot').innerHTML = `<tr>
                <td colspan="3">TOTAL</td>
                <td class="num">${fmt(totals.received_qty || 0, 3)}</td>
                <td colspan="2"></td>
                <td class="num">${fmt(totals.net_usable || 0, 3)}</td>
                <td></td>
                <td class="num">${fmt(totals.used_qty || 0, 3)}</td>
                <td class="num">${fmt(totals.balance_qty || 0, 3)}</td>
                <td colspan="4"></td>
            </tr>`;
        }

        async function toggleBatchLots(batchId) {
            const tr = document.getElementById('blots-' + batchId);
            if (!tr) return;

            if (expandedBatchId && expandedBatchId !== batchId) {
                const prev = document.getElementById('blots-' + expandedBatchId);
                if (prev) prev.style.display = 'none';
            }

            if (tr.style.display !== 'none') {
                tr.style.display = 'none';
                expandedBatchId = null;
                return;
            }

            expandedBatchId = batchId;
            tr.style.display = '';

            if (!batchLotsCache[batchId]) {
                document.getElementById('blots-cell-' + batchId).innerHTML = '<div style="padding:14px;text-align:center;color:var(--text-muted);">Loading lots…</div>';
                const res = await apiFetch(`/reports/lot-flow/batch/${batchId}/lots`);
                if (!res?.ok) {
                    document.getElementById('blots-cell-' + batchId).innerHTML = '<div style="padding:14px;text-align:center;color:#dc2626;">Failed to load lots.</div>';
                    return;
                }
                batchLotsCache[batchId] = (await res.json()).data;
                batchUiState[batchId] = { search: '', sortBy: 'qty', sortDir: 'desc' };
            }

            renderNestedBatchLots(batchId, 'blots-cell-' + batchId, false);
        }

        function sortNestedLots(batchId, col, isModal) {
            const st = batchUiState[batchId] || { search: '', sortBy: 'qty', sortDir: 'desc' };
            if (st.sortBy === col) st.sortDir = st.sortDir === 'asc' ? 'desc' : 'asc';
            else { st.sortBy = col; st.sortDir = col === 'lot_no' ? 'asc' : 'desc'; }
            batchUiState[batchId] = st;
            renderNestedBatchLots(batchId, isModal ? 'batchFullBody' : 'blots-cell-' + batchId, isModal);
        }

        function filterNestedLots(batchId, val, isModal) {
            const st = batchUiState[batchId] || { search: '', sortBy: 'qty', sortDir: 'desc' };
            st.search = val;
            batchUiState[batchId] = st;
            renderNestedBatchLots(batchId, isModal ? 'batchFullBody' : 'blots-cell-' + batchId, isModal);
        }

        function renderNestedBatchLots(batchId, targetId, isModal) {
            const data = batchLotsCache[batchId];
            if (!data) return;
            const st = batchUiState[batchId] || { search: '', sortBy: 'qty', sortDir: 'desc' };
            const q = (st.search || '').trim().toLowerCase();

            let lots = (data.lots || []).filter(l => !q || String(l.lot_no).toLowerCase().includes(q));
            lots = [...lots].sort((a, b) => {
                const va = a[st.sortBy] ?? '';
                const vb = b[st.sortBy] ?? '';
                const cmp = typeof va === 'number' && typeof vb === 'number' ? (va - vb) : String(va).localeCompare(String(vb));
                return st.sortDir === 'asc' ? cmp : -cmp;
            });

            const arrow = (col) => st.sortBy === col ? (st.sortDir === 'asc' ? ' ▲' : ' ▼') : '';
            const scrollStyle = !isModal && (data.lots || []).length > 10 ? 'max-height:320px;overflow-y:auto;' : '';

            const sumQty = lots.reduce((s, l) => s + (parseFloat(l.qty) || 0), 0);
            const wAcid = sumQty > 0 ? lots.reduce((s, l) => s + (parseFloat(l.qty) || 0) * (parseFloat(l.acid_pct) || 0), 0) / sumQty : 0;

            document.getElementById(targetId).innerHTML = `
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
                    <div style="display:flex;gap:16px;font-size:12px;">
                        <span>Total Lots: <strong>${data.total_lots}</strong></span>
                        <span>Total Qty: <strong>${fmt(data.total_qty, 3)} KG</strong></span>
                        <span>Weighted Acid %: <strong>${fmt(data.weighted_acid, 2)}%</strong></span>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" value="${esc(st.search)}" placeholder="Search lot no…"
                            oninput="filterNestedLots(${batchId}, this.value, ${isModal})"
                            style="padding:5px 9px;border:1px solid var(--border);border-radius:6px;font-size:12px;width:160px;">
                        ${!isModal ? `<button type="button" class="btn-view" onclick="openBatchFullModal(${batchId})">Full view</button>` : ''}
                    </div>
                </div>
                <div style="${scrollStyle}border:1px solid var(--border);border-radius:8px;background:#fff;">
                    <table class="lf-table" style="font-size:12px;">
                        <thead style="position:sticky;top:0;z-index:2;">
                            <tr>
                                <th>Sr</th>
                                <th class="sortable" onclick="sortNestedLots(${batchId}, 'lot_no', ${isModal})">Lot No${arrow('lot_no')}</th>
                                <th>Supplier</th>
                                <th class="num sortable" onclick="sortNestedLots(${batchId}, 'qty', ${isModal})">Qty Used (KG)${arrow('qty')}</th>
                                <th>% of Batch</th>
                                <th class="num sortable" onclick="sortNestedLots(${batchId}, 'acid_pct', ${isModal})">Lot Acid %${arrow('acid_pct')}</th>
                                <th>Material Category</th>
                                <th>Lot Stage</th>
                                <th class="num">Lot Balance (KG)</th>
                                <th style="text-align:center;">View</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${lots.map((l, idx) => `
                                <tr>
                                    <td>${idx + 1}</td>
                                    <td><strong>${esc(l.lot_no)}</strong></td>
                                    <td>${esc(l.supplier_name)}</td>
                                    <td class="num">${fmt(l.qty, 3)}</td>
                                    <td><div class="prog-wrap" style="width:55px;"><div class="prog-bar" style="width:${Math.min(100, l.pct_of_batch)}%"></div></div>${fmt(l.pct_of_batch, 1)}%</td>
                                    <td class="num">${fmt(l.acid_pct, 2)}%</td>
                                    <td style="white-space:normal;max-width:220px;">${(l.material_breakdown || []).map(m => `<span class="badge b-grey" style="margin:1px 3px 1px 0;font-size:10px;">${esc(m.description || m.stock_code)}</span>`).join('') || '—'}</td>
                                    <td>${stageBadge(l.stage)}</td>
                                    <td class="num">${fmt(l.balance_after, 3)}</td>
                                    <td style="text-align:center;"><button type="button" class="btn-view" onclick="openDetail('${esc(l.lot_no)}')">View</button></td>
                                </tr>
                            `).join('') || '<tr><td colspan="10" style="text-align:center;padding:16px;">No matching lots.</td></tr>'}
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">TOTAL (${lots.length})</td>
                                <td class="num">${fmt(sumQty, 3)}</td>
                                <td></td>
                                <td class="num">${fmt(wAcid, 2)}%</td>
                                <td colspan="4"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            `;
        }

        function openBatchFullModal(batchId) {
            fullModalBatchId = batchId;
            const data = batchLotsCache[batchId];
            document.getElementById('batchFullTitle').textContent = `Batch Lots — ${data?.batch?.batch_no || ''}`;
            document.getElementById('batchFullModal').classList.add('open');
            renderNestedBatchLots(batchId, 'batchFullBody', true);
        }

        function exportBatchLotsExcel() {
            const data = batchLotsCache[fullModalBatchId];
            if (!data) return;
            const b = data.batch || {};
            const lots = data.lots || [];
            const wb = XLSX.utils.book_new();
            const aoa = [
                ['BBSU Batch Lots Report'],
                ['Batch No:', b.batch_no, 'Doc Date:', b.doc_date, 'Category:', b.category],
                ['Generated On:', new Date().toLocaleString()],
                [],
                ['Batch No', 'Lot No', 'Supplier', 'Qty Used (KG)', '% of Batch', 'Acid %', 'Category', 'Stage', 'Balance (KG)'],
                ...lots.map(l => [
                    b.batch_no,
                    l.lot_no,
                    l.supplier_name,
                    l.qty,
                    l.pct_of_batch,
                    l.acid_pct,
                    (l.material_breakdown || []).map(m => m.description || m.stock_code).join(', ') || '—',
                    l.stage,
                    l.balance_after
                ]),
                ['TOTAL', `${data.total_lots} lots`, '', data.total_qty, 100, data.weighted_acid, '', '', '']
            ];
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(aoa), 'Batch Lots');
            const ymd = new Date().toISOString().slice(0, 10).replace(/-/g, '');
            XLSX.writeFile(wb, `BBSU_${b.batch_no}_Lots_${ymd}.xlsx`);
        }

        function renderPagination(meta) {
            const bar = document.getElementById('pagBar');
            if (!meta || meta.last_page <= 1) { bar.style.display = 'none'; return; }
            bar.style.display = 'flex';
            document.getElementById('pagInfo').textContent = `Page ${meta.page} of ${meta.last_page} (${meta.total.toLocaleString()} total)`;
            document.getElementById('btnPrev').disabled = meta.page <= 1;
            document.getElementById('btnNext').disabled = meta.page >= meta.last_page;
        }

        function resetFilters() {
            ['f_lot_no', 'f_supplier_id', 'f_material_id', 'f_stage', 'f_receiving_status', 'f_test_status', 'f_date_from', 'f_date_to', 'f_bbsu_batch_no', 'f_acid_min', 'f_acid_max'].forEach(id => {
                document.getElementById(id).value = '';
            });
            document.getElementById('f_balance').value = 'all';
            document.getElementById('f_group_by').value = 'lot';
            document.getElementById('sdd_supplier_lbl').textContent = 'All Suppliers';
            document.getElementById('sdd_material_lbl').textContent = 'All Materials';
            loadData(1);
        }

        async function openDetail(lotNo) {
            document.getElementById('detailTitle').textContent = `Lot Flow — ${lotNo}`;
            document.getElementById('detailBody').innerHTML = '<p style="color:var(--text-muted);">Loading…</p>';
            document.getElementById('detailModal').classList.add('open');
            const res = await apiFetch(`/reports/lot-flow/${encodeURIComponent(lotNo)}/detail`);
            if (!res?.ok) { document.getElementById('detailBody').innerHTML = '<p style="color:#dc2626;">Failed to load detail.</p>'; return; }
            const d = (await res.json()).data || {};
            currentDetailData = d;
            const rec = d.receiving;
            const at = d.acid_test;

            document.getElementById('detailBody').innerHTML = `
                <div class="kv-grid">
                    <div class="kv-item"><div class="k">Receiving Date</div><div class="v">${esc(rec?.date || '—')}</div></div>
                    <div class="kv-item"><div class="k">Received Qty</div><div class="v">${rec ? fmt(rec.qty, 3) + ' KG' : '—'}</div></div>
                    <div class="kv-item"><div class="k">Receiving Status</div><div class="v">${esc(rec?.status_label || 'Not in Receiving')}</div></div>
                    <div class="kv-item"><div class="k">Acid Test Date</div><div class="v">${esc(at?.date || '—')}</div></div>
                    <div class="kv-item"><div class="k">Test Status</div><div class="v">${esc(at?.status_label || 'Not Started')}</div></div>
                    <div class="kv-item"><div class="k">Net Usable</div><div class="v">${fmt(d.totals?.net_usable || 0, 3)} KG</div></div>
                    <div class="kv-item"><div class="k">Total Used</div><div class="v">${fmt(d.totals?.used_qty || 0, 3)} KG</div></div>
                    <div class="kv-item"><div class="k">Balance</div><div class="v" style="color:var(--green)">${fmt(d.totals?.balance_qty || 0, 3)} KG</div></div>
                </div>
                <h4 style="margin:12px 0 6px;font-size:12px;text-transform:uppercase;color:var(--green);">BBSU Usage</h4>
                <table class="lf-table">
                    <thead><tr><th>Batch No</th><th>Date</th><th>Category</th><th>Status</th><th class="num">Qty Used (KG)</th><th class="num">Running Balance (KG)</th></tr></thead>
                    <tbody>
                        ${(d.bbsu_usage || []).map(u => `
                            <tr>
                                <td>${[1,2,3].includes(u.status) ? `<a href="/admin/reports/bbsu/${u.batch_id}" target="_blank" style="color:var(--green);font-weight:700;">${esc(u.batch_no)}</a>` : esc(u.batch_no)}</td>
                                <td>${esc(u.doc_date)}</td>
                                <td>${esc(u.category)}</td>
                                <td>${recBadge(u.status_label)}</td>
                                <td class="num">${fmt(u.qty_used, 3)}</td>
                                <td class="num">${fmt(u.running_balance, 3)}</td>
                            </tr>
                        `).join('') || '<tr><td colspan="6" style="text-align:center;">No BBSU usage recorded.</td></tr>'}
                    </tbody>
                </table>
                <h4 style="margin:14px 0 6px;font-size:12px;text-transform:uppercase;color:var(--green);">Category Balance</h4>
                <table class="lf-table">
                    <thead><tr><th>Code</th><th>Description</th><th class="num">Net Tested (KG)</th><th class="num">Used (KG)</th><th class="num">Balance (KG)</th></tr></thead>
                    <tbody>
                        ${(d.category_balance || []).map(cb => `
                            <tr>
                                <td>${esc(cb.stock_code)}</td>
                                <td>${esc(cb.description)}</td>
                                <td class="num">${fmt(cb.net_weight, 3)}</td>
                                <td class="num">${fmt(cb.used, 3)}</td>
                                <td class="num">${fmt(cb.balance, 3)}</td>
                            </tr>
                        `).join('') || '<tr><td colspan="5" style="text-align:center;">No category breakdown.</td></tr>'}
                    </tbody>
                </table>
            `;
        }

        async function exportExcel() {
            const res = await apiFetch(`/reports/lot-flow?${buildParams(1, true)}`);
            if (!res?.ok) return;
            const json = await res.json();
            const rows = json.rows || [];
            const wb = XLSX.utils.book_new();
            const headers = ['Lot No', 'Supplier', 'Arrival Date', 'Received (KG)', 'Receiving Status', 'Test Status', 'Net Tested (KG)', 'Acid %', 'Used in BBSU (KG)', 'Balance (KG)', 'Used %', 'Stage', 'BBSU Batches'];
            const aoa = [
                ['Lot Flow Report'],
                ['Generated On:', new Date().toLocaleString()],
                [],
                headers,
                ...rows.map(r => [r.lot_no, r.supplier_name, r.arrival_date, r.received_qty, r.receiving_status_label, r.test_status_label, r.net_usable, r.acid_pct, r.used_qty, r.balance_qty, r.used_pct, r.stage, r.batches_count])
            ];
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(aoa), 'Lot Summary');

            const usageAoa = [['Lot No', 'BBSU Batch No'], ...rows.flatMap(r => (r.batch_nos || []).map(b => [r.lot_no, b]))];
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(usageAoa), 'Lot-Batch Usage');

            const ymd = new Date().toISOString().slice(0, 10).replace(/-/g, '');
            XLSX.writeFile(wb, `Lot_Flow_Report_${ymd}.xlsx`);
        }

        function exportDetailExcel() {
            const d = currentDetailData;
            if (!d) return;
            const wb = XLSX.utils.book_new();
            const rec = d.receiving;
            const at = d.acid_test;

            const sumAoa = [
                ['Lot Flow Detail', d.lot_no],
                ['Generated On', new Date().toLocaleString()],
                [],
                ['Receiving Date', rec?.date || '—'],
                ['Received Qty (KG)', rec ? rec.qty : 0],
                ['Receiving Status', rec?.status_label || 'Not in Receiving'],
                ['Acid Test Date', at?.date || '—'],
                ['Test Status', at?.status_label || 'Not Started'],
                ['Net Usable (KG)', d.totals?.net_usable || 0],
                ['Total Used (KG)', d.totals?.used_qty || 0],
                ['Balance (KG)', d.totals?.balance_qty || 0],
            ];
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(sumAoa), 'Summary');

            const usageAoa = [
                ['Batch No', 'Date', 'Category', 'Status', 'Qty Used (KG)', 'Running Balance (KG)'],
                ...(d.bbsu_usage || []).map(u => [u.batch_no, u.doc_date, u.category, u.status_label, u.qty_used, u.running_balance])
            ];
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(usageAoa), 'BBSU Usage');

            const catAoa = [
                ['Code', 'Description', 'Net Tested (KG)', 'Used (KG)', 'Balance (KG)'],
                ...(d.category_balance || []).map(cb => [cb.stock_code, cb.description, cb.net_weight, cb.used, cb.balance])
            ];
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(catAoa), 'Category Balance');

            const ymd = new Date().toISOString().slice(0, 10).replace(/-/g, '');
            XLSX.writeFile(wb, `Lot_Flow_${d.lot_no}_${ymd}.xlsx`);
        }
    </script>
@endpush

