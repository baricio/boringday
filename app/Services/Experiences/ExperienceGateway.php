<?php

namespace App\Services\Experiences;

use App\Contracts\ExperienceProvider;
use InvalidArgumentException;

/**
 * Single entry point to the external APIs enabled in config/experiences.php.
 */
class ExperienceGateway
{
    /**
     * @param  list<ExperienceProvider>  $providers
     *
     * @throws InvalidArgumentException
     */
    public function __construct(private array $providers)
    {
        if ($providers === []) {
            throw new InvalidArgumentException('At least one experience provider must be configured.');
        }

        $this->ensureNamesAreUnique($providers);
    }

    /**
     * @return list<ExperienceProvider>
     */
    public function providers(): array
    {
        return $this->providers;
    }

    /**
     * Snapshots are stored by provider name, so two providers sharing one would overwrite each other.
     *
     * @param  list<ExperienceProvider>  $providers
     */
    private function ensureNamesAreUnique(array $providers): void
    {
        $names = [];

        foreach ($providers as $provider) {
            $name = $provider->name();

            if (isset($names[$name])) {
                throw new InvalidArgumentException("The experience provider name [{$name}] is used more than once.");
            }

            $names[$name] = true;
        }
    }
}
