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
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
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
        // Giao diện chỉ có tiếng Việt: "3 ngày trước" thay vì "3 days ago" (không phụ thuộc APP_LOCALE).
        \Illuminate\Support\Carbon::setLocale('vi');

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

        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject('Đặt lại mật khẩu · '.config('app.name'))
            ->greeting('Xin chào '.$user->name)
            ->line('Bạn (hoặc ai đó) vừa yêu cầu đặt lại mật khẩu.')
            ->action('Đặt mật khẩu mới', call_user_func(ResetPassword::$createUrlCallback, $user, $token))
            ->line('Liên kết hết hạn sau '.config('auth.passwords.users.expire').' phút. Nếu không phải bạn, hãy bỏ qua thư này.')
            ->salutation(config('app.name')));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
