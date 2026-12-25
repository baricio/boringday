<?php

namespace App\Actions;

use App\Data\Experience;
use App\Services\Sympla\CityNotFoundException;
use App\Services\Sympla\SymplaClient;
use App\Services\Sympla\SymplaUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Cache;

class ListTodayExperiences
{
    private const int CACHE_TTL_MINUTES = 20;

    /**
     * Bump whenever the Experience shape changes, so entries serialized with the
     * old shape are never unserialized into the new class.
     */
    private const int CACHE_VERSION = 2;

    public function __construct(
        private SymplaClient $sympla,
        #[Config('services.sympla.timezone')] private string $timezone,
    ) {}

    /**
     * List today's experiences in the given city, cached per city and day.
     *
     * The day is part of the cache key so entries cached just before midnight
     * are not served as "today" once the next day starts.
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException
     * @throws SymplaUnavailableException
     */
    public function handle(string $city): array
    {
        $today = CarbonImmutable::now($this->timezone)->toDateString();

        return Cache::remember(
            'experiences:v'.self::CACHE_VERSION.":{$city}:{$today}",
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): array => $this->sympla->todayExperiences($city),
        );
    }
}
