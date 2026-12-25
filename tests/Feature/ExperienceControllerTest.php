<?php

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

    $this->getJson('/api/experience')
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
        && ! str_contains($request->url(), 'headers'));
});

test('it fails when sympla responds with a server error', function () {
    Http::fake([
        'www.sympla.com.br/eventos.data*' => Http::response('', 500),
    ]);

    $this->getJson('/api/experience')->assertServerError();
});
