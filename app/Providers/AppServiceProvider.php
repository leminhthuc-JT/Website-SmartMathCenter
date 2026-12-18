<?php
namespace App\Providers;

use App\Services\Center;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Center::class);
    }

    public function boot(): void
    {
        Blade::directive('money', fn ($e) => "<?php echo e(\\App\\Support\\Display::money($e)); ?>");
        Blade::directive('dt', fn ($e) => "<?php echo e(\\App\\Support\\Display::datetime($e)); ?>");
        Blade::directive('ddate', fn ($e) => "<?php echo e(\\App\\Support\\Display::date($e)); ?>");
        Blade::directive('num', fn ($e) => "<?php echo e(\\App\\Support\\Display::number($e)); ?>");
        Blade::directive('status', fn ($e) => "<?php echo \\App\\Support\\Display::badge($e); ?>");

        View::composer('layout', function ($view) {
            $account = session('account', []);
            $center = app(Center::class);
            $view->with('account', $account);
            $view->with('navGroups', $center->menu($account['Quyen'] ?? null));
            $view->with('roleCard', $center->roleCard($account['Quyen'] ?? null));
            try {
                $view->with('unread', ($account['MaNguoiDung'] ?? null) ? $center->unreadCount((string) $account['MaNguoiDung']) : 0);
            } catch (\Throwable) {
                $view->with('unread', 0);
            }
            try {
                $view->with('inbox', ($account['MaNguoiDung'] ?? null) ? $center->notifications(3) : []);
            } catch (\Throwable) {
                $view->with('inbox', []);
            }
        });
    }
}
