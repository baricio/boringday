<?php

namespace App\Services\Sympla;

use App\Data\Experience;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class SymplaClient
{
    private const string SEARCH_ROUTE = 'routes/search/Search';

    public function __construct(
        private TurboStreamDecoder $decoder,
        #[Config('services.sympla.url')] private string $url,
        #[Config('services.sympla.city')] private string $city,
        #[Config('services.sympla.timezone')] private string $timezone,
        #[Config('services.sympla.connect_timeout')] private int $connectTimeout,
        #[Config('services.sympla.timeout')] private int $timeout,
    ) {}

    /**
     * Fetch the experiences happening today in the configured city.
     *
     * @return list<Experience>
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function todayExperiences(): array
    {
        $payload = Http::accept('*/*')
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout)
            ->get($this->url, [
                'dt' => 'hoje',
                'city' => $this->city,
                '_routes' => self::SEARCH_ROUTE,
            ])
            ->throw()
            ->json();

        $decoded = is_array($payload) ? $this->decoder->decode($payload) : null;

        $items = data_get($decoded, self::SEARCH_ROUTE.'.data.events.items');

        if (! is_array($items)) {
            return [];
        }

        $experiences = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $experiences[] = $this->toExperience($item);
            }
        }

        return $experiences;
    }

    /**
     * Map a decoded Sympla event, discarding values with unexpected types.
     *
     * @param  array<array-key, mixed>  $event
     */
    private function toExperience(array $event): Experience
    {
        $string = fn (mixed $value): ?string => is_string($value) ? $value : null;
        $date = fn (mixed $value): ?CarbonImmutable => is_int($value)
            ? CarbonImmutable::createFromTimestamp($value, $this->timezone)
            : null;
        $priceFrom = data_get($event, 'price.from');

        return new Experience(
            title: $string($event['title'] ?? null),
            path: $string($event['path'] ?? null),
            location: $string($event['location'] ?? null),
            startsAt: $date($event['startsAt'] ?? null),
            endsAt: $date($event['endsAt'] ?? null),
            image: $string($event['image'] ?? null),
            priceFrom: is_int($priceFrom) ? $priceFrom : null,
        );
    }
}
