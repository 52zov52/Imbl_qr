<?php

namespace App\Providers;

use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\User;
use App\Policies\PagePolicy;
use App\Policies\PageTemplatePolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Page::class, PagePolicy::class);
        Gate::policy(PageTemplate::class, PageTemplatePolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        Password::defaults(function () {
            $rule = Password::min(12)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(
                'login:'.hash('sha256', (string) $request->ip()).':'.mb_strtolower((string) $request->input('login')),
            );
        });

        RateLimiter::for('editor-writes', function (Request $request): Limit {
            return Limit::perMinute(120)->by('editor:'.($request->user()?->id ?? 'guest'));
        });

        RateLimiter::for('uploads', function (Request $request): Limit {
            return Limit::perMinute(30)->by(
                'uploads:'.($request->user()?->id ?? hash('sha256', (string) $request->ip())),
            );
        });
    }
}
