<?php

use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\CashClosingController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\GenericController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\LookupController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PosController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SecurityController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\UserController;
use App\Support\Registry;
use Illuminate\Support\Facades\Route;

/* ===================== guests: storefront + sign-in ===================== */
Route::prefix('public')->middleware('throttle:120,1,public')->group(function () {
    Route::get('/settings', [PublicController::class, 'settings']);
    Route::get('/home', [PublicController::class, 'home']);
    Route::get('/products', [PublicController::class, 'products']);
    Route::get('/products/{id}', [PublicController::class, 'product'])->whereNumber('id');
    Route::get('/suggest', [PublicController::class, 'suggest']);
    Route::get('/pages', [PublicController::class, 'pages']);
    Route::get('/provinces', [PublicController::class, 'provinces']);
});
Route::middleware('throttle:20,1,auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/verify', [AuthController::class, 'loginVerify']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/password/forgot', [AuthController::class, 'forgot']);
    Route::post('/password/reset', [AuthController::class, 'reset']);
});

$any = 'role:administrator,manager,seller,client';

/* ===================== every signed-in user ===================== */
Route::middleware(['auth:sanctum', $any])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateMe']);
    Route::put('/me/password', [AuthController::class, 'changePassword']);
    Route::post('/me/verify', [AuthController::class, 'verify'])->middleware('throttle:10,1,verify');
    Route::post('/me/verify/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1,resend');
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/counters', [NotificationController::class, 'counters']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);

    Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:30,1,upload');
    Route::get('/chat/messages', [ChatController::class, 'messages']);
    Route::post('/chat/messages', [ChatController::class, 'send'])->middleware('throttle:30,1,chat');
    Route::get('/documents/{type}/{id}', [DocumentController::class, 'show'])->whereNumber('id');
});

/* ===================== client ===================== */
Route::middleware(['auth:sanctum', 'role:client'])->group(function () {
    Route::get('/cart', [ShopController::class, 'cart']);
    Route::post('/cart', [ShopController::class, 'addToCart']);
    Route::post('/cart/merge', [ShopController::class, 'mergeCart']);
    Route::put('/cart/{variantId}', [ShopController::class, 'updateCart'])->whereNumber('variantId');
    Route::get('/wishlist', [ShopController::class, 'wishlist']);
    Route::post('/wishlist/{productId}', [ShopController::class, 'toggleWishlist'])->whereNumber('productId');
    Route::post('/checkout', [ShopController::class, 'checkout'])->middleware('throttle:10,1,checkout');
    Route::get('/my/orders', [ShopController::class, 'orders']);
    Route::get('/my/orders/{id}', [ShopController::class, 'order'])->whereNumber('id');
    Route::get('/my/orders/{id}/payment', [ShopController::class, 'paymentFor'])->whereNumber('id');
    Route::post('/my/orders/{id}/paid', [ShopController::class, 'markPaid'])->whereNumber('id');
    Route::post('/my/orders/{id}/cancel', [ShopController::class, 'cancel'])->whereNumber('id');
    Route::post('/my/orders/{id}/return', [ShopController::class, 'requestReturn'])->whereNumber('id');
    Route::post('/my/orders/{id}/reorder', [ShopController::class, 'reorder'])->whereNumber('id');
    Route::get('/my/returns', [ShopController::class, 'returns']);
    Route::get('/my/loyalty', [ShopController::class, 'loyalty']);
    Route::post('/reviews', [ShopController::class, 'review'])->middleware('throttle:10,1,review');
});

/* ===================== staff (every action is also checked against the role permission matrix) ===================== */
Route::middleware(['auth:sanctum', 'role:staff'])->group(function () {
    Route::get('/dashboard', DashboardController::class);
    Route::get('/lookup/{name}', LookupController::class);

    // users & roles
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{id}', [UserController::class, 'update'])->whereNumber('id');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');
    Route::post('/users/{id}/restore', [UserController::class, 'restore'])->whereNumber('id');
    Route::get('/roles', [RoleController::class, 'index']);
    Route::put('/roles/{id}', [RoleController::class, 'update'])->whereNumber('id');
    Route::post('/roles/{id}/reset', [RoleController::class, 'reset'])->whereNumber('id');

    // settings, season, security, integrations, backup, health
    Route::get('/settings/{group}', [SettingsController::class, 'show']);
    Route::put('/settings/{group}', [SettingsController::class, 'update']);
    Route::post('/integrations/test/{channel}', [SettingsController::class, 'test'])->middleware('throttle:6,1,itest');
    Route::get('/security/sessions', [SecurityController::class, 'sessions']);
    Route::post('/security/users/{id}/logout', [SecurityController::class, 'forceLogout'])->whereNumber('id');
    Route::post('/security/users/{id}/unlock', [SecurityController::class, 'unlock'])->whereNumber('id');
    Route::delete('/security/sessions/{id}', [SecurityController::class, 'revoke'])->whereNumber('id');
    Route::get('/backups', [BackupController::class, 'index']);
    Route::post('/backups', [BackupController::class, 'store']);
    Route::post('/backups/upload', [BackupController::class, 'upload']);
    Route::post('/backups/sheet', [BackupController::class, 'sheet']);
    Route::get('/backups/{name}', [BackupController::class, 'download']);
    Route::post('/backups/{name}/restore', [BackupController::class, 'restore']);
    Route::delete('/backups/{name}', [BackupController::class, 'destroy']);
    Route::get('/health', [HealthController::class, 'show']);
    Route::delete('/health/failed', [HealthController::class, 'clearFailed']);

    // catalogue & inventory
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{id}', [ProductController::class, 'show'])->whereNumber('id');
    Route::put('/products/{id}', [ProductController::class, 'update'])->whereNumber('id');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id');
    Route::post('/products/{id}/restore', [ProductController::class, 'restore'])->whereNumber('id');
    Route::get('/variants', [ProductController::class, 'variants']);
    Route::get('/labels/{variantId}', [DocumentController::class, 'label'])->whereNumber('variantId');
    Route::get('/inventory', [InventoryController::class, 'index']);
    Route::get('/inventory/summary', [InventoryController::class, 'summary']);
    Route::post('/inventory/count', [InventoryController::class, 'count']);
    Route::get('/purchase-orders', [PurchaseController::class, 'index']);
    Route::post('/purchase-orders', [PurchaseController::class, 'store']);
    Route::get('/purchase-orders/{id}', [PurchaseController::class, 'show'])->whereNumber('id');
    Route::put('/purchase-orders/{id}', [PurchaseController::class, 'update'])->whereNumber('id');
    Route::delete('/purchase-orders/{id}', [PurchaseController::class, 'destroy'])->whereNumber('id');
    Route::post('/purchase-orders/{id}/receive', [PurchaseController::class, 'receive'])->whereNumber('id');
    Route::post('/purchase-orders/{id}/pay', [PurchaseController::class, 'pay'])->whereNumber('id');
    Route::post('/purchase-orders/{id}/status', [PurchaseController::class, 'setStatus'])->whereNumber('id');

    // sales
    Route::post('/approvals/{id}/decide', [ApprovalController::class, 'decide'])->whereNumber('id');
    Route::get('/approvals/counts', [ApprovalController::class, 'counts']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show'])->whereNumber('id');
    Route::post('/orders/{id}/assign', [OrderController::class, 'assign'])->whereNumber('id');
    Route::post('/orders/{id}/status', [OrderController::class, 'advance'])->whereNumber('id');
    Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->whereNumber('id');
    Route::post('/orders/{id}/payments', [OrderController::class, 'addPayment'])->whereNumber('id');
    Route::post('/orders/{id}/payments/{paymentId}/confirm', [OrderController::class, 'confirmPayment'])->whereNumber(['id', 'paymentId']);
    Route::get('/pos/lookup', [PosController::class, 'lookup']);
    Route::post('/pos/preview', [PosController::class, 'preview']);
    Route::post('/pos/khqr', [PosController::class, 'khqr']);
    Route::post('/pos/checkout', [PosController::class, 'checkout']);
    Route::post('/returns/{id}/receive', [ReturnController::class, 'receive'])->whereNumber('id');
    Route::post('/returns/{id}/refund', [ReturnController::class, 'requestRefund'])->whereNumber('id');
    Route::post('/returns/{id}/reject', [ReturnController::class, 'reject'])->whereNumber('id');
    Route::post('/returns/{id}/approve-cancel', [ReturnController::class, 'approveCancel'])->whereNumber('id');
    Route::get('/deliveries', [DeliveryController::class, 'index']);
    Route::get('/deliveries/board', [DeliveryController::class, 'board']);
    Route::put('/deliveries/{orderId}', [DeliveryController::class, 'update'])->whereNumber('orderId');
    Route::get('/cash-closing/preview', [CashClosingController::class, 'preview']);
    Route::post('/cash-closing', [CashClosingController::class, 'store']);
    Route::get('/chat/threads', [ChatController::class, 'threads']);

    // insight
    Route::get('/reports/{type}', [ReportController::class, 'show']);
    Route::get('/forecast', [ReportController::class, 'forecast']);
    Route::get('/commissions', [ReportController::class, 'commissions']);
    Route::get('/commissions/{sellerId}', [ReportController::class, 'statement'])->whereNumber('sellerId');
});

/* ===================== registry-driven resources (permissions checked per action inside GenericController) ===================== */
Route::middleware(['auth:sanctum', $any])->group(function () {
    $keys = array_keys(Registry::all());
    Route::get('/{res}', [GenericController::class, 'index'])->whereIn('res', $keys);
    Route::get('/{res}/{id}', [GenericController::class, 'show'])->whereIn('res', $keys)->whereNumber('id');
    Route::post('/{res}', [GenericController::class, 'store'])->whereIn('res', $keys);
    Route::put('/{res}/{id}', [GenericController::class, 'update'])->whereIn('res', $keys)->whereNumber('id');
    Route::delete('/{res}/{id}', [GenericController::class, 'destroy'])->whereIn('res', $keys)->whereNumber('id');
    Route::post('/{res}/{id}/restore', [GenericController::class, 'restore'])->whereIn('res', $keys)->whereNumber('id');
});
