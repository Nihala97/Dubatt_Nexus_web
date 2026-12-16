@extends('admin.layouts.app')

@section('title', 'Smelting Analysis Report')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" style="color:var(--text-muted);text-decoration:none;">Dashboard</a>
    <span style="margin:0 8px;color:var(--border);">/</span>
    <span>Reports</span>
    <span style="margin:0 8px;color:var(--border);">/</span>
    <strong>Smelting Analysis Report</strong>
@endsection

@push('styles')
    <style>
        .sa-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .sa-header h2 {
            font-size: 20px;
            font-weight: 800;
            color: var(--text);
            margin: 0 0 3px 0;
        }
        .sa-header p {
            font-size: 13px;
            color: var(--text-muted);
            margin: 0;
        }
        .sa-card {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 12px;
            margin-bottom: 18px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }
        .sa-card-head {
            padding: 12px 18px;
            background: var(--green-light, #f0fdf4);
            border-bottom: 1px solid var(--border);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: var(--green);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .sa-card-body {
            padding: 16px 18px;
        }
        .sa-filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
            gap: 12px 14px;
            align-items: end;
        }
        .sa-field label {
            display: block;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 5px;
        }
        .sa-field input,
        .sa-field select {
            width: 100%;
            padding: 7px 10px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            background: var(--green-xlight, #f8faf9);
            font-family: 'Outfit', sans-serif;
            font-size: 12.5px;
            color: var(--text);
            outline: none;
        }
        .sa-field select[multiple] {
            min-height: 76px;
            padding: 4px 6px;
        }
        .sa-field input:focus,
        .sa-field select:focus {
            border-color: var(--green);
            background: #fff;
        }
        .sa-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 14px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 15px;
            border-radius: 8px;
            font-family: 'Outfit', sans-serif;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.18s;
        }
        .btn-primary {
            background: var(--green);
            color: #fff;
        }
        .btn-primary:hover {
            background: var(--green-dark);
        }
        .btn-outline {
            background: #fff;
            color: var(--text-mid);
            border: 1.5px solid var(--border);
        }
        .btn-outline:hover {
            border-color: var(--green);
            color: var(--green);
        }
        .sa-kpis {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        .sa-kpi {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 14px 16px;
        }
        .sa-kpi-lbl {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 4px;
        }
        .sa-kpi-val {
            font-size: 20px;
            font-weight: 800;
            color: var(--green);
            font-variant-numeric: tabular-nums;
        }
        .sa-table-wrap {
            overflow-x: auto;
        }
        .sa-table {
            width: 100%;
            border-collapse: collapse;
        }
        .sa-table th {
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: var(--green);
            background: #f0fdf4;
            padding: 9px 11px;
            border-bottom: 2px solid var(--border);
            text-align: left;
            white-space: nowrap;
        }
        .sa-table th.num,
        .sa-table td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        .sa-table th.sortable {
            cursor: pointer;
        }
        .sa-table td {
            padding: 8px 11px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 12.5px;
            color: var(--text);
            white-space: nowrap;
        }
        .sa-table tbody tr.clickable:hover {
            background: #f0fdf4;
            cursor: pointer;
        }
        .sa-table tfoot td {
            background: #f0fdf4;
            font-weight: 700;
            font-size: 12.5px;
            color: var(--green);
            padding: 9px 11px;
            border-top: 2px solid var(--border);
        }
        .badge-st {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }
        .st-1 { background: #d1fae5; color: #065f46; }
        .st-0 { background: #fef3c7; color: #92400e; }
        .btn-view {
            padding: 4px 10px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: #fff;
            color: var(--green);
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-view:hover {
            background: var(--green);
            color: #fff;
            border-color: var(--green);
        }
        .pag-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 18px;
            border-top: 1px solid var(--border);
            font-size: 12.5px;
        }
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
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
            max-width: 820px;
            max-height: 88vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .modal-head {
            padding: 14px 18px;
            background: #f0fdf4;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .modal-body {
            padding: 18px;
            overflow-y: auto;
        }
        .kv-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .kv-item .k {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--text-muted);
        }
        .kv-item .v {
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
        }
    </style>
@endpush

@section('content')
    <div class="sa-header">
        <div>
            <h2>Smelting Analysis Report</h2>
            <p>Multi-dimensional smelting production, yield &amp; flux consumption analysis</p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="sa-card">
        <div class="sa-card-head">
            <span>Filters &amp; Grouping</span>
        </div>
        <div class="sa-card-body">
            <div class="sa-filters-grid">
                <div class="sa-field">
                    <label>Date From</label>
                    <input type="date" id="f_date_from">
                </div>
                <div class="sa-field">
                    <label>Date To</label>
                    <input type="date" id="f_date_to">
                </div>
                <div class="sa-field">
                    <label>Raw Material</label>
                    <select id="f_material_ids">
                        <option value="">All Raw Materials</option>
                    </select>
                </div>
                <div class="sa-field">
                    <label>Flux</label>
                    <select id="f_flux_ids">
                        <option value="">All Fluxes</option>
                    </select>
                </div>
                <div class="sa-field">
                    <label>Rotary</label>
                    <select id="f_rotary_no">
                        <option value="">All Rotaries</option>
                    </select>
                </div>
                <div class="sa-field">
                    <label>Batch No</label>
                    <input type="text" id="f_batch_no" placeholder="Search batch no…">
                </div>
                <div class="sa-field">
                    <label>Charge No</label>
                    <input type="text" id="f_charge_no" placeholder="Search charge no…">
                </div>
                <div class="sa-field">
                    <label>Lot No</label>
                    <input type="text" id="f_lot_no" placeholder="Search lot no…">
                </div>
                <div class="sa-field">
                    <label>Status</label>
                    <select id="f_status">
                        <option value="">All</option>
                        <option value="0">Draft</option>
                        <option value="1">Submitted</option>
                    </select>
                </div>
                <div class="sa-field">
                    <label>Group By</label>
                    <select id="f_group_by">
                        <option value="batch">Batch</option>
                        <option value="date">Date</option>
                        <option value="month">Month</option>
                        <option value="rotary">Rotary</option>
                        <option value="material">Raw Material</option>
                        <option value="flux">Flux</option>
                        <option value="material_date">Material + Date</option>
                        <option value="flux_date">Flux + Date</option>
                    </select>
                </div>
            </div>

            <div class="sa-actions">
                <button type="button" class="btn btn-primary" onclick="loadAnalysis(1)">Apply</button>
                <button type="button" class="btn btn-outline" onclick="resetFilters()">Reset</button>
                <button type="button" class="btn btn-outline" id="btnExportCurrent" onclick="exportCurrentView()">Export Excel</button>
                <button type="button" class="btn btn-outline" id="btnExportAll" onclick="exportAllViews()">Export all views</button>
            </div>
        </div>
    </div>

    {{-- Summary Cards --}}
    <div class="sa-kpis">
        <div class="sa-kpi">
            <div class="sa-kpi-lbl">Total Raw Input (KG)</div>
            <div class="sa-kpi-val" id="cardRaw">—</div>
        </div>
        <div class="sa-kpi">
            <div class="sa-kpi-lbl">Total Expected (KG)</div>
            <div class="sa-kpi-val" id="cardExpected">—</div>
        </div>
        <div class="sa-kpi">
            <div class="sa-kpi-lbl">Weighted Yield %</div>
            <div class="sa-kpi-val" id="cardYield">—</div>
        </div>
        <div class="sa-kpi">
            <div class="sa-kpi-lbl">Batches</div>
            <div class="sa-kpi-val" id="cardBatches">—</div>
        </div>
    </div>

    {{-- Table --}}
    <div class="sa-card">
        <div class="sa-card-head">
            <span id="tableTitle">Analysis Results</span>
            <span id="tableCaption" style="font-weight:500;text-transform:none;color:var(--text-muted);"></span>
        </div>
        <div class="sa-table-wrap">
            <table class="sa-table">
                <thead id="analysisHead"></thead>
                <tbody id="analysisBody">
                    <tr><td style="text-align:center;padding:24px;color:var(--text-muted);">Loading…</td></tr>
                </tbody>
                <tfoot id="analysisFoot"></tfoot>
            </table>
        </div>
        <div class="pag-bar" id="pagBar" style="display:none;">
            <span id="pagInfo"></span>
            <div style="display:flex;gap:8px;">
                <button type="button" class="btn btn-outline" id="btnPrev" onclick="loadAnalysis(currentPage - 1)">Prev</button>
                <button type="button" class="btn btn-outline" id="btnNext" onclick="loadAnalysis(currentPage + 1)">Next</button>
            </div>
        </div>
    </div>

    {{-- Drill-down Modal --}}
    <div class="modal-overlay" id="drillModal">
        <div class="modal-box">
            <div class="modal-head">
                <strong id="drillTitle">Batches in Group</strong>
                <button type="button" class="btn btn-outline" onclick="closeModal('drillModal')">Close</button>
            </div>
            <div class="modal-body" id="drillBody"></div>
        </div>
    </div>

    {{-- Batch Detail Modal --}}
    <div class="modal-overlay" id="detailModal">
        <div class="modal-box">
            <div class="modal-head">
                <strong id="detailTitle">Batch Detail</strong>
                <button type="button" class="btn btn-outline" onclick="closeModal('detailModal')">Close</button>
            </div>
            <div class="modal-body" id="detailBody"></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script>
        let currentPage = 1;
        let sortBy = 'date';
        let sortDir = 'desc';
        let lastResponse = null;

        const GROUP_LABELS = {
            batch: 'Batch',
            date: 'Date',
            month: 'Month',
            rotary: 'Rotary',
            material: 'Raw Material',
            flux: 'Flux',
            material_date: 'Material+Date',
            flux_date: 'Flux+Date'
        };

        document.addEventListener('DOMContentLoaded', async () => {
            await loadFilters();
            await loadAnalysis(1);
        });

        function esc(v) {
            return String(v ?? '—').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
        function fmt(n, d = 2) {
            const num = parseFloat(n);
            if (isNaN(num)) return '0.00';
            return num.toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d });
        }

        async function loadFilters() {
            const res = await apiFetch('/reports/smelting/analysis/filters');
            if (!res?.ok) return;
            const json = await res.json();
            const d = json.data || {};
            const matSel = document.getElementById('f_material_ids');
            matSel.innerHTML = '<option value="">All Raw Materials</option>' +
                (d.materials || []).map(m => `<option value="${m.id}">${esc(m.name)}</option>`).join('');
            const fluxSel = document.getElementById('f_flux_ids');
            fluxSel.innerHTML = '<option value="">All Fluxes</option>' +
                (d.fluxes || []).map(f => `<option value="${f.id}">${esc(f.name)}</option>`).join('');
            const rotSel = document.getElementById('f_rotary_no');
            rotSel.innerHTML = '<option value="">All Rotaries</option>' +
                (d.rotaries || []).map(r => `<option value="${r}">Rotary ${r}</option>`).join('');
        }

        function getSelectedValues(id) {
            const val = document.getElementById(id)?.value;
            return val ? [val] : [];
        }

        function buildParams(page = 1, extra = {}) {
            const p = new URLSearchParams();
            const g = extra.group_by || document.getElementById('f_group_by').value;
            p.set('group_by', g);
            const df = document.getElementById('f_date_from').value;
            const dt = document.getElementById('f_date_to').value;
            const rn = document.getElementById('f_rotary_no').value;
            const bn = document.getElementById('f_batch_no').value.trim();
            const cn = document.getElementById('f_charge_no').value.trim();
            const ln = document.getElementById('f_lot_no').value.trim();
            const st = document.getElementById('f_status').value;

            if (df) p.set('date_from', df);
            if (dt) p.set('date_to', dt);
            if (rn) p.set('rotary_no', rn);
            if (bn) p.set('batch_no', bn);
            if (cn) p.set('charge_no', cn);
            if (ln) p.set('lot_no', ln);
            if (st !== '') p.set('status', st);

            getSelectedValues('f_material_ids').forEach(v => p.append('material_ids[]', v));
            getSelectedValues('f_flux_ids').forEach(v => p.append('flux_ids[]', v));

            p.set('sort_by', sortBy);
            p.set('sort_dir', sortDir);
            p.set('page', page);
            p.set('per_page', 50);
            if (extra.all) p.set('all', '1');
            return p.toString();
        }

        async function loadAnalysis(page = 1) {
            currentPage = page;
            const body = document.getElementById('analysisBody');
            body.innerHTML = `<tr><td colspan="20" style="text-align:center;padding:24px;color:var(--text-muted);">Loading…</td></tr>`;

            const res = await apiFetch(`/reports/smelting/analysis?${buildParams(page)}`);
            if (!res?.ok) {
                body.innerHTML = `<tr><td colspan="20" style="text-align:center;padding:24px;color:#dc2626;">Failed to load analysis.</td></tr>`;
                return;
            }
            const json = await res.json();
            lastResponse = json;
            renderCards(json.cards || {});
            renderTable(json);
            renderPagination(json.meta || {});
        }

        function renderCards(c) {
            document.getElementById('cardRaw').textContent = fmt(c.total_raw || 0, 2);
            document.getElementById('cardExpected').textContent = fmt(c.total_expected || 0, 2);
            document.getElementById('cardYield').textContent = fmt(c.weighted_yield || 0, 2) + '%';
            document.getElementById('cardBatches').textContent = (c.batches ?? 0).toLocaleString();
        }

        function sortByCol(key) {
            if (document.getElementById('f_group_by').value !== 'batch') return;
            if (!['date', 'batch_no'].includes(key)) return;
            if (sortBy === key) {
                sortDir = sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                sortBy = key;
                sortDir = 'desc';
            }
            loadAnalysis(1);
        }

        function renderTable(json) {
            const cols = json.columns || [];
            const rows = json.rows || [];
            const totals = json.totals || {};
            const groupBy = document.getElementById('f_group_by').value;
            const isBatch = groupBy === 'batch';
            const isGroupedDrill = ['date', 'month', 'rotary', 'material', 'flux'].includes(groupBy);

            document.getElementById('tableTitle').textContent = `Analysis Results — ${GROUP_LABELS[groupBy] || groupBy}`;
            document.getElementById('tableCaption').textContent = `${(json.meta?.total ?? rows.length).toLocaleString()} records`;

            const headHtml = '<tr>' + cols.map(c => {
                const isNum = ['num', 'pct', 'int'].includes(c.type);
                const canSort = isBatch && ['date', 'batch_no'].includes(c.key);
                const arrow = canSort && sortBy === c.key ? (sortDir === 'asc' ? ' ▲' : ' ▼') : '';
                return `<th class="${isNum ? 'num' : ''} ${canSort ? 'sortable' : ''}" ${canSort ? `onclick="sortByCol('${c.key}')"` : ''}>${esc(c.label)}${arrow}</th>`;
            }).join('') + (isBatch ? '<th style="text-align:center;">Detail</th>' : '') + '</tr>';
            document.getElementById('analysisHead').innerHTML = headHtml;

            const bodyEl = document.getElementById('analysisBody');
            if (!rows.length) {
                bodyEl.innerHTML = `<tr><td colspan="${cols.length + (isBatch ? 1 : 0)}" style="text-align:center;padding:24px;color:var(--text-muted);">No records found.</td></tr>`;
                document.getElementById('analysisFoot').innerHTML = '';
                return;
            }

            bodyEl.innerHTML = rows.map((r, idx) => {
                const tds = cols.map(c => {
                    const val = r[c.key];
                    if (c.type === 'status') {
                        return `<td>${Number(val) >= 1 ? '<span class="badge-st st-1">Submitted</span>' : '<span class="badge-st st-0">Draft</span>'}</td>`;
                    }
                    if (c.type === 'num') return `<td class="num">${fmt(val, 2)}</td>`;
                    if (c.type === 'pct') return `<td class="num">${fmt(val, 2)}%</td>`;
                    if (c.type === 'int') return `<td class="num">${Number(val || 0).toLocaleString()}</td>`;
                    return `<td>${esc(val)}</td>`;
                }).join('');
                const detailTd = isBatch ? `<td style="text-align:center;"><button type="button" class="btn-view" onclick="openBatchDetail(${r.id})">View</button></td>` : '';
                return `<tr class="${isGroupedDrill ? 'clickable' : ''}" ${isGroupedDrill ? `onclick="openDrillDown(${idx})"` : ''}>${tds}${detailTd}</tr>`;
            }).join('');

            const footTds = cols.map((c, i) => {
                const val = totals[c.key];
                if (i === 0) return `<td>${esc(val ?? 'TOTAL')}</td>`;
                if (val === undefined || val === null) return '<td></td>';
                if (c.type === 'num') return `<td class="num">${fmt(val, 2)}</td>`;
                if (c.type === 'pct') return `<td class="num">${fmt(val, 2)}%</td>`;
                if (c.type === 'int') return `<td class="num">${Number(val || 0).toLocaleString()}</td>`;
                return `<td>${esc(val)}</td>`;
            }).join('') + (isBatch ? '<td></td>' : '');
            document.getElementById('analysisFoot').innerHTML = `<tr>${footTds}</tr>`;
        }

        function renderPagination(meta) {
            const bar = document.getElementById('pagBar');
            if (!meta.paginated || meta.last_page <= 1) {
                bar.style.display = 'none';
                return;
            }
            bar.style.display = 'flex';
            document.getElementById('pagInfo').textContent = `Page ${meta.page} of ${meta.last_page} (${meta.total.toLocaleString()} total)`;
            document.getElementById('btnPrev').disabled = meta.page <= 1;
            document.getElementById('btnNext').disabled = meta.page >= meta.last_page;
        }

        function resetFilters() {
            ['f_date_from', 'f_date_to', 'f_material_ids', 'f_flux_ids', 'f_rotary_no', 'f_batch_no', 'f_charge_no', 'f_lot_no', 'f_status'].forEach(id => {
                document.getElementById(id).value = '';
            });
            document.getElementById('f_group_by').value = 'batch';
            loadAnalysis(1);
        }

        async function openDrillDown(idx) {
            const row = lastResponse?.rows?.[idx];
            if (!row || !row.batch_ids?.length) return;
            document.getElementById('drillTitle').textContent = `Batches — ${row.group_label || row.material || row.flux || ''}`;
            document.getElementById('drillBody').innerHTML = '<p style="color:var(--text-muted);">Loading batches…</p>';
            document.getElementById('drillModal').classList.add('open');

            const res = await apiFetch(`/reports/smelting/analysis?${buildParams(1, { group_by: 'batch', all: true })}`);
            if (!res?.ok) {
                document.getElementById('drillBody').innerHTML = '<p style="color:#dc2626;">Failed to load batches.</p>';
                return;
            }
            const json = await res.json();
            const idSet = new Set(row.batch_ids.map(Number));
            const matched = (json.rows || []).filter(b => idSet.has(Number(b.id)));

            document.getElementById('drillBody').innerHTML = `
                <table class="sa-table">
                    <thead><tr><th>Date</th><th>Batch No</th><th>Charge No</th><th>Rotary</th><th class="num">Output (KG)</th><th class="num">Yield %</th><th style="text-align:center;">Detail</th></tr></thead>
                    <tbody>
                        ${matched.map(b => `
                            <tr>
                                <td>${esc(b.date)}</td>
                                <td><strong>${esc(b.batch_no)}</strong></td>
                                <td>${esc(b.charge_no)}</td>
                                <td>${esc(b.rotary_no)}</td>
                                <td class="num">${fmt(b.output_qty, 2)}</td>
                                <td class="num">${fmt(b.yield_pct, 2)}%</td>
                                <td style="text-align:center;"><button type="button" class="btn-view" onclick="openBatchDetail(${b.id})">View</button></td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        }

        async function openBatchDetail(batchId) {
            document.getElementById('detailTitle').textContent = 'Batch Detail';
            document.getElementById('detailBody').innerHTML = '<p style="color:var(--text-muted);">Loading batch…</p>';
            document.getElementById('detailModal').classList.add('open');

            const res = await apiFetch(`/smelting-batches/${batchId}`);
            if (!res?.ok) {
                document.getElementById('detailBody').innerHTML = '<p style="color:#dc2626;">Failed to load batch detail.</p>';
                return;
            }
            const json = await res.json();
            const b = json.data || {};
            document.getElementById('detailTitle').textContent = `Batch Detail — ${b.batch_no || ''}`;

            const lpgLtr = (parseFloat(b.lpg_consumption) || 0) * 4.2;
            const o2Kg = (parseFloat(b.o2_consumption) || 0) * 1.429;
            const rawMats = b.raw_materials || [];
            const fluxes = b.flux_chemicals || [];

            document.getElementById('detailBody').innerHTML = `
                <div class="kv-grid">
                    <div class="kv-item"><div class="k">Batch No</div><div class="v">${esc(b.batch_no)}</div></div>
                    <div class="kv-item"><div class="k">Charge No</div><div class="v">${esc(b.charge_no)}</div></div>
                    <div class="kv-item"><div class="k">Date</div><div class="v">${esc((b.date || '').slice(0, 10))}</div></div>
                    <div class="kv-item"><div class="k">Rotary</div><div class="v">R${esc(b.rotary_no)}</div></div>
                    <div class="kv-item"><div class="k">Output Qty</div><div class="v">${fmt(b.output_qty, 2)} KG</div></div>
                    <div class="kv-item"><div class="k">LPG Consumption</div><div class="v">${fmt(lpgLtr, 2)} LTR</div></div>
                    <div class="kv-item"><div class="k">O₂ Consumption</div><div class="v">${fmt(o2Kg, 2)} KG</div></div>
                    <div class="kv-item"><div class="k">Status</div><div class="v">${Number(b.status) >= 1 ? 'Submitted' : 'Draft'}</div></div>
                </div>
                <h4 style="margin:12px 0 6px;font-size:12px;text-transform:uppercase;color:var(--green);">Raw Materials</h4>
                <table class="sa-table">
                    <thead><tr><th>Material</th><th>Lot</th><th class="num">Qty (KG)</th><th class="num">Yield %</th><th class="num">Expected (KG)</th></tr></thead>
                    <tbody>
                        ${rawMats.map(rm => `
                            <tr>
                                <td>${esc(rm.material?.material_name || rm.material?.secondary_name || '—')}</td>
                                <td>${esc(rm.lot_no || rm.bbsu_batch_no || '—')}</td>
                                <td class="num">${fmt(rm.raw_material_qty, 2)}</td>
                                <td class="num">${fmt(rm.raw_material_yield_pct, 2)}%</td>
                                <td class="num">${fmt(rm.expected_output_qty, 2)}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
                <h4 style="margin:14px 0 6px;font-size:12px;text-transform:uppercase;color:var(--green);">Flux Chemicals</h4>
                <table class="sa-table">
                    <thead><tr><th>Chemical</th><th class="num">Qty (KG)</th></tr></thead>
                    <tbody>
                        ${fluxes.map(fc => `
                            <tr>
                                <td>${esc(fc.material?.material_name || fc.material?.secondary_name || '—')}</td>
                                <td class="num">${fmt(fc.qty, 2)}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('open');
        }

        function buildSheetFromResponse(json, groupBy) {
            const cols = json.columns || [];
            const rows = json.rows || [];
            const totals = json.totals || {};
            const df = document.getElementById('f_date_from').value || 'All';
            const dt = document.getElementById('f_date_to').value || 'All';

            const aoa = [
                ['Smelting Analysis Report'],
                ['Group By:', GROUP_LABELS[groupBy] || groupBy],
                ['Date Range:', `${df} to ${dt}`],
                ['Generated On:', new Date().toLocaleString()],
                [],
                cols.map(c => c.label),
                ...rows.map(r => cols.map(c => c.type === 'status' ? (Number(r[c.key]) >= 1 ? 'Submitted' : 'Draft') : (r[c.key] ?? ''))),
                cols.map((c, i) => i === 0 ? (totals[c.key] ?? 'TOTAL') : (totals[c.key] ?? ''))
            ];
            return XLSX.utils.aoa_to_sheet(aoa);
        }

        async function exportCurrentView() {
            const groupBy = document.getElementById('f_group_by').value;
            const res = await apiFetch(`/reports/smelting/analysis?${buildParams(1, { group_by: groupBy, all: true })}`);
            if (!res?.ok) return;
            const json = await res.json();
            const wb = XLSX.utils.book_new();
            const ws = buildSheetFromResponse(json, groupBy);
            XLSX.utils.book_append_sheet(wb, ws, (GROUP_LABELS[groupBy] || groupBy).slice(0, 31));
            const ymd = new Date().toISOString().slice(0, 10).replace(/-/g, '');
            XLSX.writeFile(wb, `Smelting_${(GROUP_LABELS[groupBy] || groupBy).replace(/[^A-Za-z0-9]/g, '')}_Report_${ymd}.xlsx`);
        }

        async function exportAllViews() {
            const btn = document.getElementById('btnExportAll');
            btn.disabled = true;
            btn.textContent = 'Exporting…';
            try {
                const wb = XLSX.utils.book_new();
                for (const [gKey, gLabel] of Object.entries(GROUP_LABELS)) {
                    const res = await apiFetch(`/reports/smelting/analysis?${buildParams(1, { group_by: gKey, all: true })}`);
                    if (!res?.ok) continue;
                    const json = await res.json();
                    const ws = buildSheetFromResponse(json, gKey);
                    XLSX.utils.book_append_sheet(wb, ws, gLabel.slice(0, 31));
                }
                const ymd = new Date().toISOString().slice(0, 10).replace(/-/g, '');
                XLSX.writeFile(wb, `Smelting_All_Views_Report_${ymd}.xlsx`);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Export all views';
            }
        }
    </script>
@endpush

