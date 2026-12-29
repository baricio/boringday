<?php

use App\Data\Experience;
use App\Services\Sympla\SymplaExperienceMapper;
use Carbon\CarbonImmutable;

it('maps a sympla event to the standard format', function () {
    $experience = (new SymplaExperienceMapper('America/Sao_Paulo'))->toExperience([
        'title' => 'Jazz night',
        'path' => 'https://www.sympla.com.br/evento/jazz-night/1',
        'location' => 'São Paulo, SP',
        'startsAt' => 1797544800,
        'endsAt' => 1797976800,
        'image' => 'https://images.sympla.com.br/jazz.png',
        'price' => ['from' => 2399],
    ]);

    expect($experience)->toEqual(new Experience(
        source: 'sympla',
        title: 'Jazz night',
        url: 'https://www.sympla.com.br/evento/jazz-night/1',
        location: 'São Paulo, SP',
        startsAt: CarbonImmutable::parse('2026-12-17 19:00', 'America/Sao_Paulo'),
        endsAt: CarbonImmutable::parse('2026-12-22 19:00', 'America/Sao_Paulo'),
        image: 'https://images.sympla.com.br/jazz.png',
        priceFrom: 2399,
    ))->and($experience->startsAt?->toIso8601String())->toBe('2026-12-17T19:00:00-03:00');
});

it('replaces missing or unexpected values with null', function (array $event) {
    expect((new SymplaExperienceMapper('America/Sao_Paulo'))->toExperience($event))
        ->toEqual(new Experience('sympla', null, null, null, null, null, null, null));
})->with([
    'missing values' => [[]],
    'unexpected types' => [[
        'title' => 1,
        'path' => [],
        'location' => false,
        'startsAt' => '2026-12-17',
        'endsAt' => 1.5,
        'image' => null,
        'price' => ['from' => '23.99'],
    ]],
    'timestamps outside the supported range' => [['startsAt' => -1, 'endsAt' => 1797544800000]],
]);
