<?php


use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\ApprovalWorkflowController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\PurchaseRequestController;
use App\Http\Controllers\Api\RequestForQuotationController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
Route::get('/health', fn () => response()->json([
'status' => 'ok',
'service' => 'procureflow-api',
]));

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
Route::get('/auth/me', [AuthController::class, 'me']);
Route::post('/auth/logout', [AuthController::class, 'logout']);

Route::middleware('organization.access')->group(function () {
Route::apiResource('approval-workflows', ApprovalWorkflowController::class);
        Route::apiResource('suppliers', SupplierController::class);
        Route::apiResource('purchase-orders', PurchaseOrderController::class);
        Route::post('purchase-orders/{purchase_order}/issue', [PurchaseOrderController::class, 'issue']);
        Route::post('purchase-orders/{purchase_order}/acknowledge', [PurchaseOrderController::class, 'acknowledge']);
        Route::post('purchase-orders/{purchase_order}/start', [PurchaseOrderController::class, 'start']);
        Route::post('purchase-orders/{purchase_order}/complete', [PurchaseOrderController::class, 'complete']);
        Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel']);
        Route::apiResource('rfqs', RequestForQuotationController::class);
Route::post('rfqs/{rfq}/issue', [RequestForQuotationController::class, 'issue']);
Route::get('rfqs/{rfq}/comparison', [RequestForQuotationController::class, 'compare']);

Route::get('rfqs/{rfq}/quotations', [QuotationController::class, 'index']);
Route::post('rfqs/{rfq}/quotations', [QuotationController::class, 'store']);
Route::get('rfqs/{rfq}/quotations/{quotation}', [QuotationController::class, 'show']);
Route::put('rfqs/{rfq}/quotations/{quotation}', [QuotationController::class, 'update']);
Route::delete('rfqs/{rfq}/quotations/{quotation}', [QuotationController::class, 'destroy']);
Route::post('rfqs/{rfq}/quotations/{quotation}/award', [QuotationController::class, 'award']);
Route::apiResource(
'purchase-requests',
PurchaseRequestController::class
);

Route::post(
'/purchase-requests/{purchase_request}/submit',
[PurchaseRequestController::class, 'submit']
);

Route::post(
'/purchase-requests/{purchase_request}/approvals/{approval}/approve',
[ApprovalController::class, 'approve']
);

Route::post(
'/purchase-requests/{purchase_request}/approvals/{approval}/reject',
[ApprovalController::class, 'reject']
);
});
});
});

