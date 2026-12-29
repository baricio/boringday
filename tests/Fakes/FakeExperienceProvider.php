<?php

namespace Tests\Fakes;

use App\Contracts\ExperienceProvider;
use App\Data\Experience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;
use RuntimeException;

class FakeExperienceProvider implements ExperienceProvider
{
    public int $calls = 0;

    /**
     * @param  list<Experience>  $experiences
     */
    public function __construct(
        private string $name = 'fake',
        public array $experiences = [],
        public bool $unavailable = false,
        public bool $knowsCity = true,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function todayExperiences(string $city): array
    {
        $this->calls++;

        if ($this->unavailable) {
            throw ProviderUnavailableException::requestFailed($this->name, $city, new RuntimeException('Fake failure.'));
        }

        if (! $this->knowsCity) {
            throw CityNotFoundException::forCity($this->name, $city);
        }

        return $this->experiences;
    }
}
