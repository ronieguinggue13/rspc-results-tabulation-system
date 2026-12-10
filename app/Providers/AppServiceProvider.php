<?php

namespace App\Providers;

use App\Models\AppSetting;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        try {
            $setting = AppSetting::query()->find('placement_points');

            if ($setting) {
                config(['tabulation.placement_points' => [
                    1 => (float) $setting->value['first'],
                    2 => (float) $setting->value['second'],
                    3 => (float) $setting->value['third'],
                ]]);
            }
        } catch (\Throwable) {
            // Configuration loading must not prevent migrations or CLI setup.
        }
    }
}
