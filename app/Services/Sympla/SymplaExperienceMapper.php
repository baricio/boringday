<?php

namespace App\Services\Sympla;

use App\Data\Experience;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;

class SymplaExperienceMapper
{
    public function __construct(
        #[Config('services.sympla.timezone')] private string $timezone,
    ) {}

    /**
     * Map a decoded Sympla event, discarding values with unexpected types.
     *
     * @param  array<array-key, mixed>  $event
     */
    public function toExperience(array $event): Experience
    {
        return new Experience(
            title: $this->stringOrNull($event['title'] ?? null),
            path: $this->stringOrNull($event['path'] ?? null),
            location: $this->stringOrNull($event['location'] ?? null),
            startsAt: $this->timestampToDate($event['startsAt'] ?? null),
            endsAt: $this->timestampToDate($event['endsAt'] ?? null),
            image: $this->stringOrNull($event['image'] ?? null),
            priceFrom: $this->integerOrNull(data_get($event, 'price.from')),
        );
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function integerOrNull(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private function timestampToDate(mixed $value): ?CarbonImmutable
    {
        return is_int($value) ? CarbonImmutable::createFromTimestamp($value, $this->timezone) : null;
    }
}
