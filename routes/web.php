<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AgentController;
use App\Http\Controllers\Web\AiPlanController;
use App\Http\Controllers\Web\AiRunController;
use App\Http\Controllers\Web\ApprovalController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CampaignController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\OfficeController;
use App\Http\Controllers\Web\ProviderController;
use App\Http\Controllers\Web\TaskController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('office', [OfficeController::class, 'index'])->name('office');
    Route::get('office/state', [OfficeController::class, 'state'])->name('office.state');

    Route::resource('campaigns', CampaignController::class);

    Route::get('tasks/board', [TaskController::class, 'board'])->name('tasks.board');
    Route::resource('tasks', TaskController::class)->except('destroy');
    Route::post('tasks/{task}/assign', [TaskController::class, 'assign'])->name('tasks.assign');
    Route::post('tasks/{task}/transition', [TaskController::class, 'transition'])->name('tasks.transition');
    Route::post('tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comment');

    Route::get('ai', [AiPlanController::class, 'index'])->name('ai.index');
    Route::post('ai/plans', [AiPlanController::class, 'store'])->name('ai.plans.store')->middleware('throttle:ai');
    Route::get('ai/plans/{plan}', [AiPlanController::class, 'show'])->name('ai.plans.show');
    Route::get('ai/plans/{plan}/edit', [AiPlanController::class, 'edit'])->name('ai.plans.edit');
    Route::put('ai/plans/{plan}', [AiPlanController::class, 'update'])->name('ai.plans.update');
    Route::post('ai/plans/{plan}/decision', [AiPlanController::class, 'decide'])->name('ai.plans.decide');
    Route::get('ai/runs', [AiRunController::class, 'index'])->name('ai.runs.index');
    Route::get('ai/runs/{run}', [AiRunController::class, 'show'])->name('ai.runs.show');
    Route::post('ai/runs/{run}/cancel', [AiPlanController::class, 'cancelRun'])->name('ai.runs.cancel');

    Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');

    Route::resource('agents', AgentController::class)->except(['show', 'destroy']);
    Route::resource('providers', ProviderController::class)->except(['show', 'destroy']);
    Route::post('providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test')->middleware('throttle:ai');

    Route::get('admin/users', [AdminController::class, 'users'])->name('admin.users');
    Route::post('admin/users', [AdminController::class, 'storeUser'])->name('admin.users.store');
    Route::patch('admin/users/{user}', [AdminController::class, 'updateUser'])->name('admin.users.update');
    Route::get('admin/audit', [AdminController::class, 'audit'])->name('admin.audit');
});
