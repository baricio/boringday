<?php

namespace App\Providers;

use App\Contracts\ExperienceProvider;
use App\Services\Experiences\ExperienceGateway;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ExperienceGateway::class, fn (Application $app): ExperienceGateway => new ExperienceGateway(
            array_map(
                fn (string $provider): ExperienceProvider => $app->make($provider),
                array_values(Config::array('experiences.providers')),
            ),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        JsonResource::withoutWrapping();
    }
}
