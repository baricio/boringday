<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

it('returns today experiences decoded from the sympla payload', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response($this->fixture('sympla/search-two-events.json'))]);

    $this->getJson('/api/experience?city=sao-paulo-sp')
        ->assertOk()
        ->assertExactJson([
            [
                'source' => 'sympla',
                'title' => 'ANTÍGONA: 1964',
                'url' => 'https://www.sympla.com.br/evento/antigona-1964/3643900',
                'location' => 'São Paulo, SP',
                'startsAt' => '2026-12-17T19:00:00-03:00',
                'endsAt' => '2026-12-22T19:00:00-03:00',
                'image' => 'https://images.sympla.com.br/antigona.png',
                'price' => ['from' => 2399],
            ],
            [
                'source' => 'sympla',
                'title' => 'Free online talk',
                'url' => 'https://www.sympla.com.br/evento/free-talk/1',
                'location' => 'São Paulo, SP',
                'startsAt' => '2026-12-17T19:00:00-03:00',
                'endsAt' => null,
                'image' => 'https://images.sympla.com.br/talk.png',
                'price' => ['from' => null],
            ],
        ]);

    Http::assertSent(fn ($request) => $request->hasHeader('Accept', '*/*')
        && $request['city'] === 'sao-paulo-sp'
        && $request['dt'] === 'hoje');
});

it('returns 422 when the city is not a valid slug', function (array $query) {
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

it('returns 404 when sympla does not know the city', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response(
        [['_1' => 2], 'routes/search/Search', ['_3' => 4], 'error', ['ErrorResponse', 5, 6, 7], 'City not found', 404, ''],
        404,
    )]);

    $this->getJson('/api/experience?city=unknown-city')
        ->assertNotFound()
        ->assertExactJson(['message' => 'City not found.']);
});

it('returns 502 when sympla cannot provide the experiences', function (mixed $symplaResponse) {
    Http::fake(['www.sympla.com.br/eventos.data*' => $symplaResponse]);

    $this->getJson('/api/experience?city=sao-paulo-sp')
        ->assertStatus(502)
        ->assertExactJson(['message' => 'Experiences are temporarily unavailable. Please try again later.']);
})->with([
    'server error' => fn () => Http::response('', 500),
    'connection failure' => fn () => Http::failedConnection(),
    'payload without the events list' => fn () => Http::response([['_1' => 2], 'routes/search/Search', 'unexpected']),
    'malformed turbo-stream payload' => fn () => Http::response([['not-a-key-reference' => 1], 'value']),
]);

it('does not store failed sympla responses', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::sequence()
        ->push('', 500)
        ->push($this->fixture('sympla/search-two-events.json')),
    ]);

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertStatus(502);
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->assertJsonCount(2);
});

it('serves stored experiences when the same city is requested again in any casing', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response($this->fixture('sympla/search-two-events.json'))]);

    $firstResponse = $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->json();

    $this->getJson('/api/experience?city=SAO-PAULO-SP')->assertOk()->assertExactJson($firstResponse);
    Http::assertSentCount(1);
});

it('stores each city separately', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response($this->fixture('sympla/search-two-events.json'))]);

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();
    $this->getJson('/api/experience?city=rio-de-janeiro-rj')->assertOk();

    Http::assertSentCount(2);
});

it('refreshes the stored experiences after 30 minutes', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response($this->fixture('sympla/search-two-events.json'))]);

    $this->travelTo(Carbon::parse('2026-12-25 12:00', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();

    $this->travel(29)->minutes();
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();
    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();
    Http::assertSentCount(2);
});

it('does not serve the previous day experiences after midnight', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::response($this->fixture('sympla/search-two-events.json'))]);

    $this->travelTo(Carbon::parse('2026-12-25 23:55', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();

    $this->travelTo(Carbon::parse('2026-12-26 00:05', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();

    Http::assertSentCount(2);
});

it('serves the expired experiences of today when sympla fails', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::sequence()
        ->push($this->fixture('sympla/search-two-events.json'))
        ->push('', 500),
    ]);

    $this->travelTo(Carbon::parse('2026-12-25 12:00', 'America/Sao_Paulo'));
    $firstResponse = $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->json();

    $this->travel(31)->minutes();
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->assertExactJson($firstResponse);
    Http::assertSentCount(2);
});

it('returns 502 when sympla fails and only experiences from yesterday are stored', function () {
    Http::fake(['www.sympla.com.br/eventos.data*' => Http::sequence()
        ->push($this->fixture('sympla/search-two-events.json'))
        ->push('', 500),
    ]);

    $this->travelTo(Carbon::parse('2026-12-25 23:55', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();

    $this->travelTo(Carbon::parse('2026-12-26 00:05', 'America/Sao_Paulo'));
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertStatus(502);
});
