<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            // التطوير المحلي: حد أعلى (صفحة المتجر + مفضلة + سلة تضرب كثير)
            if (app()->environment('local')) {
                return Limit::perMinute(600)->by($request->user()?->id ?: $request->ip());
            }

            return Limit::perMinute(180)->by($request->user()?->id ?: $request->ip());
        });

        // الدخول والتسجيل واستعادة كلمة المرور: 10 بالدقيقة لكل IP
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // رموز OTP (إرسال وتحقق): 5 بالدقيقة و20 بالساعة لكل رقم/إيميل، و30 بالساعة لكل IP — منع التخمين ورسائل SMS الكتير
        RateLimiter::for('otp', function (Request $request) {
            $who = strtolower((string) ($request->input('phone') ?? $request->input('email') ?? $request->input('identifier') ?? ''));
            $key = $who !== '' ? $who : 'ip:'.$request->ip();

            return [
                Limit::perMinute(5)->by('otp-m:'.$key),
                Limit::perHour(20)->by('otp-h:'.$key),
                Limit::perHour(30)->by('otp-ip:'.$request->ip()),
            ];
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
