<?php

namespace App\Services\Sympla;

use App\Contracts\ExperienceProvider;
use App\Data\Experience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class SymplaClient implements ExperienceProvider
{
    public const string NAME = 'sympla';

    private const string SEARCH_ROUTE = 'routes/search/Search';

    private const string DATE_FILTER_TODAY = 'hoje';

    public function __construct(
        private TurboStreamDecoder $decoder,
        private SymplaExperienceMapper $mapper,
        #[Config('services.sympla.url')] private string $url,
        #[Config('services.sympla.connect_timeout')] private int $connectTimeout,
        #[Config('services.sympla.timeout')] private int $timeout,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * Fetch the experiences happening today in the given city slug (e.g. "sao-paulo-sp").
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException
     * @throws ProviderUnavailableException
     */
    public function todayExperiences(string $city): array
    {
        $items = data_get($this->search($city), self::SEARCH_ROUTE.'.data.events.items');

        if (! is_array($items)) {
            throw ProviderUnavailableException::unexpectedPayload(self::NAME, $city, 'the events list is missing.');
        }

        $experiences = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $experiences[] = $this->mapper->toExperience($item);
            }
        }

        return $experiences;
    }

    /**
     * Request today's search page and decode its turbo-stream payload.
     *
     * @throws CityNotFoundException
     * @throws ProviderUnavailableException
     */
    private function search(string $city): mixed
    {
        try {
            $payload = Http::accept('*/*')
                ->connectTimeout($this->connectTimeout)
                ->timeout($this->timeout)
                ->get($this->url, [
                    'dt' => self::DATE_FILTER_TODAY,
                    'city' => $city,
                    '_routes' => self::SEARCH_ROUTE,
                ])
                ->throw()
                ->json();
        } catch (RequestException $exception) {
            throw $exception->response->notFound()
                ? CityNotFoundException::forCity(self::NAME, $city, $exception)
                : ProviderUnavailableException::requestFailed(self::NAME, $city, $exception);
        } catch (ConnectionException $exception) {
            throw ProviderUnavailableException::requestFailed(self::NAME, $city, $exception);
        }

        if (! is_array($payload)) {
            throw ProviderUnavailableException::unexpectedPayload(self::NAME, $city, 'the body is not a turbo-stream array.');
        }

        try {
            return $this->decoder->decode($payload);
        } catch (MalformedTurboStreamException $exception) {
            throw ProviderUnavailableException::unexpectedPayload(self::NAME, $city, $exception->getMessage(), $exception);
        }
    }
}
