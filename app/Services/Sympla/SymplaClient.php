<?php

namespace App\Services\Sympla;

use App\Data\Experience;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class SymplaClient
{
    private const string SEARCH_ROUTE = 'routes/search/Search';

    private const string DATE_FILTER_TODAY = 'hoje';

    public function __construct(
        private TurboStreamDecoder $decoder,
        private SymplaExperienceMapper $mapper,
        #[Config('services.sympla.url')] private string $url,
        #[Config('services.sympla.connect_timeout')] private int $connectTimeout,
        #[Config('services.sympla.timeout')] private int $timeout,
    ) {}

    /**
     * Fetch the experiences happening today in the given city slug (e.g. "sao-paulo-sp").
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException
     * @throws SymplaUnavailableException
     */
    public function todayExperiences(string $city): array
    {
        $items = data_get($this->search($city), self::SEARCH_ROUTE.'.data.events.items');

        if (! is_array($items)) {
            throw SymplaUnavailableException::unexpectedPayload($city, 'the events list is missing.');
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
     * @throws SymplaUnavailableException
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
                ? CityNotFoundException::forCity($city, $exception)
                : SymplaUnavailableException::requestFailed($city, $exception);
        } catch (ConnectionException $exception) {
            throw SymplaUnavailableException::requestFailed($city, $exception);
        }

        if (! is_array($payload)) {
            throw SymplaUnavailableException::unexpectedPayload($city, 'the body is not a turbo-stream array.');
        }

        try {
            return $this->decoder->decode($payload);
        } catch (MalformedTurboStreamException $exception) {
            throw SymplaUnavailableException::unexpectedPayload($city, $exception->getMessage(), $exception);
        }
    }
}
