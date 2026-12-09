<?php

use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\ProviderController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TaskExecutionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // Campaign
        Route::apiResource('campaigns', CampaignController::class);
        Route::get('campaigns/{campaign}/tasks', [TaskController::class, 'index']);
        Route::post('campaigns/{campaign}/tasks', [TaskController::class, 'store']);

        // Task Management (giai đoạn 3)
        Route::get('tasks', [TaskController::class, 'index']);
        Route::post('tasks', [TaskController::class, 'store']);
        Route::get('tasks/{task}', [TaskController::class, 'show']);
        Route::patch('tasks/{task}', [TaskController::class, 'update']);
        Route::post('tasks/{task}/assign', [TaskController::class, 'assign']);
        Route::post('tasks/{task}/transition', [TaskController::class, 'transition']);
        Route::post('tasks/{task}/comments', [TaskController::class, 'comment']);
        Route::post('tasks/{task}/execute', [TaskExecutionController::class, 'execute'])->middleware('throttle:ai');
        Route::get('tasks/{task}/deliverables', [TaskExecutionController::class, 'deliverables']);
        Route::post('tasks/{task}/deliverable/accept', [TaskExecutionController::class, 'accept']);

        // AI Provider & Agent Registry (giai đoạn 4)
        Route::get('providers', [ProviderController::class, 'index']);
        Route::post('providers', [ProviderController::class, 'store']);
        Route::patch('providers/{provider}', [ProviderController::class, 'update']);
        Route::post('providers/{provider}/test', [ProviderController::class, 'test'])->middleware('throttle:ai');
        Route::get('agents', [AgentController::class, 'index']);
        Route::post('agents', [AgentController::class, 'store']);
        Route::get('agents/{agent}', [AgentController::class, 'show']);
        Route::patch('agents/{agent}', [AgentController::class, 'update']);

        // AI Manager & Approval (giai đoạn 5)
        Route::post('ai/plans', [AiController::class, 'storePlan'])->middleware('throttle:ai');
        Route::get('ai/plans', [AiController::class, 'plans']);
        Route::get('ai/plans/{plan}', [AiController::class, 'showPlan']);
        Route::put('ai/plans/{plan}', [AiController::class, 'updatePlan']);
        Route::get('ai/runs/{uuid}', [AiController::class, 'showRun']);
        Route::post('ai/runs/{uuid}/cancel', [AiController::class, 'cancelRun']);
        Route::get('approvals', [ApprovalController::class, 'index']);
        Route::post('approvals/{approval}/decision', [ApprovalController::class, 'decision']);

        Route::get('reports/usage', [ReportController::class, 'usage']);
    });
});
