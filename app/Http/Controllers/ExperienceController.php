<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class ExperienceController extends Controller
{
    private const string SEARCH_ROUTE = 'routes/search/Search';

    private const string EVENT_TIMEZONE = 'America/Sao_Paulo';

    /**
     * @return list<array{title: ?string, path: ?string, location: ?string, startsAt: ?string, endsAt: ?string, image: ?string, price: array{from: ?int}}>
     */
    public function index(Request $request): array
    {
        $payload = Http::accept('*/*')
            ->connectTimeout(3)
            ->timeout(10)
            ->get('https://www.sympla.com.br/eventos.data', [
                'dt' => 'hoje',
                'city' => 'sao-paulo-sp',
                '_routes' => self::SEARCH_ROUTE,
            ])
            ->throw()
            ->json();

        $decoded = is_array($payload) && $payload !== [] ? $this->hydrate($payload, 0) : [];

        $items = data_get($decoded, self::SEARCH_ROUTE.'.data.events.items');

        if (! is_array($items)) {
            return [];
        }

        $events = [];

        foreach ($items as $event) {
            if (is_array($event)) {
                $events[] = $this->formatEvent($event);
            }
        }

        return $events;
    }

    /**
     * @param  array<array-key, mixed>  $event
     * @return array{title: ?string, path: ?string, location: ?string, startsAt: ?string, endsAt: ?string, image: ?string, price: array{from: ?int}}
     */
    private function formatEvent(array $event): array
    {
        $string = fn (mixed $value): ?string => is_string($value) ? $value : null;
        $integer = fn (mixed $value): ?int => is_int($value) ? $value : null;
        $date = fn (mixed $value): ?string => is_int($value)
            ? Carbon::createFromTimestamp($value, self::EVENT_TIMEZONE)->toIso8601String()
            : null;

        return [
            'title' => $string($event['title'] ?? null),
            'path' => $string($event['path'] ?? null),
            'location' => $string($event['location'] ?? null),
            'startsAt' => $date($event['startsAt'] ?? null),
            'endsAt' => $date($event['endsAt'] ?? null),
            'image' => $string($event['image'] ?? null),
            'price' => [
                'from' => $integer(data_get($event, 'price.from')),
            ],
        ];
    }

    /**
     * Rebuild a value from Sympla's turbo-stream payload, where every value is stored
     * once in a flat array, objects use "_{keyIndex}" => valueIndex pairs, lists hold
     * value indexes and negative indexes are sentinels (null, undefined, NaN...).
     *
     * @param  array<int, mixed>  $payload
     */
    private function hydrate(array $payload, int $index): mixed
    {
        if ($index < 0 || ! array_key_exists($index, $payload)) {
            return null;
        }

        $value = $payload[$index];

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => is_int($item) ? $this->hydrate($payload, $item) : $item, $value);
        }

        $object = [];

        foreach ($value as $keyReference => $valueIndex) {
            $key = $payload[(int) ltrim((string) $keyReference, '_')] ?? $keyReference;
            $object[$key] = is_int($valueIndex) ? $this->hydrate($payload, $valueIndex) : $valueIndex;
        }

        return $object;
    }
}
