<?php
// ─────────────────────────────────────────────────────────────────
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;

class ReportWebController extends Controller
{
    // ─────────────────────────────────────────────────────────────
    // GET /admin/reports/material-inward
    // ─────────────────────────────────────────────────────────────
    public function materialInward()
    {
        return view('admin.reports.material_inward');
    }

    public function acidTestStatus()
    {
        return view('admin.reports.acid_test_status');
    }
    public function bbsu()
    {
        return view('admin.reports.bbsu_dashboard');
    }

    public function bbsuView($id)
    {
        return view('admin.reports.bbsu_view', ['item_id' => $id]);
    }

    public function bbsuPrint($id)
    {
        return view('admin.reports.bbsu_print', ['item_id' => $id]);
    }
    public function smeltingDashboard()
    {
        return view('admin.reports.smelting_dashboard');
    }

    public function smeltingAnalysis()
    {
        return view('admin.reports.smelting_analysis');
    }

    public function lotFlow()
    {
        return view('admin.reports.lot_flow');
    }
    public function refiningDashboard()
    {
        return view('admin.reports.refining_dashboard');
    }
    public function userActivity()
    {
        return view('admin.reports.user_activity');
    }
    public function stockLedger()
    {
        return view('admin.reports.stock_ledger');
    }
    public function acidCategoryBreakdown()
    {
        return view('admin.reports.acid_category_breakdown');
    }

}