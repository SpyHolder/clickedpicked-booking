<?php

namespace App\Providers;

use App\Contracts\DriveStorage;
use App\Contracts\WhatsappGateway;
use App\Services\GoogleDriveStorage;
use App\Services\WahaWhatsappService;
use App\Utils\PhoneNormalizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DriveStorage::class, GoogleDriveStorage::class);
        $this->app->bind(WhatsappGateway::class, WahaWhatsappService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('booking', function (Request $request) {
            return Limit::perMinute(15)->by($request->ip());
        });

        RateLimiter::for('edit-foto', function (Request $request) {
            $limits = [
                Limit::perMinutes(10, 5)->by('ip:' . $request->ip()),
            ];

            $normalizedPhone = PhoneNormalizer::normalize((string) $request->input('nomor_wa'));
            if ($normalizedPhone !== '') {
                $limits[] = Limit::perMinutes(10, 5)->by('wa:' . $normalizedPhone);
            }

            return $limits;
        });

        RateLimiter::for('check-status', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));

            return Limit::perMinute(5)->by($request->ip() . '|' . $email);
        });
    }
}
