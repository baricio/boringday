<?php

namespace App\Services\Sympla;

use App\Data\Experience;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;

class SymplaExperienceMapper
{
    /** 9999-12-31T23:59:59Z, since later dates cannot be stored and read back reliably. */
    private const int MAX_TIMESTAMP = 253402300799;

    public function __construct(
        #[Config('experiences.timezone')] private string $timezone,
    ) {}

    /**
     * Map a decoded Sympla event, discarding values with unexpected types.
     *
     * @param  array<array-key, mixed>  $event
     */
    public function toExperience(array $event): Experience
    {
        return new Experience(
            source: SymplaClient::NAME,
            title: $this->stringOrNull($event['title'] ?? null),
            url: $this->stringOrNull($event['path'] ?? null),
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
        if (! is_int($value) || $value < 0 || $value > self::MAX_TIMESTAMP) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($value, $this->timezone);
    }
}
