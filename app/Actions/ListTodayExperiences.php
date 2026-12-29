<?php

namespace App\Actions;

use App\Data\Experience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ExperienceGateway;
use App\Services\Experiences\ProviderUnavailableException;

class ListTodayExperiences
{
    public function __construct(
        private ExperienceGateway $gateway,
        private LoadProviderExperiences $loadProviderExperiences,
    ) {}

    /**
     * List today's experiences in the given city, merging the results of every provider.
     *
     * One experience is enough to succeed: the failures of the other providers are only reported.
     * An empty list means that every provider that knows the city answered today, now or earlier, with none.
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException When every provider answers that it does not know the city.
     * @throws ProviderUnavailableException When there are no experiences to return and at least one provider is unavailable.
     */
    public function handle(string $city): array
    {
        $results = [];
        $unavailable = [];
        $cityNotFound = null;

        foreach ($this->gateway->providers() as $provider) {
            try {
                $results[] = $this->loadProviderExperiences->handle($provider, $city);
            } catch (ProviderUnavailableException $exception) {
                $unavailable[] = $exception;
            } catch (CityNotFoundException $exception) {
                $cityNotFound = $exception;
            }
        }

        $experiences = array_merge(...$results);

        // The exception thrown below is reported by the exception handler.
        $thrown = $experiences === [] ? array_shift($unavailable) : null;

        foreach ($unavailable as $exception) {
            report($exception);
        }

        if ($thrown !== null) {
            throw $thrown;
        }

        if ($results === [] && $cityNotFound !== null) {
            throw $cityNotFound;
        }

        return $experiences;
    }
}
