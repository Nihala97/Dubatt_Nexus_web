{{--
resources/views/admin/reports/bbsu_print.blade.php
--}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>BBSU Batch Report</title>
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 11px;
            color: #000;
            background: #fff;
            padding: 16px 22px
        }

        @media print {
            body {
                padding: 6px 10px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .no-print {
                display: none !important
            }

            @page {
                size: A4 portrait;
                margin: 8mm 10mm;
            }

            table {
                page-break-inside: avoid;
            }

            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }

            thead {
                display: table-header-group;
            }
        }

        /* ── Master Clean Layout ── */
        .wrap {
            width: 100%;
            border-collapse: collapse;
            border-top: 0.5px solid #000;
            border-left: 0.5px solid #000;
            margin-bottom: 0px;
        }

        .wrap td,
        .wrap th {
            border-bottom: 0.5px solid #000;
            border-right: 0.5px solid #000;
            padding: 5px 8px;
            vertical-align: middle;
            font-size: 10.5px;
            text-align: center;
        }

        /* ── Sub Table Cleanups ── */
        .inn {
            width: 100%;
            border-collapse: collapse;
        }

        .inn td,
        .inn th {
            border: none;
            padding: 0px;
        }

        th {
            background-color: #f0f0f0;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            line-height: 1.35;
        }

        td.lft {
            text-align: left
        }

        td.rgt {
            text-align: right
        }

        td.lbl {
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            text-align: left;
        }

        .sec-title {
            font-size: 11.5px;
            font-weight: 900;
            text-transform: uppercase;
            padding: 6px 8px;
            background: #f7f7f7;
            text-align: left;
            border-bottom: 0.5px solid #000;
            border-right: 0.5px solid #000;
        }

        /* ── Print / Back buttons ── */
        .no-print {
            position: fixed;
            top: 14px;
            right: 18px;
            display: flex;
            gap: 10px;
            z-index: 99
        }

        .btn-p {
            background: #1a7a3a;
            color: #fff;
            border: none;
            padding: 9px 20px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            font-family: Arial, sans-serif;
            display: flex;
            align-items: center;
            gap: 7px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
        }

        .btn-p:hover {
            background: #145f2d
        }

        .btn-p svg {
            width: 14px;
            height: 14px;
            stroke: #fff;
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round
        }

        .btn-b {
            background: #fff;
            color: #1a7a3a;
            border: 2px solid #1a7a3a;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            font-family: Arial, sans-serif;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
        }

        .state-banner {
            padding: 40px 20px;
            text-align: center;
            font-family: Arial, sans-serif;
            color: #666;
        }
    </style>
</head>

<body>

    {{-- Print/Back buttons --}}
    <div class="no-print">
        <a href="{{ url('/admin/reports/bbsu/' . $item_id) }}" class="btn-b">&#8592; Back to View</a>
        <button class="btn-p" onclick="window.print()">
            <svg viewBox="0 0 24 24">
                <polyline points="6 9 6 2 18 2 18 9" />
                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                <rect x="6" y="14" width="12" height="8" />
            </svg>
            Print / Save PDF
        </button>
    </div>

    <div id="loading" class="state-banner">
        Loading batch report for print…
    </div>

    <div id="error" class="state-banner" style="display:none;color:#dc2626;">
        <h3 id="errorMsg">Record cannot be printed.</h3>
        <p style="margin-top:8px;"><a href="{{ route('admin.reports.bbsu') }}" style="color:#1a7a3a;">← Back to BBSU
                Report</a></p>
    </div>

    <div id="printRoot" style="display:none;">
        <table class="wrap">

            {{-- ── ROW 1 : Company Header ── --}}
            <tr>
                <td style="width: 18%; padding: 8px;" id="c_logo_box">
                    <span
                        style="font-size:22px; font-weight:900; letter-spacing:2px; font-family:'Arial Black',sans-serif"
                        id="c_logo_text">
                        DUBATT
                    </span>
                </td>
                <td style="width: 50%; text-align: center; padding: 8px 12px;">
                    <div style="font-size: 13px; font-weight: 700; text-transform: uppercase; margin-bottom: 4px"
                        id="c_name">
                        DUBATT BATTERY RECYCLING LLC
                    </div>
                    <div style="font-size: 9.5px; line-height: 1.4" id="c_address">
                        Industrial City of Abu Dhabi (ICAD), UAE<br>
                        Phone: +971 2 550 0000 | Email: info@dubatt.com
                    </div>
                </td>
                <td style="width: 32%; padding: 4px;">
                    <div style="display: flex; flex-direction: column; width: 100%; height: 100%;">
                        <div style="display: flex; border-bottom: 0.5px solid #000; padding: 4px;">
                            <span class="lbl" style="width: 50%; font-size: 9px;">DOCUMENT NO.</span>
                            <span style="width: 50%; text-align: center; font-size: 10px;"
                                id="c_doc_prefix">DBR/BBSU-</span>
                        </div>
                        <div style="display: flex; padding: 4px; align-items: center;">
                            <span class="lbl" style="width: 40%; font-size: 9px;">BATCH NO.</span>
                            <span style="width: 60%; text-align: center; font-size: 15px; font-weight: 900;"
                                id="p_batch_no">—</span>
                        </div>
                    </div>
                </td>
            </tr>

            {{-- ── ROW 2 : Report Title ── --}}
            <tr>
                <td colspan="3"
                    style="font-size: 13px; font-weight: 900; text-transform: uppercase; padding: 8px 0; background: #fff;">
                    BBSU BATCH PRODUCTION REPORT
                </td>
            </tr>

            {{-- ── ROW 3 : Meta Info Blocks ── --}}
            <tr>
                <td colspan="3" style="padding: 0;">
                    <table class="inn" style="width: 100%;">
                        <tr>
                            <td class="lbl"
                                style="width: 15%; padding: 5px 8px; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000;">
                                DATE
                            </td>
                            <td style="width: 20%; padding: 5px 8px; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000;"
                                id="p_date">
                                —
                            </td>
                            <td class="lbl"
                                style="width: 15%; padding: 5px 8px; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000;">
                                CATEGORY
                            </td>
                            <td style="width: 20%; padding: 5px 8px; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; font-weight: 600;"
                                id="p_category">
                                —
                            </td>
                            <td class="lbl"
                                style="width: 15%; padding: 5px 8px; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000;">
                                STATUS
                            </td>
                            <td style="padding: 5px 8px; border-bottom: 0.5px solid #000; font-weight: 700;"
                                id="p_status">
                                —
                            </td>
                        </tr>
                        <tr>
                            <td class="lbl" style="padding: 5px 8px; border-right: 0.5px solid #000;">
                                START TIME
                            </td>
                            <td style="padding: 5px 8px; border-right: 0.5px solid #000;" id="p_start_time">
                                —
                            </td>
                            <td class="lbl" style="padding: 5px 8px; border-right: 0.5px solid #000;">
                                END TIME
                            </td>
                            <td style="padding: 5px 8px; border-right: 0.5px solid #000;" id="p_end_time">
                                —
                            </td>
                            <td class="lbl" style="padding: 5px 8px; border-right: 0.5px solid #000;">
                                TOTAL POWER HRS
                            </td>
                            <td style="padding: 5px 8px; font-weight: 700;" id="p_power_hrs">
                                —
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            {{-- ── SECTION: INPUT LOTS ── --}}
            <tr>
                <td colspan="3" class="sec-title">1. INPUT LOTS DETAILS</td>
            </tr>
            <tr>
                <td colspan="3" style="padding: 0;">
                    <table class="inn" style="width: 100%;">
                        <thead>
                            <tr>
                                <th
                                    style="width: 6%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 4px;">
                                    SR.</th>
                                <th
                                    style="width: 24%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 6px;">
                                    LOT NO.</th>
                                <th
                                    style="width: 40%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 6px;">
                                    BREAKDOWN / DESCRIPTION</th>
                                <th
                                    style="width: 15%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 6px;">
                                    ACID CONTENT (%)</th>
                                <th style="border-bottom: 0.5px solid #000; padding: 5px 6px;">QUANTITY (KG)</th>
                            </tr>
                        </thead>
                        <tbody id="p_inputs_body"></tbody>
                        <tfoot>
                            <tr style="background: #f0f0f0;">
                                <td colspan="3"
                                    style="font-weight: 700; text-align: right; border-right: 0.5px solid #000; padding: 5px 8px;">
                                    TOTAL INPUT</td>
                                <td style="font-weight: 700; border-right: 0.5px solid #000; padding: 5px 6px;"
                                    id="p_tot_input_acid">—</td>
                                <td style="font-weight: 700; text-align: right; padding: 5px 8px;" id="p_tot_input_qty">
                                    —</td>
                            </tr>
                        </tfoot>
                    </table>
                </td>
            </tr>

            {{-- ── SECTION: OUTPUT MATERIALS ── --}}
            <tr>
                <td colspan="3" class="sec-title">2. OUTPUT MATERIALS GENERATION</td>
            </tr>
            <tr>
                <td colspan="3" style="padding: 0;">
                    <table class="inn" style="width: 100%;">
                        <thead>
                            <tr>
                                <th
                                    style="width: 6%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 4px;">
                                    SR.</th>
                                <th
                                    style="width: 54%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:left;">
                                    OUTPUT MATERIAL</th>
                                <th
                                    style="width: 20%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:right;">
                                    QUANTITY (KG)</th>
                                <th style="border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:right;">YIELD
                                    (%)</th>
                            </tr>
                        </thead>
                        <tbody id="p_outputs_body"></tbody>
                        <tfoot>
                            <tr style="background: #f0f0f0;">
                                <td colspan="2"
                                    style="font-weight: 700; text-align: right; border-right: 0.5px solid #000; padding: 5px 8px;">
                                    TOTAL OUTPUT</td>
                                <td style="font-weight: 700; text-align: right; border-right: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_tot_out_qty">—</td>
                                <td style="font-weight: 700; text-align: right; padding: 5px 8px;" id="p_tot_out_yield">
                                    —</td>
                            </tr>
                        </tfoot>
                    </table>
                </td>
            </tr>

            {{-- ── SECTION: RECOVERY & POWER ── --}}
            <tr>
                <td colspan="3" class="sec-title" id="p_sec3_title">3. BBSU RECOVERY ANALYSIS &amp; POWER CONSUMPTION</td>
            </tr>
            <tr>
                <td colspan="3" style="padding: 0;">
                    <table class="inn" style="width: 100%;">
                        <thead>
                            <tr>
                                <th
                                    style="width: 34%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:left;">
                                    METRIC</th>
                                <th
                                    style="width: 22%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:right;">
                                    EXPECTED (KG)</th>
                                <th
                                    style="width: 22%; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:right;">
                                    ACTUAL (KG)</th>
                                <th style="border-bottom: 0.5px solid #000; padding: 5px 8px; text-align:right;">
                                    VARIANCE (KG)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="p-rec-row">
                                <td class="lft"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; font-weight:600;">
                                    Total Output Qty</td>
                                <td class="rgt"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_rec_exp_out">—</td>
                                <td class="rgt"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; font-weight:700;"
                                    id="p_rec_act_out">—</td>
                                <td class="rgt" style="border-bottom: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_rec_var_out">—</td>
                            </tr>
                            <tr class="p-rec-row">
                                <td class="lft"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; font-weight:600;">
                                    Lead Paste &amp; Fines (59%)</td>
                                <td class="rgt"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_rec_exp_paste">—</td>
                                <td class="rgt"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; font-weight:700;"
                                    id="p_rec_act_paste">—</td>
                                <td class="rgt" style="border-bottom: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_rec_var_paste">—</td>
                            </tr>
                            <tr class="p-rec-row">
                                <td class="lft"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; font-weight:600;">
                                    Lead Grids (41%)</td>
                                <td class="rgt"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_rec_exp_grids">—</td>
                                <td class="rgt"
                                    style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 5px 8px; font-weight:700;"
                                    id="p_rec_act_grids">—</td>
                                <td class="rgt" style="border-bottom: 0.5px solid #000; padding: 5px 8px;"
                                    id="p_rec_var_grids">—</td>
                            </tr>
                            <tr style="background:#fcfcfc;">
                                <td class="lft"
                                    style="border-right: 0.5px solid #000; padding: 5px 8px; font-weight:700;">Power
                                    Consumption</td>
                                <td colspan="3" class="lft" style="padding: 5px 8px;" id="p_power_summary">
                                    Initial Reading: — &nbsp;|&nbsp; Final Reading: — &nbsp;|&nbsp; Total Consumption: —
                                    kWh
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>

            {{-- ── SECTION: SIGNATURES ── --}}
            <tr>
                <td colspan="3" style="padding: 0;">
                    <table class="inn" style="width: 100%;">
                        <tr>
                            <td class="lbl"
                                style="width: 33%; height: 70px; vertical-align: top; padding: 8px; border-right: 0.5px solid #000;">
                                PREPARED BY:<br>
                                <span
                                    style="font-size: 10px; font-weight: 400; text-transform: none; margin-top: 14px; display: block;"
                                    id="p_prep_by">
                                    —
                                </span>
                            </td>
                            <td class="lbl"
                                style="width: 34%; height: 70px; vertical-align: top; padding: 8px; border-right: 0.5px solid #000;">
                                CHECKED BY:<br>
                                <span
                                    style="font-size: 10px; font-weight: 400; text-transform: none; margin-top: 14px; display: block;"
                                    id="p_chk_by">
                                    —
                                </span>
                            </td>
                            <td class="lbl" style="width: 33%; height: 70px; vertical-align: top; padding: 8px;">
                                APPROVED BY:<br>
                                <span
                                    style="font-size: 10px; font-weight: 400; text-transform: none; margin-top: 14px; display: block;">
                                    PLANT MANAGER / HOD
                                </span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            {{-- ── FOOTER: PRINT DATE ── --}}
            <tr>
                <td colspan="3"
                    style="font-size: 9px; color: #555; text-align: right; padding: 4px 8px; border-bottom: none;">
                    Print Date: {{ date('d/m/Y H:i') }} | Dubatt Nexus ERP MES
                </td>
            </tr>

        </table>
    </div>

    <script>
        const BATCH_ID = {!! json_encode((int) $item_id) !!};
        const API_BASE = '{{ url('/api') }}';
        const LOGIN_URL = '{{ route('login') }}';

        document.addEventListener('DOMContentLoaded', async () => {
            const token = localStorage.getItem('auth_token');
            if (!token) {
                window.location.href = LOGIN_URL;
                return;
            }

            try {
                const res = await fetch(`${API_BASE}/bbsu-batches/${BATCH_ID}/report-view`, {
                    headers: {
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`,
                    }
                });

                if (res.status === 401) {
                    localStorage.removeItem('auth_token');
                    localStorage.removeItem('auth_user');
                    window.location.href = LOGIN_URL;
                    return;
                }

                const json = await res.json();

                if (res.status === 403) {
                    showError('You do not have permission to view this report.');
                    return;
                }
                if (!res.ok || json.status === 'error') {
                    showError(json.message || 'Cannot print this record.');
                    return;
                }

                renderPrintDoc(json.data);
            } catch (e) {
                console.error(e);
                showError('Network error loading print document.');
            }
        });

        function showError(msg) {
            document.getElementById('loading').style.display = 'none';
            document.getElementById('error').style.display = 'block';
            document.getElementById('errorMsg').textContent = msg;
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

        function fmtDateTime(str) {
            if (!str) return '—';
            const dt = new Date(str);
            if (isNaN(dt.getTime())) return str;
            return dt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + ' ' +
                dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true });
        }

        function escHtml(str) {
            if (str === null || str === undefined) return '—';
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function renderPrintDoc(data) {
            const b = data.batch;
            const c = data.company || {};

            // Company Header
            if (c.company_name || c.legal_name) {
                document.getElementById('c_name').textContent = (c.legal_name || c.company_name).toUpperCase();
            }
            let addr = [];
            if (c.plot_number) addr.push('Plot #' + c.plot_number);
            if (c.zone) addr.push(c.zone);
            if (c.city) addr.push(c.city);
            if (c.country) addr.push(c.country);
            let contact = [];
            if (c.contact_phone) contact.push('Phone: ' + c.contact_phone);
            if (c.contact_email) contact.push('Email: ' + c.contact_email);
            document.getElementById('c_address').innerHTML = (addr.join(', ') || 'ICAD, Abu Dhabi, UAE') + '<br>' + (contact.join(' | ') || '');

            const prefix = (c.document_prefix || 'DBR') + '/BBSU-';
            document.getElementById('c_doc_prefix').textContent = prefix;

            // Batch Meta
            document.getElementById('p_batch_no').textContent = b.batch_no || '—';
            document.title = 'BBSU Batch Report — ' + (b.batch_no || '');
            document.getElementById('p_date').textContent = fmtDate(b.doc_date);
            document.getElementById('p_category').textContent = b.category || '—';
            document.getElementById('p_status').textContent = (b.status_label || '—').toUpperCase();
            document.getElementById('p_start_time').textContent = fmtDateTime(b.start_time);
            document.getElementById('p_end_time').textContent = fmtDateTime(b.end_time);

            const pwr = data.power;
            document.getElementById('p_power_hrs').textContent = pwr ? fmtNum(pwr.total_power_consumption, 2) + ' kWh' : '—';
            if (pwr) {
                document.getElementById('p_power_summary').innerHTML =
                    `Initial: <strong>${fmtNum(pwr.initial_power, 2)}</strong> &nbsp;|&nbsp; ` +
                    `Final: <strong>${fmtNum(pwr.final_power, 2)}</strong> &nbsp;|&nbsp; ` +
                    `Total Consumption: <strong>${fmtNum(pwr.total_power_consumption, 2)} kWh</strong>`;
            }

            // Input Lots
            const inputs = data.inputs || [];
            const inBody = document.getElementById('p_inputs_body');
            inBody.innerHTML = inputs.map(d => {
                const details = d.lot_details || [];
                const breakdownText = details.length
                    ? details.map(item => `${escHtml(item.material_name)}`).join(', ')
                    : 'ULAB scrap battery';

                return `<tr>
                    <td style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px;">${d.sr}</td>
                    <td style="font-weight:700; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px;">${escHtml(d.lot_no)}</td>
                    <td class="lft" style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px 6px; font-size:10px;">${breakdownText}</td>
                    <td style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px;">${fmtNum(d.acid_percentage, 3)}%</td>
                    <td class="rgt" style="border-bottom: 0.5px solid #000; padding: 4px 8px; font-weight:600;">${fmtNum(d.quantity, 3)}</td>
                </tr>`;
            }).join('');
            document.getElementById('p_tot_input_acid').textContent = fmtNum(data.input_totals?.weighted_avg_acid_pct, 3) + '%';
            document.getElementById('p_tot_input_qty').textContent = fmtNum(data.input_totals?.total_qty, 3) + ' KG';

            // Output Materials
            const outputs = data.outputs || [];
            const outBody = document.getElementById('p_outputs_body');
            outBody.innerHTML = outputs.map((m, idx) => `
                <tr>
                    <td style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px;">${idx + 1}</td>
                    <td class="lft" style="font-weight:600; border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px 8px;">${escHtml(m.material_name)}</td>
                    <td class="rgt" style="border-right: 0.5px solid #000; border-bottom: 0.5px solid #000; padding: 4px 8px; font-weight:600;">${fmtNum(m.qty, 2)}</td>
                    <td class="rgt" style="border-bottom: 0.5px solid #000; padding: 4px 8px;">${fmtNum(m.yield_pct, 2)}%</td>
                </tr>
            `).join('');
            document.getElementById('p_tot_out_qty').textContent = fmtNum(data.output_totals?.total_qty, 2) + ' KG';
            document.getElementById('p_tot_out_yield').textContent = fmtNum(data.output_totals?.total_yield_pct, 2) + '%';

            // Recovery
            const catNorm = (b.category || '').trim().toUpperCase();
            const isManualCutting = catNorm === 'MANUAL CUTTING' || catNorm === 'MANUAL_CUTTING';
            document.getElementById('p_sec3_title').textContent = isManualCutting
                ? '3. POWER CONSUMPTION'
                : '3. BBSU RECOVERY ANALYSIS & POWER CONSUMPTION';
            document.querySelectorAll('.p-rec-row').forEach(row => {
                row.style.display = isManualCutting ? 'none' : '';
            });
            const rec = data.recovery || {};
            document.getElementById('p_rec_exp_out').textContent = fmtNum(rec.expected_output_qty, 2);
            document.getElementById('p_rec_act_out').textContent = fmtNum(rec.actual_output_qty, 2);
            document.getElementById('p_rec_var_out').textContent = (rec.variance_output > 0 ? '+' : '') + fmtNum(rec.variance_output, 2);

            document.getElementById('p_rec_exp_paste').textContent = fmtNum(rec.expected_paste_fines, 2);
            document.getElementById('p_rec_act_paste').textContent = fmtNum(rec.actual_paste_fines, 2);
            document.getElementById('p_rec_var_paste').textContent = (rec.variance_paste_fines > 0 ? '+' : '') + fmtNum(rec.variance_paste_fines, 2);

            document.getElementById('p_rec_exp_grids').textContent = fmtNum(rec.expected_grids, 2);
            document.getElementById('p_rec_act_grids').textContent = fmtNum(rec.actual_grids, 2);
            document.getElementById('p_rec_var_grids').textContent = (rec.variance_grids > 0 ? '+' : '') + fmtNum(rec.variance_grids, 2);

            // Signatures
            const prep = b.created_by?.name || b.created_by?.username || '—';
            const chk = b.updated_by?.name || b.updated_by?.username || '—';
            document.getElementById('p_prep_by').innerHTML = prep + '<br><small style="color:#777">' + fmtDateTime(b.created_at) + '</small>';
            document.getElementById('p_chk_by').innerHTML = chk + '<br><small style="color:#777">' + fmtDateTime(b.updated_at) + '</small>';

            // Show
            document.getElementById('loading').style.display = 'none';
            document.getElementById('printRoot').style.display = 'block';
        }
    </script>
</body>

</html>