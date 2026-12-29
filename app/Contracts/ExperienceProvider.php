<?php

namespace App\Contracts;

use App\Data\Experience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;

/**
 * An external API that lists experiences. Implementations keep the API's payload
 * format and errors to themselves and only expose the types used here.
 */
interface ExperienceProvider
{
    /**
     * Get the unique, stable name that identifies the provider in the database and in the API responses.
     */
    public function name(): string;

    /**
     * Fetch the experiences happening today in the given city slug (e.g. "sao-paulo-sp"),
     * converting the slug to whatever format the external API expects.
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException
     * @throws ProviderUnavailableException
     */
    public function todayExperiences(string $city): array;
}
