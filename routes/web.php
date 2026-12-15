<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\PosOrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockImportController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check() ? redirect()->route('dashboard') : redirect()->route('login');
});

// ----- Đăng nhập / đăng xuất -----
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth'])->group(function () {

    // Sau khi đăng nhập, mỗi vai trò được đưa về màn hình làm việc chính của mình.
    Route::get('/dashboard', function () {
        return match (Auth::user()->role) {
            'ADMIN' => redirect('/products'),
            'STOCKKEEPER' => redirect('/stock-imports/create'),
            'SALES' => redirect('/pos'),
            default => redirect()->route('login'),
        };
    })->name('dashboard');

    // Mọi vai trò: tra cứu sản phẩm và đổi mật khẩu cá nhân.
    Route::get('/products/search', [ProductController::class, 'search']);
    Route::post('/password', [AuthController::class, 'changePassword']);

    // ----- ADMIN: danh mục, hàng hóa, người dùng, báo cáo doanh thu -----
    Route::middleware(['role:ADMIN'])->group(function () {
        Route::get('/products/import', [ProductImportController::class, 'index']);
        Route::get('/products/import/template/{format}', [ProductImportController::class, 'downloadTemplate'])
            ->whereIn('format', ['csv', 'xlsx']);
        Route::post('/products/import/preview', [ProductImportController::class, 'preview']);
        Route::post('/products/import/confirm', [ProductImportController::class, 'confirm']);

        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{id}', [CategoryController::class, 'update']);
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{id}', [ProductController::class, 'update']);
        Route::delete('/products/{id}', [ProductController::class, 'destroy']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::put('/users/{id}/role', [UserController::class, 'updateRole']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);

        Route::get('/reports/revenue', [ReportController::class, 'revenueReport']);
    });

    // ----- ADMIN và THỦ KHO: cảnh báo tồn kho -----
    Route::middleware(['role:ADMIN,STOCKKEEPER'])->group(function () {
        Route::get('/reports/inventory', [ReportController::class, 'inventoryReport']);
    });

    // ----- THỦ KHO: nhập kho -----
    Route::middleware(['role:STOCKKEEPER'])->group(function () {
        Route::get('/stock-imports/create', [StockImportController::class, 'create']);
        Route::post('/stock-imports', [StockImportController::class, 'storeImport']);
        Route::get('/stock-imports', [StockImportController::class, 'importHistory']);
    });

    // ----- BÁN HÀNG: màn hình POS (theo sơ đồ use case, chỉ Nhân viên bán hàng dùng POS) -----
    Route::middleware(['role:SALES'])->group(function () {
        Route::get('/pos', [PosOrderController::class, 'posScreen']);
        Route::get('/pos/scan', [PosOrderController::class, 'scanBarcode'])->middleware('throttle:120,1');
        Route::get('/pos/search', [PosOrderController::class, 'timSanPham'])->middleware('throttle:120,1');
        Route::post('/pos/checkout', [PosOrderController::class, 'checkout'])->middleware('throttle:60,1');
        Route::get('/pos/history', [PosOrderController::class, 'myHistory']);
        Route::get('/pos/history/{order}', [PosOrderController::class, 'chiTietHoaDon'])->whereNumber('order');
    });
});
