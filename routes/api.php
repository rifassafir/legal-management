<?php

use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FileCaseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — consumed by the React web app and the React Native app.
| Both are thin clients: every rule here (role/permission checks,
| workflow transitions, SLA state) lives server-side, never duplicated
| client-side. See app/Services/WorkflowEngine.php for the engine itself.
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::apiResource('files', FileCaseController::class)->only(['index', 'show', 'store']);
        Route::post('/files/{fileCase}/transition', [FileCaseController::class, 'transition']);

        Route::get('/approvals/pending', [ApprovalController::class, 'pending']);
        Route::post('/approvals/{approval}/decide', [ApprovalController::class, 'decide']);
    });
});
