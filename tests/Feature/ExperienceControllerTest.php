<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

test('it decodes the sympla turbo-stream payload into a flat event list', function () {
    Http::fake([
        'www.sympla.com.br/eventos.data*' => Http::response([
            ['_1' => 2],
            'routes/search/Search',
            ['_3' => 4],
            'data',
            ['_5' => 6],
            'events',
            ['_7' => 8],
            'items',
            [9, 10],
            ['_11' => 12, '_13' => 14, '_15' => 16, '_17' => 18, '_19' => 20, '_21' => 22, '_23' => 24],
            ['_11' => 25, '_13' => 26, '_15' => 16, '_17' => 18, '_19' => -5, '_21' => 27, '_23' => -5],
            'title',
            'ANTÍGONA: 1964',
            'path',
            'https://www.sympla.com.br/evento/antigona-1964/3643900',
            'location',
            'São Paulo, SP',
            'startsAt',
            1797544800,
            'endsAt',
            1797976800,
            'image',
            'https://images.sympla.com.br/antigona.png',
            'price',
            ['_28' => 29],
            'Free online talk',
            'https://www.sympla.com.br/evento/free-talk/1',
            'https://images.sympla.com.br/talk.png',
            'from',
            2399,
        ]),
    ]);

    $this->getJson('/api/experience?city=sao-paulo-sp')
        ->assertOk()
        ->assertExactJson([
            [
                'title' => 'ANTÍGONA: 1964',
                'path' => 'https://www.sympla.com.br/evento/antigona-1964/3643900',
                'location' => 'São Paulo, SP',
                'startsAt' => '2026-12-17T19:00:00-03:00',
                'endsAt' => '2026-12-22T19:00:00-03:00',
                'image' => 'https://images.sympla.com.br/antigona.png',
                'price' => ['from' => 2399],
            ],
            [
                'title' => 'Free online talk',
                'path' => 'https://www.sympla.com.br/evento/free-talk/1',
                'location' => 'São Paulo, SP',
                'startsAt' => '2026-12-17T19:00:00-03:00',
                'endsAt' => null,
                'image' => 'https://images.sympla.com.br/talk.png',
                'price' => ['from' => null],
            ],
        ]);

    Http::assertSent(fn ($request) => $request->hasHeader('Accept', '*/*')
        && $request['city'] === 'sao-paulo-sp'
        && ! str_contains($request->url(), 'headers'));
});

test('it fails when sympla responds with a server error', function () {
    Http::fake([
        'www.sympla.com.br/eventos.data*' => Http::response('', 500),
    ]);

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertServerError();
});

test('it rejects requests without a valid city slug with 422', function (array $query) {
    $this->getJson('/api/experience?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('city');

    Http::assertNothingSent();
})->with([
    'missing' => [[]],
    'with spaces and accents' => [['city' => 'São Paulo']],
    'path traversal' => [['city' => '../sao-paulo-sp']],
    'too long' => [['city' => str_repeat('a', 65)]],
]);

test('it caches experiences per city for 20 minutes', function () {
    config(['cache.stores.array.serialize' => true]);
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response(symplaPayloadWithOneEvent())]);

    $first = $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->json();
    $this->getJson('/api/experience?city=SAO-PAULO-SP')->assertOk()->assertExactJson($first);
    Http::assertSentCount(1);

    $this->getJson('/api/experience?city=rio-de-janeiro-rj')->assertOk();
    Http::assertSentCount(2);

    $this->travel(19)->minutes();
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();
    Http::assertSentCount(2);

    $this->travel(2)->minutes();
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();
    Http::assertSentCount(3);
});

test('it does not serve the previous day experiences after midnight', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response(symplaPayloadWithOneEvent())]);

    $this->travelTo(Carbon::parse('2026-12-25 23:55', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();

    $this->travelTo(Carbon::parse('2026-12-26 00:05', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();

    Http::assertSentCount(2);
});

/**
 * @return list<mixed>
 */
function symplaPayloadWithOneEvent(): array
{
    return [
        ['_1' => 2],
        'routes/search/Search',
        ['_3' => 4],
        'data',
        ['_5' => 6],
        'events',
        ['_7' => 8],
        'items',
        [9],
        ['_10' => 11, '_12' => 13],
        'title',
        'Jazz na praça',
        'startsAt',
        1797544800,
    ];
}
