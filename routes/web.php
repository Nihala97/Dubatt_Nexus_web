<?php
// ── routes/web.php ────────────────────────────────────────────────

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Web\AuthWebController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\SupplierWebController;
use App\Http\Controllers\Web\MaterialWebController;
use App\Http\Controllers\Web\ReceivingWebController;
use App\Http\Controllers\Web\BbsuWebController;
use App\Http\Controllers\Web\AcidTestingWebController;
use App\Http\Controllers\Web\SmeltingWebController;
use App\Http\Controllers\Web\RefiningWebController;
// Guest — login page
Route::get('/', [AuthWebController::class, 'showLogin'])->name('login');
Route::get('/login', [AuthWebController::class, 'showLogin'])->name('login.get');

// Authenticated pages
Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');
Route::post('/logout', [AuthWebController::class, 'logout'])->name('logout');

Route::prefix('admin/mes/supplier')->name('admin.mes.supplier.')->group(function () {
    Route::get('/', [SupplierWebController::class, 'index'])->name('index');
    Route::get('/create', [SupplierWebController::class, 'create'])->name('create');
    Route::post('/', [SupplierWebController::class, 'store'])->name('store');        // ✅ Add this
    Route::get('/{id}/edit', [SupplierWebController::class, 'edit'])->name('edit');
    Route::put('/{id}', [SupplierWebController::class, 'update'])->name('update');    // ✅ Add this
    Route::delete('/{id}', [SupplierWebController::class, 'destroy'])->name('destroy');
});

// ── Materials ───────────────────────────────────────────────────
Route::prefix('admin/mes/material')->name('admin.mes.material.')->group(function () {
    Route::get('/', [MaterialWebController::class, 'index'])->name('index');
    Route::get('/create', [MaterialWebController::class, 'create'])->name('create');
    Route::post('/', [MaterialWebController::class, 'store'])->name('store');        // ✅ Add this
    Route::get('/{id}/edit', [MaterialWebController::class, 'edit'])->name('edit');
    Route::put('/{id}', [MaterialWebController::class, 'update'])->name('update');    // ✅ Add this
    Route::delete('/{id}', [MaterialWebController::class, 'destroy'])->name('destroy');
});

Route::prefix('admin/mes/receiving')->name('admin.mes.receiving.')->group(function () {
    Route::get('/', [ReceivingWebController::class, 'index'])->name('index');
    Route::get('/create', [ReceivingWebController::class, 'create'])->name('create');
    Route::get('/{id}/edit', [ReceivingWebController::class, 'edit'])->name('edit');
    Route::delete('/{id}', [ReceivingWebController::class, 'destroy'])->name('destroy');

});
Route::prefix('admin/mes/acidTesting')->name('admin.mes.acidTesting.')->group(function () {
    Route::get('/', [AcidTestingWebController::class, 'index'])->name('index');
    Route::get('/create', [AcidTestingWebController::class, 'create'])->name('create');
    Route::get('/{id}/edit', [AcidTestingWebController::class, 'edit'])->name('edit');
    Route::get('/{id}/print', [AcidTestingWebController::class, 'printView'])->name('print');
    Route::get('/{id}/attachment/{attachmentId?}', [AcidTestingWebController::class, 'serveAttachment'])->name('attachment');
    Route::get('/{id}/download', [AcidTestingWebController::class, 'downloadPackage'])->name('download');
    Route::delete('/{id}', [AcidTestingWebController::class, 'destroy'])->name('destroy');
});
// Route::prefix('admin/mes/acidTesting')->name('admin.mes.acidTesting.')->group(function () {
//     Route::get('/',           [AcidTestingWebController::class, 'index'])->name('index');
//     Route::get('/create',     [AcidTestingWebController::class, 'create'])->name('create');
//     Route::get('/{id}/edit',  [AcidTestingWebController::class, 'edit'])->name('edit');
// });
Route::prefix('admin/mes/bbsu')->name('admin.mes.bbsu.')->group(function () {
    Route::get('/', [BbsuWebController::class, 'index'])->name('index');
    Route::get('/create', [BbsuWebController::class, 'create'])->name('create');
    Route::get('/{id}/edit', [BbsuWebController::class, 'edit'])->name('edit');
});
Route::prefix('admin/mes/smelting')->name('admin.mes.smelting.')->group(function () {
    Route::get('/', [SmeltingWebController::class, 'index'])->name('index');
    Route::get('/create', [SmeltingWebController::class, 'create'])->name('create');
    Route::get('/{id}/edit', [SmeltingWebController::class, 'edit'])->name('edit');
    Route::delete('/{id}', [SmeltingWebController::class, 'destroy'])->name('destroy');

});
Route::prefix('admin/mes/refining')->name('admin.mes.refining.')->group(function () {
    Route::get('/', [RefiningWebController::class, 'index'])->name('index');
    Route::get('/create', [RefiningWebController::class, 'create'])->name('create');
    Route::get('/{id}/edit', [RefiningWebController::class, 'edit'])->name('edit');
    Route::delete('/{id}', [RefiningWebController::class, 'destroy'])->name('destroy');

});
Route::prefix('admin/reports')->name('admin.reports.')->group(function () {

    Route::get('material-inward', [\App\Http\Controllers\Web\ReportWebController::class, 'materialInward'])
        ->name('materialInward');

    Route::get('acid-test-status', [\App\Http\Controllers\Web\ReportWebController::class, 'acidTestStatus'])
        ->name('acidTestStatus');

    Route::get('bbsu', [\App\Http\Controllers\Web\ReportWebController::class, 'bbsu'])
        ->name('bbsu');

    Route::get('bbsu/{id}', [\App\Http\Controllers\Web\ReportWebController::class, 'bbsuView'])
        ->name('bbsu.view');

    Route::get('bbsu/{id}/print', [\App\Http\Controllers\Web\ReportWebController::class, 'bbsuPrint'])
        ->name('bbsu.print');

    Route::get('smelting-dashboard', [\App\Http\Controllers\Web\ReportWebController::class, 'smeltingDashboard'])
        ->name('smeltingDashboard');
    Route::get('smelting-analysis', [\App\Http\Controllers\Web\ReportWebController::class, 'smeltingAnalysis'])
        ->name('smeltingAnalysis');
    Route::get('lot-flow', [\App\Http\Controllers\Web\ReportWebController::class, 'lotFlow'])
        ->name('lotFlow');

    Route::get('refining-dashboard', [\App\Http\Controllers\Web\ReportWebController::class, 'refiningDashboard'])
        ->name('refiningDashboard');

    Route::get('user-activity', [\App\Http\Controllers\Web\ReportWebController::class, 'userActivity'])
        ->name('user_activity');

    Route::get('stock-ledger', [\App\Http\Controllers\Web\ReportWebController::class, 'stockLedger'])
        ->name('stockLedger');

    Route::get('acid-category-breakdown', [\App\Http\Controllers\Web\ReportWebController::class, 'acidCategoryBreakdown'])
        ->name('acidCategoryBreakdown');

});
Route::prefix('admin/settings')->name('admin.settings.')->group(function () {
    Route::get('users', [\App\Http\Controllers\Web\AdminWebController::class, 'users'])->name('users');
    Route::get('roles', [\App\Http\Controllers\Web\AdminWebController::class, 'roles'])->name('roles');
    Route::get('profiles', [\App\Http\Controllers\Web\AdminWebController::class, 'profiles'])->name('profiles');
    Route::get('modules', [\App\Http\Controllers\Web\AdminWebController::class, 'modules'])->name('modules');
});
