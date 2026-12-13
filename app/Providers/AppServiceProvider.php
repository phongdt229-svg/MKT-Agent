<?php

namespace App\Providers;

use App\Models\AiPlan;
use App\Models\SocialPost;
use App\Models\User;
use App\Models\VideoProject;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Relation::morphMap(['ai_plan' => AiPlan::class, 'video_project' => VideoProject::class, 'social_post' => SocialPost::class]);

        // Mỗi permission trong config/rbac.php là một Gate ability: @can('tasks.manage'), can:tasks.manage
        $permissions = array_keys(config('rbac.permissions'));
        Gate::before(function (User $user, string $ability) use ($permissions) {
            if (in_array($ability, $permissions, true)) {
                return $user->hasPermission($ability);
            }

            return null; // để Policy xử lý
        });

        Paginator::useBootstrapFive();

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
