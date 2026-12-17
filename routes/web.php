<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AgentController;
use App\Http\Controllers\Web\AiPlanController;
use App\Http\Controllers\Web\AiRunController;
use App\Http\Controllers\Web\ApprovalController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CampaignController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\FanpageController;
use App\Http\Controllers\Web\BrandController;
use App\Http\Controllers\Web\BudgetController;
use App\Http\Controllers\Web\CalendarController;
use App\Http\Controllers\Web\HelpController;
use App\Http\Controllers\Web\MediaController;
use App\Http\Controllers\Web\SocialPostController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\PerformanceController;
use App\Http\Controllers\Web\OfficeController;
use App\Http\Controllers\Web\PasswordController;
use App\Http\Controllers\Web\ProviderController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\StudioController;
use App\Http\Controllers\Web\TaskController;
use App\Http\Controllers\Web\TaskExecutionController;
use Illuminate\Support\Facades\Route;

// Công khai: khách bấm link theo dõi không cần đăng nhập
Route::get('l/{code}', [App\Http\Controllers\Web\TrackedLinkController::class, 'follow'])->name('links.follow')->middleware('throttle:120,1');

Route::get('f/{code}', [App\Http\Controllers\Web\PublicLeadController::class, 'show'])->name('leads.public')->middleware('throttle:60,1');
Route::post('f/{code}', [App\Http\Controllers\Web\PublicLeadController::class, 'store'])->name('leads.public.store')->middleware('throttle:5,1');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('forgot-password', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('forgot-password', [PasswordController::class, 'sendLink'])->name('password.email')->middleware('throttle:5,1');
    Route::get('reset-password/{token}', [PasswordController::class, 'reset'])->name('password.reset');
    Route::post('reset-password', [PasswordController::class, 'store'])->name('password.update')->middleware('throttle:login');
});

Route::middleware(['auth', 'active', 'onboarding'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('account/password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('account/password', [PasswordController::class, 'update'])->name('password.change.update')->middleware('throttle:login');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('office', [OfficeController::class, 'index'])->name('office');
    Route::get('office/state', [OfficeController::class, 'state'])->name('office.state');

    // Thông báo nội bộ
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read_all');
    Route::get('notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open')->whereUuid('id');

    // Hướng dẫn sử dụng + hướng dẫn người mới
    Route::get('help', [HelpController::class, 'index'])->name('help');
    Route::post('onboarding/checklist', [HelpController::class, 'checklist'])->name('onboarding.checklist');
    Route::post('onboarding/tour', [HelpController::class, 'tour'])->name('onboarding.tour');

    // Bộ nhận diện & kho kiến thức thương hiệu (đưa vào mọi prompt AI)
    Route::get('brand', [BrandController::class, 'index'])->name('brand.index');
    Route::get('knowledge', [App\Http\Controllers\Web\KnowledgeController::class, 'index'])->name('knowledge.index');
    Route::post('knowledge', [App\Http\Controllers\Web\KnowledgeController::class, 'store'])->name('knowledge.store');
    Route::get('knowledge/{doc}/edit', [App\Http\Controllers\Web\KnowledgeController::class, 'edit'])->name('knowledge.edit');
    Route::put('knowledge/{doc}', [App\Http\Controllers\Web\KnowledgeController::class, 'update'])->name('knowledge.update');
    Route::delete('knowledge/{doc}', [App\Http\Controllers\Web\KnowledgeController::class, 'destroy'])->name('knowledge.destroy');
    Route::put('brand', [BrandController::class, 'update'])->name('brand.update');
    Route::post('brand/check', [BrandController::class, 'check'])->name('brand.check');
    Route::post('brand/products', [BrandController::class, 'storeProduct'])->name('brand.products.store');
    Route::put('brand/products/{product}', [BrandController::class, 'updateProduct'])->name('brand.products.update');
    Route::delete('brand/products/{product}', [BrandController::class, 'destroyProduct'])->name('brand.products.destroy');

    // Hiệu quả nội dung + KPI chiến dịch
    Route::get('reports/performance', [PerformanceController::class, 'index'])->name('reports.performance');
    Route::post('studio/{video}/metrics', [PerformanceController::class, 'refresh'])->name('studio.metrics')->middleware('throttle:20,1');
    Route::post('posts/{post}/metrics', [PerformanceController::class, 'refreshPost'])->name('posts.metrics')->middleware('throttle:20,1');
    Route::post('campaigns/{campaign}/kpis', [PerformanceController::class, 'storeKpi'])->name('campaigns.kpis.store');
    Route::put('campaigns/{campaign}/kpis/{kpi}', [PerformanceController::class, 'updateKpi'])->name('campaigns.kpis.update');
    Route::delete('campaigns/{campaign}/kpis/{kpi}', [PerformanceController::class, 'destroyKpi'])->name('campaigns.kpis.destroy');
    Route::put('campaigns/{campaign}/spend', [PerformanceController::class, 'updateSpend'])->name('campaigns.spend');

    // Lịch nội dung: bài hẹn giờ, bài đã đăng, deadline, chiến dịch, ngày lễ
    Route::get('calendar', CalendarController::class)->name('calendar');

    Route::resource('campaigns', CampaignController::class);

    Route::get('tasks/board', [TaskController::class, 'board'])->name('tasks.board');
    Route::resource('tasks', TaskController::class)->except('destroy');
    Route::post('tasks/{task}/assign', [TaskController::class, 'assign'])->name('tasks.assign');
    Route::post('tasks/{task}/transition', [TaskController::class, 'transition'])->name('tasks.transition');
    Route::post('tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comment');

    // Giai đoạn 6: Agent thực hiện nhiệm vụ
    Route::post('tasks/{task}/execute', [TaskExecutionController::class, 'execute'])->name('tasks.execute')->middleware('throttle:ai');
    Route::get('tasks/{task}/deliverable/edit', [TaskExecutionController::class, 'edit'])->name('tasks.deliverable.edit');
    Route::put('tasks/{task}/deliverable', [TaskExecutionController::class, 'update'])->name('tasks.deliverable.update');
    Route::post('tasks/{task}/deliverable/accept', [TaskExecutionController::class, 'accept'])->name('tasks.deliverable.accept');
    Route::post('ai/plans/{plan}/execute-tasks', [TaskExecutionController::class, 'executePlan'])->name('ai.plans.execute')->middleware('throttle:ai');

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

    // Phòng sản xuất: kịch bản → phim AI → duyệt → fanpage
    Route::get('cost-estimate', [App\Http\Controllers\Web\ReportController::class, 'estimate'])->name('reports.estimate');
    Route::get('studio/bulk', [App\Http\Controllers\Web\VideoBulkController::class, 'create'])->name('studio.bulk');
    Route::post('studio/bulk', [App\Http\Controllers\Web\VideoBulkController::class, 'store'])->name('studio.bulk.store')->middleware('throttle:ai');
    Route::post('studio/templates', [App\Http\Controllers\Web\VideoBulkController::class, 'storeTemplate'])->name('studio.templates.store');
    Route::delete('studio/templates/{template}', [App\Http\Controllers\Web\VideoBulkController::class, 'destroyTemplate'])->name('studio.templates.destroy');
    Route::post('studio/{video}/template', [App\Http\Controllers\Web\VideoBulkController::class, 'templateFromVideo'])->name('studio.template_from');
    Route::get('studio', [StudioController::class, 'index'])->name('studio.index');
    Route::post('studio', [StudioController::class, 'store'])->name('studio.store')->middleware('throttle:ai');
    Route::get('studio/{video}', [StudioController::class, 'show'])->name('studio.show');
    Route::get('studio/{video}/edit', [StudioController::class, 'edit'])->name('studio.edit');
    Route::get('studio/{video}/download', [StudioController::class, 'download'])->name('studio.download')->middleware('throttle:30,1');
    Route::put('studio/{video}', [StudioController::class, 'update'])->name('studio.update');
    Route::post('studio/{video}/rewrite', [StudioController::class, 'rewrite'])->name('studio.rewrite')->middleware('throttle:ai');
    Route::post('studio/{video}/render', [StudioController::class, 'render'])->name('studio.render');
    Route::post('studio/{video}/decision', [StudioController::class, 'decide'])->name('studio.decide');
    Route::post('studio/{video}/mark-published', [App\Http\Controllers\Web\ManualPublishController::class, 'video'])->name('studio.mark_published');
    Route::post('studio/{video}/retry-publish', [StudioController::class, 'retryPublish'])->name('studio.retry');
    Route::post('studio/{video}/schedule', [StudioController::class, 'schedule'])->name('studio.schedule');
    // Clip tự làm (Google Flow, CapCut…): upload từng cảnh rồi ghép & gửi duyệt
    Route::post('studio/{video}/clips/{scene}', [StudioController::class, 'uploadClip'])->whereNumber('scene')->name('studio.clips.upload');
    Route::post('studio/{video}/clips-finish', [StudioController::class, 'finishClips'])->name('studio.clips.finish');

    // Bài đăng fanpage dạng chữ / ảnh / album: AI viết caption → duyệt → đăng
    Route::resource('posts', SocialPostController::class)->except(['edit']);
    Route::post('posts/{post}/captions', [SocialPostController::class, 'captions'])->name('posts.captions')->middleware('throttle:ai');
    Route::post('posts/{post}/variant', [SocialPostController::class, 'useVariant'])->name('posts.variant');
    Route::post('posts/{post}/submit', [SocialPostController::class, 'submit'])->name('posts.submit');
    Route::post('posts/{post}/decision', [SocialPostController::class, 'decide'])->name('posts.decide');
    Route::post('posts/{post}/schedule', [SocialPostController::class, 'schedule'])->name('posts.schedule');
    Route::get('leads', [App\Http\Controllers\Web\LeadController::class, 'index'])->name('leads.index');
    Route::put('leads/{lead}', [App\Http\Controllers\Web\LeadController::class, 'update'])->name('leads.update');
    Route::delete('leads/{lead}', [App\Http\Controllers\Web\LeadController::class, 'destroy'])->name('leads.destroy');
    Route::post('lead-forms', [App\Http\Controllers\Web\LeadController::class, 'storeForm'])->name('leads.forms.store');
    Route::post('lead-forms/{form}/toggle', [App\Http\Controllers\Web\LeadController::class, 'toggleForm'])->name('leads.forms.toggle');
    Route::get('reports/channels', [App\Http\Controllers\Web\LeadController::class, 'channels'])->name('reports.channels');
    Route::get('links', [App\Http\Controllers\Web\TrackedLinkController::class, 'index'])->name('links.index');
    Route::post('links', [App\Http\Controllers\Web\TrackedLinkController::class, 'store'])->name('links.store');
    Route::delete('links/{link}', [App\Http\Controllers\Web\TrackedLinkController::class, 'destroy'])->name('links.destroy');
    Route::post('posts/{post}/manual-metrics', [App\Http\Controllers\Web\ManualPublishController::class, 'postMetrics'])->name('posts.manual_metrics');
    Route::post('studio/{video}/manual-metrics', [App\Http\Controllers\Web\ManualPublishController::class, 'videoMetrics'])->name('studio.manual_metrics');
    Route::post('posts/{post}/mark-published', [App\Http\Controllers\Web\ManualPublishController::class, 'post'])->name('posts.mark_published');
    Route::post('posts/{post}/retry-publish', [SocialPostController::class, 'retryPublish'])->name('posts.retry');

    // Thư viện file (lưu riêng tư) + đính kèm nhiệm vụ
    Route::get('media', [MediaController::class, 'index'])->name('media.index');
    Route::post('media', [MediaController::class, 'store'])->name('media.store')->middleware('throttle:30,1');
    Route::get('media/picker', [MediaController::class, 'picker'])->name('media.picker');
    Route::get('media/{media}/file', [MediaController::class, 'file'])->name('media.file');
    Route::patch('media/{media}', [MediaController::class, 'update'])->name('media.update');
    Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
    Route::post('tasks/{task}/attachments', [MediaController::class, 'attachToTask'])->name('tasks.attachments')->middleware('throttle:30,1');

    Route::resource('fanpages', FanpageController::class)->except(['show', 'destroy'])->parameters(['fanpages' => 'fanpage']);
    Route::post('fanpages/{fanpage}/test', [FanpageController::class, 'test'])->name('fanpages.test')->middleware('throttle:ai');

    Route::get('agents/generate', [AgentController::class, 'generateForm'])->name('agents.generate');
    Route::post('agents/generate', [AgentController::class, 'generate'])->name('agents.generate.store')->middleware('throttle:ai');
    Route::get('agents/dashboard', [App\Http\Controllers\Web\AgentDashboardController::class, 'index'])->name('agents.dashboard');
    Route::get('agents/dashboard/live', [App\Http\Controllers\Web\AgentDashboardController::class, 'live'])->name('agents.dashboard.live');
    Route::get('agents/{agent}/performance', [App\Http\Controllers\Web\AgentDashboardController::class, 'show'])->name('agents.performance');
    Route::resource('agents', AgentController::class)->except(['show', 'destroy']);
    Route::resource('providers', ProviderController::class)->except(['show', 'destroy']);
    Route::post('providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test')->middleware('throttle:ai');

    Route::get('admin/users', [AdminController::class, 'users'])->name('admin.users');
    Route::post('admin/users', [AdminController::class, 'storeUser'])->name('admin.users.store');
    Route::patch('admin/users/{user}', [AdminController::class, 'updateUser'])->name('admin.users.update');
    Route::patch('admin/users/{user}/password', [AdminController::class, 'resetPassword'])->name('admin.users.password');
    Route::get('admin/audit', [AdminController::class, 'audit'])->name('admin.audit');

    Route::get('reports/usage', [ReportController::class, 'usage'])->name('reports.usage');
    Route::get('reports/usage/export', [ReportController::class, 'export'])->name('reports.usage.export');
    Route::get('reports/agent-costs', [App\Http\Controllers\Web\AgentCostController::class, 'index'])->name('reports.agent_costs');
    Route::get('reports/agent-costs/export', [App\Http\Controllers\Web\AgentCostController::class, 'exportCsv'])->name('reports.agent_costs.export');
    Route::put('admin/budget', [BudgetController::class, 'update'])->name('admin.budget');
    Route::get('admin/data-transfer', [App\Http\Controllers\Web\DataTransferController::class, 'index'])->name('admin.data_transfer');
    Route::post('admin/data-transfer/export', [App\Http\Controllers\Web\DataTransferController::class, 'export'])->name('admin.data_transfer.export');
    Route::post('admin/data-transfer/preview', [App\Http\Controllers\Web\DataTransferController::class, 'preview'])->name('admin.data_transfer.preview');
    Route::post('admin/data-transfer/import', [App\Http\Controllers\Web\DataTransferController::class, 'import'])->name('admin.data_transfer.import');
    Route::get('admin/video-settings', [App\Http\Controllers\Web\VideoSettingsController::class, 'show'])->name('admin.video_settings');
    Route::put('admin/video-settings', [App\Http\Controllers\Web\VideoSettingsController::class, 'update'])->name('admin.video_settings.update');
    Route::post('admin/video-settings/storage-test', [App\Http\Controllers\Web\VideoSettingsController::class, 'testStorage'])->name('admin.video_settings.storage_test')->middleware('throttle:10,1');
    Route::post('admin/video-settings/prune', [App\Http\Controllers\Web\VideoSettingsController::class, 'prune'])->name('admin.video_settings.prune')->middleware('throttle:10,1');
    Route::post('admin/video-settings/test', [App\Http\Controllers\Web\VideoSettingsController::class, 'test'])->name('admin.video_settings.test')->middleware('throttle:10,1');
});
